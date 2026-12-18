<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Scheduled task that optimizes newly uploaded image files.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer\task;

/**
 * Finds image files above the configured size threshold that have not yet
 * been processed, resizes/recompresses them, and replaces the stored file
 * content in place.
 */
class process_images extends \core\task\scheduled_task {
    /** Maximum number of files processed per run, to bound a single cron pass. */
    const BATCH_LIMIT = 200;

    /**
     * Tracking rows checked for a deleted file per run. The check walks the table
     * in windows of this many rows, so each run costs the same however large the
     * site is; a site with N rows is covered every ceil(N / PURGE_WINDOW) runs.
     */
    const PURGE_WINDOW = 20000;

    /** @var int[] what this run added to the tracking table: rows, rows with a saving, bytes saved */
    protected $added = [0, 0, 0];

    /** @var int[] files this run examined: new files, files of a reoptimization pass */
    protected $examined = [0, 0];

    /** @var int files this run replaced with a smaller version */
    protected $reduced = 0;

    /** @var bool whether an existing tracking row was updated */
    protected $updated = false;

    /**
     * Maximum decoded pixel count (width * height) allowed before decoding.
     * GD and Imagick both allocate memory proportional to declared pixel
     * dimensions, not file size on disk, so a small file can claim an
     * enormous canvas ("decompression bomb"). 40 megapixels covers any
     * legitimate upload while bounding worst-case memory use.
     */
    const MAX_PIXELS = 40_000_000;

    /** Supported source formats, with the stored mimetype and sniffed image types. */
    const SOURCE_FORMATS = [
        'jpeg' => ['mimetype' => 'image/jpeg', 'types' => [IMAGETYPE_JPEG]],
        'png' => ['mimetype' => 'image/png', 'types' => [IMAGETYPE_PNG]],
        'gif' => ['mimetype' => 'image/gif', 'types' => [IMAGETYPE_GIF]],
        'webp' => ['mimetype' => 'image/webp', 'types' => [IMAGETYPE_WEBP]],
        'avif' => ['mimetype' => 'image/avif', 'types' => [IMAGETYPE_AVIF]],
        'tiff' => ['mimetype' => 'image/tiff', 'types' => [IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM]],
    ];

    /** TIFF WhitePoint (318) and PrimaryChromaticities (319) of sRGB, as x, y pairs. */
    const SRGB_CHROMATICITIES = [
        318 => [0.3127, 0.329],
        319 => [0.64, 0.33, 0.3, 0.6, 0.15, 0.06],
    ];

    /** Existing source formats remain enabled on new and upgraded sites. */
    const DEFAULT_SOURCE_FORMATS = ['jpeg', 'png', 'gif', 'webp', 'avif'];

    /**
     * Metadata profiles kept when Imagick strips an image.
     */
    const PRESERVED_PROFILES = ['icc', 'exif', 'iptc', 'xmp'];

    /** @var bool|null whether Imagick can write AVIF, once asked */
    private static ?bool $imagickavif = null;

    /**
     * Source formats enabled by the administrator. An unset setting preserves
     * the existing behaviour, while an empty setting means none are enabled.
     *
     * @return array enabled entries from SOURCE_FORMATS
     */
    public static function enabled_source_formats(): array {
        $setting = get_config('tool_imageoptimizer', 'sourceformats');
        $enabled = $setting === false ? self::DEFAULT_SOURCE_FORMATS : explode(',', $setting);
        return array_intersect_key(self::SOURCE_FORMATS, array_flip($enabled));
    }

    /**
     * Whether TIFF files can be read by the scheduled task's Imagick.
     *
     * @return bool
     */
    protected function tiff_available(): bool {
        return $this->imagick_available() && (bool) \Imagick::queryFormats('TIFF');
    }

    /**
     * SQL for enabled source mimetypes. TIFF is deferred until Imagick is available.
     *
     * @return array [condition, parameters]
     */
    protected function source_mimetype_condition(): array {
        // Imagick is asked about TIFF only when TIFF is selected: courses cannot add it.
        $tiff = isset(self::enabled_source_formats()['tiff']) && $this->tiff_available();
        return \tool_imageoptimizer\course_optout::selection_sql($tiff);
    }

    /**
     * Get the task name as shown in the scheduled tasks admin UI.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:processimages', 'tool_imageoptimizer');
    }

    /**
     * Find and optimize eligible image files that have not yet been processed.
     */
    public function execute() {
        // Housekeeping runs even when optimization is disabled: a tracking row
        // whose file has been deleted keeps a user-chosen filename for no
        // purpose, so it is removed within a few runs (one window per run).
        self::purge_orphaned_records();
        $this->added = [0, 0, 0];
        $this->examined = [0, 0];
        $this->reduced = 0;
        $this->updated = false;
        try {
            $this->process_batch();
        } finally {
            if ($this->examined[0] || $this->examined[1]) {
                mtrace(sprintf(
                    'tool_imageoptimizer: processed %d new file(s) and %d file(s) in reoptimization; ' .
                    '%d file(s) reduced in size, %s saved.',
                    $this->examined[0],
                    $this->examined[1],
                    $this->reduced,
                    display_size(max(0, $this->added[2]))
                ));
            }
            // The report reads cached totals: adjust them here, in cron, by what this
            // run added, so neither a page view nor this run recounts the table.
            if ($this->updated || $this->added[0] || $this->added[1] || $this->added[2]) {
                \tool_imageoptimizer\report::apply_delta(...$this->added);
            }
        }
    }

    /**
     * Optimize one batch of eligible files, if optimization is enabled.
     */
    protected function process_batch(): void {
        global $DB;

        if (!get_config('tool_imageoptimizer', 'enabled') && !\tool_imageoptimizer\course_optout::any_explicitly_enabled()) {
            return;
        }

        if ($this->imagick_available() || get_config('tool_imageoptimizer', 'allowmetadataloss')) {
            if (get_config('tool_imageoptimizer', 'imagickmissingnotified')) {
                unset_config('imagickmissingnotified', 'tool_imageoptimizer');
            }
            if (get_config('tool_imageoptimizer', 'suspended')) {
                unset_config('suspended', 'tool_imageoptimizer');
            }
        } else {
            mtrace('tool_imageoptimizer: optimization suspended because Imagick is unavailable and metadata loss is not accepted.');
            // The report shows this, so an administrator who missed the email
            // still learns that optimization has stopped.
            if (!get_config('tool_imageoptimizer', 'suspended')) {
                set_config('suspended', 1, 'tool_imageoptimizer');
            }
            if (!get_config('tool_imageoptimizer', 'imagickmissingnotified')) {
                if ($this->send_imagick_missing_email()) {
                    set_config('imagickmissingnotified', 1, 'tool_imageoptimizer');
                } else {
                    mtrace('tool_imageoptimizer: failed to email the administrator; the next run will retry.');
                }
            }
            return;
        }

        $minsizekb = max(0, (int) get_config('tool_imageoptimizer', 'minsizekb'));
        $minsizebytes = $minsizekb * 1024;

        // Aliases (referencefileid set) are never selected: their content
        // belongs to the file they point at, and rewriting one would turn the
        // alias into a standalone copy.
        // Draft files are skipped: they are temporary copies that an open form
        // saves back over the real file, so optimizing one would write it over a
        // course that opted out, and would leave the real file with its old
        // mimetype. The real file is optimized on its own after the save.
        // Files over max_filesize() are never selected: the file is read whole
        // before its header is checked, and the stored mimetype comes from the
        // file name alone, so a huge file named *.png could exhaust the memory
        // of every cron run and stop all optimization.
        if (isset(self::enabled_source_formats()['tiff']) && !$this->tiff_available()) {
            mtrace('tool_imageoptimizer: TIFF files are deferred because Imagick with TIFF support is unavailable.');
        }
        [$mimecondition, $params] = $this->source_mimetype_condition();
        [$componentexclusion, $componentparams] = \tool_imageoptimizer\component_exclusion::get_exclusion_sql();
        $sql = "SELECT f.*
                  FROM {files} f
             LEFT JOIN {tool_imageoptimizer_files} o ON o.pathnamehash = f.pathnamehash
             LEFT JOIN {context} ctx ON ctx.id = f.contextid
                 WHERE {$mimecondition}
                   AND f.filename <> '.'
                   AND f.filesize > :minsize
                   AND f.filesize <= :maxsize
                   AND f.component <> 'tool_imageoptimizer'
                   AND NOT (f.component = 'user' AND f.filearea = 'draft')
                   AND f.referencefileid IS NULL
                   AND o.id IS NULL
                   {$componentexclusion}
              ORDER BY f.id ASC";

        $fs = get_file_storage();
        $filesystem = $fs->get_file_system();
        $params['minsize'] = $minsizebytes;
        $params['maxsize'] = static::max_filesize();
        $params += $componentparams;
        $limit = get_config('tool_imageoptimizer', 'reoptimization')
            ? intdiv(self::BATCH_LIMIT, 2) : self::BATCH_LIMIT;
        $records = $DB->get_records_sql($sql, $params, 0, $limit);

        foreach ($records as $record) {
            $file = $fs->get_file_instance($record);
            // The batch was queried up front, so a row's content can have
            // disappeared in the meantime (replaced earlier in this run, or
            // simply missing from the file store); skip anything unreadable
            // rather than triggering PHP warnings inside get_content().
            if (!$filesystem->is_file_readable_locally_by_storedfile($file)) {
                continue;
            }
            try {
                $this->examined[0]++;
                $this->optimize_file($file);
            } catch (\Throwable $e) {
                // One file failing (for example an optimized write that failed
                // after the original was restored) must not abort the rest of
                // the batch; log it and carry on.
                mtrace('tool_imageoptimizer: failed to process file id ' .
                    $file->get_id() . ': ' . $e->getMessage());
            }
        }

        $this->process_reoptimization(self::BATCH_LIMIT - count($records));
    }

    /**
     * Queue a bounded pass over the tracking rows that exist now.
     *
     * @param bool $all also re-encode images that an earlier run already reduced
     *                  and that the current settings would not change
     * @return string started, active, busy, or empty
     */
    public static function start_reoptimization(bool $all = false): string {
        global $DB;

        $factory = \core\lock\lock_config::get_lock_factory('tool_imageoptimizer');
        $lock = $factory->get_lock('reoptimization', 0);
        if (!$lock) {
            return 'busy';
        }
        try {
            // An unreadable state is not an active pass: it is replaced.
            if (self::read_reoptimization_state() !== null) {
                return 'active';
            }
            $lastid = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_imageoptimizer_files}');
            if (!$lastid) {
                unset_config('reoptimization', 'tool_imageoptimizer');
                return 'empty';
            }
            set_config('reoptimization', json_encode([
                'cursor' => 0,
                'lastid' => $lastid,
                'total' => (int) $DB->count_records_select(
                    'tool_imageoptimizer_files',
                    'id <= :lastid',
                    ['lastid' => $lastid]
                ),
                'all' => $all,
                'files' => 0,
                'savedbytes' => 0,
            ]), 'tool_imageoptimizer');
            return 'started';
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether a pass is queued or running. Reads only the plugin config, so
     * pages that must stay cheap (the admin settings tree) can call it.
     *
     * @return bool
     */
    public static function reoptimization_active(): bool {
        return self::read_reoptimization_state() !== null;
    }

    /**
     * Read the stored pass.
     *
     * @return \stdClass|null the pass, or null when there is none or it cannot be read
     */
    private static function read_reoptimization_state(): ?\stdClass {
        $value = get_config('tool_imageoptimizer', 'reoptimization');
        if (!$value) {
            return null;
        }
        $state = json_decode($value);
        if (
            !is_object($state) ||
            !isset($state->cursor, $state->lastid, $state->total, $state->files, $state->savedbytes) ||
            !is_int($state->cursor) || !is_int($state->lastid) || !is_int($state->total) ||
            !is_int($state->files) || !is_int($state->savedbytes) ||
            $state->cursor < 0 || $state->lastid < 1 || $state->cursor > $state->lastid ||
            $state->total < 0 || $state->files < 0 || $state->savedbytes < 0
        ) {
            return null;
        }
        $state->all = !empty($state->all);
        return $state;
    }

    /**
     * Get the current reoptimization queue progress.
     *
     * @return \stdClass|null total, processed, remaining, and percent; null when inactive
     */
    public static function get_reoptimization_progress(): ?\stdClass {
        global $DB;

        $state = self::read_reoptimization_state();
        if ($state === null) {
            return null;
        }
        $remaining = (int) $DB->count_records_select(
            'tool_imageoptimizer_files',
            'id > :cursor AND id <= :lastid',
            ['cursor' => $state->cursor, 'lastid' => $state->lastid]
        );
        $processed = max(0, $state->total - $remaining);

        return (object) [
            'total' => $state->total,
            'processed' => $processed,
            'remaining' => $remaining,
            'percent' => $state->total ? (int) floor($processed * 100 / $state->total) : 100,
        ];
    }

    /**
     * Re-evaluate one window of tracked files, without starving new uploads.
     *
     * @param int $limit maximum tracking rows to examine
     */
    protected function process_reoptimization(int $limit): void {
        global $DB;

        if ($limit < 1 || !get_config('tool_imageoptimizer', 'reoptimization')) {
            return;
        }
        $factory = \core\lock\lock_config::get_lock_factory('tool_imageoptimizer');
        $lock = $factory->get_lock('reoptimization', 0);
        if (!$lock) {
            mtrace('tool_imageoptimizer: reoptimization is locked; the next run will continue it.');
            return;
        }
        try {
            if (!get_config('tool_imageoptimizer', 'reoptimization')) {
                return;
            }
            $state = self::read_reoptimization_state();
            if ($state === null) {
                mtrace('tool_imageoptimizer: the reoptimization state could not be read and has been cleared; ' .
                    'start the pass again from the report.');
                unset_config('reoptimization', 'tool_imageoptimizer');
                return;
            }

            $tracking = $DB->get_records_select(
                'tool_imageoptimizer_files',
                'id > :cursor AND id <= :lastid',
                ['cursor' => $state->cursor, 'lastid' => $state->lastid],
                'id ASC',
                '*',
                0,
                $limit
            );
            if (!$tracking) {
                self::finish_reoptimization($state);
                return;
            }

            [$idsql, $params] = $DB->get_in_or_equal(array_keys($tracking), SQL_PARAMS_NAMED, 'track');
            [$mimecondition, $mimeparams] = $this->source_mimetype_condition();
            [$componentexclusion, $componentparams] = \tool_imageoptimizer\component_exclusion::get_exclusion_sql();
            $params += $mimeparams + $componentparams;
            $params['maxsize'] = static::max_filesize();
            $files = $DB->get_records_sql(
                "SELECT o.id AS trackingid, f.*
                   FROM {tool_imageoptimizer_files} o
                   JOIN {files} f ON f.pathnamehash = o.pathnamehash
              LEFT JOIN {context} ctx ON ctx.id = f.contextid
                  WHERE o.id {$idsql}
                    AND {$mimecondition}
                    AND f.filename <> '.'
                    AND f.filesize <= :maxsize
                    AND f.component <> 'tool_imageoptimizer'
                    AND NOT (f.component = 'user' AND f.filearea = 'draft')
                    AND f.referencefileid IS NULL
                    {$componentexclusion}",
                $params
            );

            $fs = get_file_storage();
            $filesystem = $fs->get_file_system();
            $finished = false;
            try {
                foreach ($tracking as $id => $row) {
                    if (isset($files[$id])) {
                        $file = $fs->get_file_instance($files[$id]);
                        if ($filesystem->is_file_readable_locally_by_storedfile($file)) {
                            // An image that an earlier run reduced, and that has not
                            // changed since, is re-encoded only when the settings
                            // would change it (unless every image was asked for):
                            // each lossy re-encode lowers its quality again.
                            $onlyifchanged = !$state->all && (int) $row->savedbytes > 0
                                && (int) $row->optimizedsize === (int) $file->get_filesize();
                            try {
                                $this->examined[1]++;
                                $savedbytes = $this->optimize_file($file, $row, $onlyifchanged);
                                if ($savedbytes > 0) {
                                    $state->files++;
                                    $state->savedbytes += $savedbytes;
                                }
                            } catch (\Throwable $e) {
                                mtrace('tool_imageoptimizer: failed to reprocess file id ' .
                                    $file->get_id() . ': ' . $e->getMessage());
                            }
                        }
                    }
                    $state->cursor = (int) $id;
                }
                if ($state->cursor >= $state->lastid || count($tracking) < $limit) {
                    self::finish_reoptimization($state);
                    $finished = true;
                }
            } finally {
                // Saved once per batch, and also when the batch stops early.
                if (!$finished) {
                    set_config('reoptimization', json_encode($state), 'tool_imageoptimizer');
                }
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Queue the summary and clear the completed pass atomically.
     *
     * @param \stdClass $state completed pass and its additional savings
     */
    private static function finish_reoptimization(\stdClass $state): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $task = new send_reoptimization_summary();
        $task->set_custom_data([
            'files' => $state->files,
            'savedbytes' => $state->savedbytes,
        ]);
        if (!\core\task\manager::queue_adhoc_task($task)) {
            throw new \moodle_exception('task:reoptimizationqueuefailed', 'tool_imageoptimizer');
        }
        unset_config('reoptimization', 'tool_imageoptimizer');
        $transaction->allow_commit();
    }

    /**
     * Whether Imagick is available in the environment executing this task.
     *
     * @return bool
     */
    protected function imagick_available(): bool {
        return class_exists('Imagick');
    }

    /**
     * Notify the primary site administrator about suspended optimization.
     *
     * @return bool whether Moodle accepted the email for delivery
     */
    protected function send_imagick_missing_email(): bool {
        $settingsurl = new \moodle_url('/admin/settings.php', ['section' => 'tool_imageoptimizer_settings']);
        return \tool_imageoptimizer\admin_notification::send(
            get_string('task:imagickmissingsubject', 'tool_imageoptimizer'),
            get_string('task:imagickmissingbody', 'tool_imageoptimizer', $settingsurl->out(false))
        );
    }

    /**
     * Largest file, in bytes, that the task selects. An image under the pixel
     * limit is far smaller than this, and reading this much still leaves room in
     * the memory cron runs with (MEMORY_EXTRA) for decoding.
     *
     * @return int
     */
    protected static function max_filesize(): int {
        return 100 * 1024 * 1024;
    }

    /**
     * Delete tracking rows whose file no longer exists in the file storage.
     *
     * A file can be deleted at any time (by its owner, a course reset, a
     * submission purge, ...), and nothing tells this plugin. Without this
     * clean-up the row would keep the file's name indefinitely, and its
     * pathnamehash would stop a later file at the same path from ever being
     * selected for optimization.
     *
     * Each call checks the next $window rows by id, continuing from the last
     * call (config purgecursor), and wraps round at the end of the table.
     *
     * @param int $window number of tracking rows to check in this call
     * @return int number of rows deleted
     */
    public static function purge_orphaned_records(int $window = self::PURGE_WINDOW): int {
        global $DB;

        // Check one window of rows per run, from where the last run stopped, so
        // the cost of a run does not grow with the size of the site.
        $after = (int) get_config('tool_imageoptimizer', 'purgecursor');
        $last = $DB->get_records_sql(
            "SELECT id FROM {tool_imageoptimizer_files} WHERE id > :after ORDER BY id ASC",
            ['after' => $after],
            max(0, $window - 1),
            1
        );
        $upto = $last ? (int) reset($last)->id : null;

        $params = ['after' => $after];
        $range = 'o.id > :after';
        if ($upto !== null) {
            $range .= ' AND o.id <= :upto';
            $params['upto'] = $upto;
        }
        $ids = $DB->get_fieldset_sql(
            "SELECT o.id
               FROM {tool_imageoptimizer_files} o
          LEFT JOIN {files} f ON f.pathnamehash = o.pathnamehash
              WHERE {$range} AND f.id IS NULL",
            $params
        );
        $removed = [0, 0, 0];
        foreach (array_chunk($ids, 1000) as $chunk) {
            // What the report totals lose with these rows.
            [$insql, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $lost = $DB->get_record_sql(
                "SELECT COUNT(1) AS filestracked,
                        COALESCE(SUM(CASE WHEN savedbytes > 0 THEN 1 ELSE 0 END), 0) AS filesoptimized,
                        COALESCE(SUM(savedbytes), 0) AS savedbytes
                   FROM {tool_imageoptimizer_files}
                  WHERE id {$insql}",
                $inparams
            );
            $DB->delete_records_list('tool_imageoptimizer_files', 'id', $chunk);
            $removed[0] -= (int) $lost->filestracked;
            $removed[1] -= (int) $lost->filesoptimized;
            $removed[2] -= (int) $lost->savedbytes;
        }
        if ($removed[0]) {
            \tool_imageoptimizer\report::apply_delta(...$removed);
        }

        // The last window reaches the end of the table: start again from the top.
        $next = $upto ?? 0;
        if ($next !== $after) {
            set_config('purgecursor', $next, 'tool_imageoptimizer');
        }
        return count($ids);
    }

    /**
     * Resize/recompress a single stored file and replace its content in place,
     * then record the result in the tracking table.
     *
     * @param \stored_file $file
     * @param \stdClass|null $tracking existing tracking row when re-evaluating
     * @param bool $onlyifchanged leave the file alone when it already fits the
     *                            maximum dimensions and is in the target format
     * @return int number of bytes saved in this pass
     */
    protected function optimize_file(\stored_file $file, ?\stdClass $tracking = null, bool $onlyifchanged = false): int {
        $originalsize = $file->get_filesize();
        $content = $file->get_content();

        // Inspect declared dimensions before decoding: a small file can claim
        // an enormous canvas, and both GD and Imagick allocate memory based on
        // declared pixels rather than file size. Reject pathological images
        // up front instead of risking memory exhaustion on the cron process.
        // A header whose dimensions cannot be read (0 x 0) is refused too:
        // otherwise its product is 0 and any canvas would pass the guard.
        // The sniffed type must be on the allowlist too, whatever the stored
        // mimetype claims, so only enabled image decoders are reached.
        // Multi-frame images (animated GIF, APNG, animated WebP) are skipped:
        // re-encoding keeps a single frame, irreversibly losing the animation,
        // and every frame is decoded, which the pixel guard does not bound.
        // A file that has aliases pointing at it is skipped as well: replacing
        // it would detach those aliases into standalone copies of the old bytes.
        $imageinfo = @getimagesizefromstring($content);
        $allowedtypes = array_merge(...array_column(
            \tool_imageoptimizer\course_optout::formats_for_context($file->get_contextid()),
            'types'
        ));
        if (
            $imageinfo === false
            || !in_array($imageinfo[2], $allowedtypes, true)
            || $imageinfo[0] < 1
            || $imageinfo[1] < 1
            || $imageinfo[0] * $imageinfo[1] > self::MAX_PIXELS
            || self::is_multi_frame($content, $imageinfo[2])
            || !empty(get_file_storage()->get_references_by_storedfile($file))
        ) {
            // This file cannot (or must not) be decoded or replaced, so it will
            // never be optimized. Record it anyway: without a tracking row it is
            // re-selected and its blob re-read on every run, and because the
            // batch is ordered by id and capped, a cluster of such files would
            // starve everything else from ever being processed.
            $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
            return 0;
        }
        $inputformat = image_type_to_extension($imageinfo[2], false);
        $istiff = in_array($imageinfo[2], [IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM], true);

        if ($istiff && !$this->tiff_available()) {
            mtrace('tool_imageoptimizer: TIFF file id ' . $file->get_id() . ' needs Imagick with TIFF support.');
            $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
            return 0;
        }

        // Clamp administrator-configured values to sane ranges: a quality
        // outside 1-100 or a zero dimension (which makes the resize ratio 0)
        // would otherwise produce degenerate or failed output.
        $maxwidth = max(1, (int) get_config('tool_imageoptimizer', 'maxwidth'));
        $maxheight = max(1, (int) get_config('tool_imageoptimizer', 'maxheight'));
        $quality = min(100, max(1, (int) get_config('tool_imageoptimizer', 'quality')));
        $targetformat = get_config('tool_imageoptimizer', 'targetformat');

        $format = $this->resolve_target_format($file->get_mimetype(), $targetformat);
        if ($format['format'] === 'jpeg' && self::may_have_transparency($content, $imageinfo[2])) {
            // Never turn a transparent image into a JPEG, which cannot hold
            // transparency: optimize it as PNG, as GIF is under "Keep original".
            $format = ['format' => 'png', 'mimetype' => 'image/png'];
        }

        if (
            $onlyifchanged && $imageinfo[0] <= $maxwidth && $imageinfo[1] <= $maxheight
            && $format['mimetype'] === $file->get_mimetype()
        ) {
            // Already reduced, and these settings would only re-encode it at a
            // lower quality: keep the file and its tracking row as they are.
            return 0;
        }

        if ($format['format'] === 'avif' && !static::can_write_avif()) {
            // No AVIF encoder here: leave the file as it is rather than store
            // another format under the image/avif mimetype.
            $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
            return 0;
        }

        if ($istiff && $format['format'] === 'avif' && !static::imagick_can_write_avif()) {
            mtrace('tool_imageoptimizer: TIFF file id ' . $file->get_id() . ' needs Imagick with AVIF support.');
            $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
            return 0;
        }

        $checktiffmetadata = $istiff && !get_config('tool_imageoptimizer', 'allowtiffmetadataloss');
        $keeptiff = $format['format'] === 'tiff';
        $metadata = $checktiffmetadata ? self::tiff_metadata($content, $keeptiff) : [];
        if ($metadata === null || (!$keeptiff && $metadata)) {
            // Unverifiable, or metadata that another format would not carry:
            // decide before decoding the image at all.
            mtrace('tool_imageoptimizer: TIFF file id ' . $file->get_id() .
                ' was left unchanged because its metadata could not be verified.');
            $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
            return 0;
        }

        if (
            $this->imagick_available() &&
            ($format['format'] !== 'avif' || static::imagick_can_write_avif() ||
                !get_config('tool_imageoptimizer', 'allowmetadataloss'))
        ) {
            $newcontent = $this->optimize_with_imagick(
                $content,
                $format['format'],
                $maxwidth,
                $maxheight,
                $quality,
                $inputformat
            );
        } else {
            $newcontent = $this->optimize_with_gd($content, $format['format'], $maxwidth, $maxheight, $quality);
        }

        if ($newcontent === null || strlen($newcontent) >= $originalsize) {
            if ($istiff && $newcontent === null) {
                mtrace('tool_imageoptimizer: TIFF file id ' . $file->get_id() .
                    ' was left unchanged because it has multiple pages or could not be encoded.');
            }
            // Optimization did not help; leave the original file untouched but
            // still record it so it is not re-decoded and re-encoded every run.
            $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
            return 0;
        }

        if ($checktiffmetadata && $keeptiff) {
            $newmetadata = self::tiff_metadata($newcontent, true);
            if ($newmetadata === null || array_diff_assoc($metadata, $newmetadata)) {
                mtrace('tool_imageoptimizer: TIFF file id ' . $file->get_id() .
                    ' was left unchanged because its metadata could not be verified.');
                $this->record_processed($file, $originalsize, $originalsize, null, $tracking);
                return 0;
            }
        }

        // Keep the original filename: components such as labels and pages embed
        // "@@PLUGINFILE@@/<filename>" literally in their HTML content, and that
        // reference is resolved by exact filename at render time. Renaming the
        // file here would silently break any inline image that points at it.
        // The correct content-type is set explicitly below instead.
        $filerecord = [
            'contextid' => $file->get_contextid(),
            'component' => $file->get_component(),
            'filearea'  => $file->get_filearea(),
            'itemid'    => $file->get_itemid(),
            'filepath'  => $file->get_filepath(),
            'filename'  => $file->get_filename(),
            'mimetype'  => $format['mimetype'],
            // Carry the file's ownership and attribution over to the
            // replacement; leaving them out would silently make the file
            // ownerless (no userid, author, licence or source).
            'userid'      => $file->get_userid(),
            'author'      => $file->get_author(),
            'license'     => $file->get_license(),
            'source'      => $file->get_source(),
            'sortorder'   => $file->get_sortorder(),
            'timecreated' => $file->get_timecreated(),
        ];

        $fs = get_file_storage();
        // Swap the content in place. The delete must come first because {files}
        // enforces a unique pathnamehash, so the replacement cannot coexist
        // with the original. If create_file_from_string() throws after the
        // delete (a transient DB error, a full or read-only disk, a concurrent
        // re-create), restore the original from the bytes still held in memory
        // so no user file is ever lost.
        try {
            $file->delete();
            $newfile = $fs->create_file_from_string($filerecord, $newcontent);
        } catch (\Throwable $e) {
            if (
                !$fs->file_exists(
                    $filerecord['contextid'],
                    $filerecord['component'],
                    $filerecord['filearea'],
                    $filerecord['itemid'],
                    $filerecord['filepath'],
                    $filerecord['filename']
                )
            ) {
                $restore = $filerecord;
                $restore['mimetype'] = $file->get_mimetype();
                $fs->create_file_from_string($restore, $content);
            }
            throw $e;
        }

        $this->record_processed($newfile, $originalsize, strlen($newcontent), $file->get_userid(), $tracking, sha1($content));
        $this->reduced++;
        return $originalsize - strlen($newcontent);
    }

    /**
     * Record that a file has been processed, in the tracking table.
     *
     * Called both when a file was optimized (with its new, smaller size) and
     * when it was examined but left untouched (original size for both), so that
     * every eligible file is remembered and is not reconsidered on later runs.
     * The tracking row is keyed by the file's pathnamehash, which is what the
     * selection query joins on. It also stores the file owner, so the privacy
     * provider can find the row without the {files} row still existing.
     *
     * @param \stored_file $file the stored file as it exists after processing
     * @param int $originalsize size in bytes before processing
     * @param int $optimizedsize size in bytes after processing (equal to the
     *                            original when the file was left unchanged)
     * @param int|null $userid owner of the original file; defaults to the owner of $file
     * @param \stdClass|null $tracking existing row when re-evaluating
     * @param string|null $originalhash content hash before this optimization
     */
    private function record_processed(
        \stored_file $file,
        int $originalsize,
        int $optimizedsize,
        ?int $userid = null,
        ?\stdClass $tracking = null,
        ?string $originalhash = null
    ): void {
        global $DB;

        if ($userid === null) {
            $userid = $file->get_userid();
        }

        if ($tracking !== null) {
            if ($optimizedsize >= $originalsize) {
                return;
            }
            // A changed size or content hash means the file was replaced since its last pass.
            $samefile = (int) $tracking->optimizedsize === $originalsize &&
                (empty($tracking->optimizedhash) || $tracking->optimizedhash === $originalhash);
            $firstsize = $samefile ? (int) $tracking->originalsize : $originalsize;
            $saved = max(0, $firstsize - $optimizedsize);
            if ($samefile && (int) $tracking->savedbytes > 0) {
                $originalhash = $tracking->originalhash ?? null;
            }
            $DB->update_record('tool_imageoptimizer_files', (object) [
                'id' => $tracking->id,
                'userid' => $userid ? (int) $userid : null,
                'mimetype' => $file->get_mimetype(),
                'originalsize' => $firstsize,
                'optimizedsize' => $optimizedsize,
                'timeprocessed' => time(),
                'savedbytes' => $saved,
                'originalhash' => $originalhash,
                'optimizedhash' => $file->get_contenthash(),
            ]);
            $this->updated = true;
            $this->added[1] += (int) ($saved > 0) - (int) ($tracking->savedbytes > 0);
            $this->added[2] += $saved - (int) $tracking->savedbytes;
            return;
        }

        $DB->insert_record('tool_imageoptimizer_files', (object) [
            'pathnamehash'  => $file->get_pathnamehash(),
            'originalhash'  => $originalhash,
            'optimizedhash' => $originalhash === null ? null : $file->get_contenthash(),
            'contextid'     => $file->get_contextid(),
            'component'     => $file->get_component(),
            'filearea'      => $file->get_filearea(),
            'itemid'        => $file->get_itemid(),
            'userid'        => $userid ? (int) $userid : null,
            'filename'      => $file->get_filename(),
            'mimetype'      => $file->get_mimetype(),
            'originalsize'  => $originalsize,
            'optimizedsize' => $optimizedsize,
            'timeprocessed' => time(),
            'savedbytes'    => max(0, $originalsize - $optimizedsize),
        ]);
        $this->added[0]++;
        if ($originalsize > $optimizedsize) {
            $this->added[1]++;
            $this->added[2] += $originalsize - $optimizedsize;
        }
    }

    /**
     * Whether the image may have transparent pixels, read from its header.
     *
     * Checked on the raw bytes so that it works the same with or without
     * Imagick. Deliberately conservative: a false positive (an opaque image
     * with an alpha channel) only means the image is kept as PNG instead of
     * being converted to JPEG.
     *
     * @param string $content image bytes
     * @param int $imagetype IMAGETYPE_* constant from getimagesizefromstring()
     * @return bool
     */
    public static function may_have_transparency(string $content, int $imagetype): bool {
        switch ($imagetype) {
            case IMAGETYPE_PNG:
                // Colour type 4 (grey with alpha) or 6 (RGBA) in IHDR, or a tRNS
                // chunk (a transparent colour) before the image data.
                $colourtype = isset($content[25]) ? ord($content[25]) : 0;
                if ($colourtype === 4 || $colourtype === 6) {
                    return true;
                }
                $trns = strpos($content, 'tRNS');
                $idat = strpos($content, 'IDAT');
                return $trns !== false && ($idat === false || $trns < $idat);
            case IMAGETYPE_GIF:
                // A Graphic Control Extension with its transparency flag set.
                $offset = 0;
                while (($pos = strpos($content, "\x21\xF9\x04", $offset)) !== false) {
                    if (isset($content[$pos + 3]) && (ord($content[$pos + 3]) & 1)) {
                        return true;
                    }
                    $offset = $pos + 3;
                }
                return false;
            case IMAGETYPE_WEBP:
                // VP8X: the alpha flag. VP8L: the alpha_is_used bit of its header.
                $chunk = substr($content, 12, 4);
                if ($chunk === 'VP8X') {
                    return isset($content[20]) && (ord($content[20]) & 0x10) !== 0;
                }
                if ($chunk === 'VP8L') {
                    return isset($content[24]) && ((ord($content[24]) >> 4) & 1) === 1;
                }
                return false;
            case IMAGETYPE_AVIF:
                // An alpha plane is an auxiliary image declared in the meta box.
                $head = substr($content, 0, 65536);
                return strpos($head, 'auxiliary:alpha') !== false || strpos($head, 'auxid:1') !== false;
            case IMAGETYPE_TIFF_II:
            case IMAGETYPE_TIFF_MM:
                // TIFF supports several alpha representations; do not flatten them to JPEG.
                return true;
            default:
                return false;
        }
    }

    /**
     * Read comparable native TIFF metadata. Unknown tags, nested directories
     * and oversized values are rejected rather than assuming they are safe.
     *
     * Technical tags are not metadata here: they describe the file, not the
     * picture. Resolution (282, 283, 296) is written again by the encoder, and
     * page number and position (297, 286, 287), the software that wrote the
     * file (305) and the palette and halftone tables (320, 321) belong to the
     * TIFF encoding itself.
     *
     * @param string $content TIFF bytes
     * @param bool $includeorientation compare orientation when retaining TIFF
     * @return array|null tag => type, count and value hash; null if unverifiable
     */
    protected static function tiff_metadata(string $content, bool $includeorientation): ?array {
        $length = strlen($content);
        $header = substr($content, 0, 4);
        if ($header === "II\x2a\x00") {
            [$short, $long] = ['v', 'V'];
        } else if ($header === "MM\x00\x2a") {
            [$short, $long] = ['n', 'N'];
        } else {
            return null;
        }
        if ($length < 8) {
            return null;
        }
        $offset = unpack($long, substr($content, 4, 4))[1];
        if ($offset > $length - 2) {
            return null;
        }
        $count = unpack($short, substr($content, $offset, 2))[1];
        if ($count > intdiv($length - $offset - 2, 12)) {
            return null;
        }
        $structural = [
            256, 257, 258, 259, 262, 266, 273, 277, 278, 279, 284, 317, 322, 323, 324, 325, 338, 339,
            282, 283, 286, 287, 296, 297, 305, 320, 321,
        ];
        $metadata = [
            270, 271, 272, 285, 301, 306, 315, 316, 318, 319,
            332, 333, 334, 336, 700, 33432, 33723, 34377, 34675,
        ];
        if ($includeorientation) {
            $metadata[] = 274;
        } else {
            $structural[] = 274;
        }
        $typesizes = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8];
        $result = [];
        for ($i = 0; $i < $count; $i++) {
            $entry = $offset + 2 + $i * 12;
            $tag = unpack($short, substr($content, $entry, 2))[1];
            if (in_array($tag, $structural, true)) {
                continue;
            }
            if (!in_array($tag, $metadata, true) || isset($result[$tag])) {
                return null;
            }
            $type = unpack($short, substr($content, $entry + 2, 2))[1];
            $values = unpack($long, substr($content, $entry + 4, 4))[1];
            if (!isset($typesizes[$type]) || $values > intdiv(1024 * 1024, $typesizes[$type])) {
                return null;
            }
            $size = $values * $typesizes[$type];
            $valueoffset = $size <= 4 ? $entry + 8 : unpack($long, substr($content, $entry + 8, 4))[1];
            if ($valueoffset > $length - $size) {
                return null;
            }
            if (isset(self::SRGB_CHROMATICITIES[$tag]) && $type === 5) {
                // The white point and primaries of sRGB, which ImageMagick writes
                // on every RGB TIFF, say only what any converted image assumes.
                $expected = self::SRGB_CHROMATICITIES[$tag];
                $issrgb = $values === count($expected);
                for ($v = 0; $issrgb && $v < $values; $v++) {
                    $pair = unpack($long . '2', substr($content, $valueoffset + 8 * $v, 8));
                    $issrgb = $pair[2] > 0 && abs($pair[1] / $pair[2] - $expected[$v]) < 0.001;
                }
                if ($issrgb) {
                    continue;
                }
            }
            $result[$tag] = $type . ':' . $values . ':' . hash('sha256', substr($content, $valueoffset, $size));
        }
        return $result;
    }

    /**
     * Whether the image bytes hold more than one frame.
     *
     * Checked on the raw bytes so that it works the same with or without
     * Imagick. The checks are deliberately conservative: a false positive only
     * means a still image is left unoptimized.
     *
     * @param string $content image bytes
     * @param int $imagetype IMAGETYPE_* constant from getimagesizefromstring()
     * @return bool
     */
    public static function is_multi_frame(string $content, int $imagetype): bool {
        switch ($imagetype) {
            case IMAGETYPE_GIF:
                // Each frame of an animated GIF carries its own graphic control
                // extension (0x21 0xF9 0x04) and image descriptor (0x2C after a
                // block terminator); a still GIF has at most one of each.
                return substr_count($content, "\x21\xF9\x04") > 1
                    || substr_count($content, "\x00\x2C") > 1;
            case IMAGETYPE_PNG:
                // APNG declares its animation in an acTL chunk.
                return strpos($content, 'acTL') !== false;
            case IMAGETYPE_WEBP:
                // Animated WebP carries an ANIM chunk.
                return strpos($content, 'ANIM') !== false;
            case IMAGETYPE_AVIF:
                // Animated AVIF declares the 'avis' brand in its ftyp box.
                return strpos(substr($content, 0, 64), 'avis') !== false;
            default:
                return false;
        }
    }

    /**
     * Decide which image format to encode to, based on the admin setting and
     * the file's current mimetype.
     *
     * @param string $originalmimetype
     * @param string $targetformat one of 'keep', 'jpeg', 'webp', 'avif'
     * @return array{format: string, mimetype: string}
     */
    protected function resolve_target_format(string $originalmimetype, string $targetformat): array {
        if ($targetformat === 'keep') {
            if ($originalmimetype === 'image/png') {
                return ['format' => 'png', 'mimetype' => 'image/png'];
            }
            if ($originalmimetype === 'image/webp') {
                return ['format' => 'webp', 'mimetype' => 'image/webp'];
            }
            if ($originalmimetype === 'image/avif') {
                return ['format' => 'avif', 'mimetype' => 'image/avif'];
            }
            if ($originalmimetype === 'image/tiff') {
                return ['format' => 'tiff', 'mimetype' => 'image/tiff'];
            }
            if ($originalmimetype === 'image/gif') {
                // GIF carries transparency (and possibly animation). Re-encoding
                // it as JPEG would flatten transparent pixels to black, so keep
                // it in a transparency-capable format (PNG) instead.
                return ['format' => 'png', 'mimetype' => 'image/png'];
            }
            return ['format' => 'jpeg', 'mimetype' => 'image/jpeg'];
        }

        if ($targetformat === 'webp') {
            return ['format' => 'webp', 'mimetype' => 'image/webp'];
        }

        if ($targetformat === 'avif') {
            return ['format' => 'avif', 'mimetype' => 'image/avif'];
        }

        return ['format' => 'jpeg', 'mimetype' => 'image/jpeg'];
    }

    /**
     * Resize/recompress image content using the Imagick extension.
     *
     * @param string $content original image bytes
     * @param string $format one of 'jpeg', 'png', 'webp', 'avif', 'tiff'
     * @param int $maxwidth
     * @param int $maxheight
     * @param int $quality
     * @param string|null $inputformat decoder to pin ('jpeg', 'png', 'gif',
     *        'webp', 'avif' or 'tiff'), so ImageMagick never picks a coder from the bytes alone
     * @return string|null encoded image content, or null on failure
     */
    protected function optimize_with_imagick(
        string $content,
        string $format,
        int $maxwidth,
        int $maxheight,
        int $quality,
        ?string $inputformat = null
    ): ?string {
        $previouslimits = self::set_imagick_limits();
        try {
            // Ping first (reads headers only) and refuse multi-frame input:
            // every frame would be decoded, and only one would survive.
            $probe = new \Imagick();
            if ($inputformat !== null) {
                $probe->setFormat($inputformat);
            }
            $probe->pingImageBlob($content);
            $frames = $probe->getNumberImages();
            $probe->destroy();
            if ($frames > 1) {
                return null;
            }

            $im = new \Imagick();
            if ($inputformat !== null) {
                $im->setFormat($inputformat);
            }
            $im->readImageBlob($content);
            if ($im->getNumberImages() > 1) {
                $im->destroy();
                return null;
            }

            if (
                $inputformat === 'tiff' && $format !== 'tiff'
                && !in_array($im->getImageOrientation(), [\Imagick::ORIENTATION_UNDEFINED, \Imagick::ORIENTATION_TOPLEFT], true)
            ) {
                // Rotating pixels while copying an old orientation in EXIF or XMP
                // could rotate them a second time in the destination format.
                foreach (['exif', 'xmp'] as $name) {
                    if (in_array($name, $im->getImageProfiles('*', false), true)) {
                        mtrace('tool_imageoptimizer: cannot safely convert an oriented TIFF with EXIF or XMP.');
                        $im->destroy();
                        return null;
                    }
                }
                $im->autoOrient();
            }

            $width = $im->getImageWidth();
            $height = $im->getImageHeight();
            $ratio = min($maxwidth / $width, $maxheight / $height, 1);
            if ($ratio < 1) {
                $im->resizeImage(
                    (int) round($width * $ratio),
                    (int) round($height * $ratio),
                    \Imagick::FILTER_LANCZOS,
                    1
                );
            }

            // Keep the ICC colour profile (discarding it would shift colours on
            // wide-gamut images) and the EXIF, IPTC and XMP metadata (camera
            // data, orientation, copyright) across the strip, which still
            // removes everything else such as comments and thumbnails.
            $profiles = [];
            foreach (self::PRESERVED_PROFILES as $name) {
                try {
                    $data = $im->getImageProfile($name);
                } catch (\ImagickException $e) {
                    continue;
                }
                if ($data !== '') {
                    $profiles[$name] = $data;
                }
            }

            $im->setImageCompressionQuality($quality);
            $im->stripImage();
            foreach ($profiles as $name => $data) {
                try {
                    $im->profileImage($name, $data);
                } catch (\ImagickException $e) {
                    // The target format cannot carry this profile.
                    continue;
                }
            }
            // The decoder was pinned with setFormat(), and the wand's format
            // wins over the image's when the blob is written: set both, or the
            // file keeps its input format under the new mimetype.
            $im->setFormat($format);
            $im->setImageFormat($format);
            if ($format === 'jpeg') {
                // A JPEG cannot hold transparency: flatten onto white, not onto
                // the colour under the transparent pixels (often black).
                $im->setImageBackgroundColor('white');
                if (defined('\Imagick::ALPHACHANNEL_REMOVE')) {
                    $im->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
                }
                $im->setInterlaceScheme(\Imagick::INTERLACE_PLANE);
            }

            $newcontent = $im->getImageBlob();
            $im->destroy();
            return $newcontent;
        } catch (\ImagickException $e) {
            return null;
        } finally {
            self::restore_imagick_limits($previouslimits);
        }
    }

    /**
     * The ImageMagick resource limits set for the decode.
     *
     * There is no time limit: older ImageMagick releases measured it across the
     * whole process and ended the process when it ran out, which would kill a
     * cron run that handles many images. The pixel, memory and disk limits
     * bound the work of each decode instead.
     *
     * @return int[] Imagick constant name => limit
     */
    public static function imagick_limits(): array {
        return [
            'RESOURCETYPE_AREA'   => self::MAX_PIXELS,
            'RESOURCETYPE_WIDTH'  => 20000,
            'RESOURCETYPE_HEIGHT' => 20000,
            'RESOURCETYPE_MEMORY' => 256 * 1024 * 1024,
            'RESOURCETYPE_MAP'    => 512 * 1024 * 1024,
            'RESOURCETYPE_DISK'   => 1024 * 1024 * 1024,
        ];
    }

    /**
     * Bound ImageMagick's own resource use for the decode, rather than relying
     * on the distribution's policy.xml. The limits are generous for any
     * legitimate upload. They are process-wide, so the previous values are
     * returned for restore_imagick_limits(): other code running later in the
     * same cron process keeps its own limits.
     *
     * @return int[] Imagick resource type => the limit before
     */
    protected static function set_imagick_limits(): array {
        $previous = [];
        foreach (self::imagick_limits() as $name => $value) {
            // Older Imagick builds lack some of these constants.
            if (!defined('\Imagick::' . $name)) {
                continue;
            }
            $type = constant('\Imagick::' . $name);
            try {
                $before = \Imagick::getResourceLimit($type);
                \Imagick::setResourceLimit($type, $value);
                $previous[$type] = (int) $before;
            } catch (\Throwable $e) {
                // A limit the linked ImageMagick does not support is not fatal.
                continue;
            }
        }
        return $previous;
    }

    /**
     * Put back the ImageMagick limits that set_imagick_limits() replaced.
     *
     * @param int[] $previous Imagick resource type => limit
     */
    protected static function restore_imagick_limits(array $previous): void {
        foreach ($previous as $type => $value) {
            try {
                \Imagick::setResourceLimit($type, $value);
            } catch (\Throwable $e) {
                continue;
            }
        }
    }

    /**
     * Whether Imagick can write AVIF.
     *
     * @return bool
     */
    protected static function imagick_can_write_avif(): bool {
        // Asked once per process: queryFormats() lists every coder, and a run
        // can meet many AVIF files.
        if (self::$imagickavif === null) {
            self::$imagickavif = class_exists('Imagick') && !empty(\Imagick::queryFormats('AVIF'));
        }
        return self::$imagickavif;
    }

    /**
     * Whether this GD build can write AVIF.
     *
     * @return bool
     */
    protected static function gd_can_write_avif(): bool {
        return function_exists('imageavif');
    }

    /**
     * Whether any available library can write AVIF.
     *
     * @return bool
     */
    public static function can_write_avif(): bool {
        return static::imagick_can_write_avif() || static::gd_can_write_avif();
    }

    /**
     * Copy the EXIF segment of a JPEG into another JPEG (GD drops all metadata).
     *
     * @param string $source original JPEG bytes
     * @param string $target re-encoded JPEG bytes
     * @return string the target, with the source's EXIF segment after its SOI marker
     */
    protected static function copy_jpeg_exif(string $source, string $target): string {
        if (substr($target, 0, 2) !== "\xFF\xD8") {
            return $target;
        }
        $segment = self::find_jpeg_exif($source);
        if ($segment === null) {
            return $target;
        }
        return "\xFF\xD8" . $segment . substr($target, 2);
    }

    /**
     * Find the EXIF (APP1) segment of a JPEG.
     *
     * @param string $source JPEG bytes
     * @return string|null the whole segment, marker included, or null if there is none
     */
    protected static function find_jpeg_exif(string $source): ?string {
        if (substr($source, 0, 2) !== "\xFF\xD8") {
            return null;
        }
        $pos = 2;
        $length = strlen($source);
        while ($pos + 4 <= $length && $source[$pos] === "\xFF") {
            $marker = ord($source[$pos + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }
            $size = unpack('n', substr($source, $pos + 2, 2))[1];
            if ($marker === 0xE1 && substr($source, $pos + 4, 6) === "Exif\x00\x00") {
                $segment = substr($source, $pos, 2 + $size);
                if (strlen($segment) !== 2 + $size || strlen($segment) > 65537) {
                    return null;
                }
                return $segment;
            }
            $pos += 2 + $size;
        }
        return null;
    }

    /**
     * Read the EXIF Orientation (1-8) of a JPEG.
     *
     * @param string $source JPEG bytes
     * @return int the orientation, or 1 (as stored) when there is none or it cannot be read
     */
    protected static function jpeg_orientation(string $source): int {
        $segment = self::find_jpeg_exif($source);
        if ($segment === null) {
            return 1;
        }
        // The TIFF header follows "FF E1", the length and "Exif\0\0".
        $tiff = substr($segment, 10);
        $order = substr($tiff, 0, 2);
        if ($order === 'II') {
            [$short, $long] = ['v', 'V'];
        } else if ($order === 'MM') {
            [$short, $long] = ['n', 'N'];
        } else {
            return 1;
        }
        if (strlen($tiff) < 8) {
            return 1;
        }
        $ifd = unpack($long, substr($tiff, 4, 4))[1];
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $count = unpack($short, substr($tiff, $ifd, 2))[1];
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];
                return ($value >= 1 && $value <= 8) ? $value : 1;
            }
        }
        return 1;
    }

    /**
     * Turn GD pixels the way an EXIF Orientation says the image is displayed.
     *
     * @param \GdImage $image
     * @param int $orientation EXIF Orientation, 1-8
     * @return \GdImage the upright image (the given one is destroyed if a new one was made)
     */
    protected static function apply_orientation(\GdImage $image, int $orientation): \GdImage {
        // Angles of imagerotate() are counter-clockwise. 5 and 7 are mirrored
        // rotations: turn first, then flip.
        $angles = [3 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90];
        if (isset($angles[$orientation])) {
            $rotated = imagerotate($image, $angles[$orientation], 0);
            if ($rotated === false) {
                return $image;
            }
            imagedestroy($image);
            $image = $rotated;
        }
        if ($orientation === 2 || $orientation === 5 || $orientation === 7) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } else if ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        return $image;
    }

    /**
     * Whether this GD build can write WebP.
     *
     * @return bool
     */
    protected static function gd_can_write_webp(): bool {
        return function_exists('imagewebp');
    }

    /**
     * Resize/recompress image content using the GD extension (fallback when
     * Imagick is not available).
     *
     * @param string $content original image bytes
     * @param string $format one of 'jpeg', 'png', 'webp', 'avif'
     * @param int $maxwidth
     * @param int $maxheight
     * @param int $quality
     * @return string|null encoded image content, or null on failure
     */
    protected function optimize_with_gd(string $content, string $format, int $maxwidth, int $maxheight, int $quality): ?string {
        if ($format === 'avif' && !static::gd_can_write_avif()) {
            return null;
        }
        if ($format === 'webp' && !static::gd_can_write_webp()) {
            // This GD build cannot write WebP: leave the file as it is rather
            // than store another format under the image/webp mimetype.
            return null;
        }
        $original = $content;
        $image = @imagecreatefromstring($content);
        if ($image === false) {
            return null;
        }
        if ($format !== 'jpeg') {
            // GD drops the EXIF Orientation, and only a JPEG gets its EXIF back
            // (copy_jpeg_exif()): turn the pixels instead, or the photo is
            // shown sideways or mirrored.
            $image = self::apply_orientation($image, self::jpeg_orientation($original));
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min($maxwidth / $width, $maxheight / $height, 1);

        if ($ratio < 1) {
            $newwidth = (int) round($width * $ratio);
            $newheight = (int) round($height * $ratio);
            $resized = imagescale($image, $newwidth, $newheight);
            if ($resized !== false) {
                imagedestroy($image);
                $image = $resized;
            }
        }

        if ($format === 'jpeg') {
            // A JPEG cannot hold transparency, and GD writes the colour under a
            // transparent pixel, which is black: paint those pixels white instead.
            $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagealphablending($flat, true);
            imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            imagedestroy($image);
            $image = $flat;
        } else {
            // Keep the alpha channel: without this, GD writes a PNG with every
            // transparent pixel opaque (black).
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();

        if ($format === 'avif') {
            $success = imageavif($image, null, $quality);
        } else if ($format === 'webp') {
            $success = imagewebp($image, null, $quality);
        } else if ($format === 'png') {
            $success = imagepng($image, null, (int) round((100 - $quality) / 100 * 9));
        } else {
            imageinterlace($image, true);
            $success = imagejpeg($image, null, $quality);
        }

        $content = ob_get_clean();
        imagedestroy($image);
        if (!$success) {
            return null;
        }
        if ($format === 'jpeg') {
            $content = self::copy_jpeg_exif($original, $content);
        }
        return $content;
    }
}
