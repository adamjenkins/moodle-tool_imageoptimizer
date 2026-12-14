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
 * Report data for tool_imageoptimizer.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

/**
 * Provides the data of the administrator report, and the row query both reports share.
 *
 * Cost model, for sites with hundreds of thousands of tracked images:
 * - the totals are cached; the scheduled task adjusts them by what each run
 *   inserted or deleted, and recounts the whole table only when the cache is
 *   empty or a day old, so neither a page view nor a normal run scans the table;
 * - every list pages over the tracking table alone, sorted on an index
 *   (savedbytes, timeprocessed), and joins the files, contexts and modules for
 *   the rows of that page only;
 * - context links are built from joined columns, with no query per row.
 */
class report {
    /** Number of files in the "top savings" and "most recent" lists. */
    const LIST_SIZE = 5;

    /** Cache key of the site totals. */
    const CACHE_KEY = 'site';

    /** Age after which the task recounts the totals from the table, to correct any drift. */
    const STATS_MAX_AGE = DAYSECS;

    /** Sortable columns of the file lists, mapped to the SQL they sort on. */
    const SORT_COLUMNS = [
        'filename' => 'o.filename',
        'originalsize' => 'o.originalsize',
        'optimizedsize' => 'o.optimizedsize',
        'savedbytes' => 'o.savedbytes',
        'timeprocessed' => 'o.timeprocessed',
    ];

    /** Columns the site-wide list may sort on: the indexed ones, so no page view sorts the whole table. */
    const SITE_SORT_COLUMNS = ['savedbytes', 'timeprocessed'];

    /**
     * Totals over the whole tracking table, computed now. Pages use get_site_stats().
     *
     * @return \stdClass containing filestracked, filesoptimized and savedbytes.
     */
    public static function get_summary(): \stdClass {
        global $DB;

        return self::summary_from_record($DB->get_record_sql(
            "SELECT COUNT(1) AS filestracked,
                    COALESCE(SUM(CASE WHEN savedbytes > 0 THEN 1 ELSE 0 END), 0) AS filesoptimized,
                    COALESCE(SUM(savedbytes), 0) AS savedbytes
               FROM {tool_imageoptimizer_files}"
        ));
    }

    /**
     * Totals as integers, from a COUNT/SUM record.
     *
     * @param \stdClass $record with filestracked, filesoptimized and savedbytes
     * @return \stdClass
     */
    public static function summary_from_record(\stdClass $record): \stdClass {
        return (object) [
            'filestracked' => (int) $record->filestracked,
            'filesoptimized' => (int) $record->filesoptimized,
            'savedbytes' => (int) $record->savedbytes,
        ];
    }

    /**
     * The site totals and lists, from the cache, computed once if the cache is empty.
     *
     * @return \stdClass with summary, topsavings, recent and timebuilt.
     */
    public static function get_site_stats(): \stdClass {
        $stats = \cache::make('tool_imageoptimizer', 'sitestats')->get(self::CACHE_KEY);
        if ($stats instanceof \stdClass) {
            return $stats;
        }
        return self::rebuild_site_stats();
    }

    /**
     * Recount the site totals from the table, refresh the lists and store them in the cache.
     *
     * @return \stdClass with summary, topsavings, recent and timebuilt.
     */
    public static function rebuild_site_stats(): \stdClass {
        $generation = self::get_generation();
        $stats = (object) [
            'summary' => self::get_summary(),
            'topsavings' => [],
            'recent' => [],
            'timebuilt' => time(),
        ];
        return self::store($stats, $generation);
    }

    /**
     * Adjust the cached totals by what a task run changed, and refresh the two short lists.
     *
     * Recounts from the table instead when there is nothing cached, or the cached
     * totals are older than STATS_MAX_AGE.
     *
     * @param int $tracked change in the number of tracking rows
     * @param int $optimized change in the number of rows with a saving
     * @param int $savedbytes change in the bytes saved
     * @return \stdClass with summary, topsavings, recent and timebuilt.
     */
    public static function apply_delta(int $tracked, int $optimized, int $savedbytes): \stdClass {
        $generation = self::get_generation();
        $stats = \cache::make('tool_imageoptimizer', 'sitestats')->get(self::CACHE_KEY);
        if (!($stats instanceof \stdClass) || $stats->timebuilt < time() - self::STATS_MAX_AGE) {
            return self::rebuild_site_stats();
        }
        $stats->summary = (object) [
            'filestracked' => max(0, $stats->summary->filestracked + $tracked),
            'filesoptimized' => max(0, $stats->summary->filesoptimized + $optimized),
            'savedbytes' => max(0, $stats->summary->savedbytes + $savedbytes),
        ];
        return self::store($stats, $generation);
    }

    /**
     * Refresh the short lists and store the stats, unless they were invalidated meanwhile.
     *
     * @param \stdClass $stats the stats to store; its lists are refreshed here
     * @param int $generation the generation read before the totals were computed
     * @return \stdClass the stats
     */
    protected static function store(\stdClass $stats, int $generation): \stdClass {
        $stats->topsavings = array_values(self::get_top_savings());
        $stats->recent = array_values(self::get_recent_optimizations());
        $cache = \cache::make('tool_imageoptimizer', 'sitestats');
        if (self::get_generation() === $generation) {
            $cache->set(self::CACHE_KEY, $stats);
        } else {
            // Rows were deleted while these were computed (a privacy request): they may
            // still name the deleted files, so do not keep them.
            $cache->delete(self::CACHE_KEY);
        }
        return $stats;
    }

    /**
     * Forget the cached site totals, for example after a privacy request deleted rows.
     *
     * Also moves the generation on, so a rebuild that read the table before the
     * deletion does not store what it read.
     */
    public static function invalidate_site_stats(): void {
        set_config('statsgeneration', self::get_generation() + 1, 'tool_imageoptimizer');
        \cache::make('tool_imageoptimizer', 'sitestats')->delete(self::CACHE_KEY);
    }

    /**
     * The current stats generation, read from the database, not from the config cache.
     *
     * @return int
     */
    protected static function get_generation(): int {
        global $DB;

        return (int) $DB->get_field('config_plugins', 'value', [
            'plugin' => 'tool_imageoptimizer',
            'name' => 'statsgeneration',
        ]);
    }

    /**
     * SQL for reduced files, with what a list needs to show each row without further queries.
     *
     * The component, area and item come from the file itself (the tracking row
     * copies them); the file is also what tells a file that still exists from a
     * row the clean-up has not reached yet. The context and, for activities, the
     * module name are joined to build the context link.
     *
     * @param string $where extra conditions, starting with AND, on alias o
     * @return string
     */
    public static function rows_sql(string $where = ''): string {
        $ctxfields = \context_helper::get_preload_record_columns_sql('ctx');
        return "SELECT o.id, o.filename, o.contextid, f.component, f.filearea, f.itemid,
                       o.originalsize, o.optimizedsize, o.savedbytes, o.timeprocessed,
                       f.id AS fileid, f.filepath,
                       ctx.contextlevel AS contextlevel, ctx.instanceid AS contextinstanceid,
                       md.name AS modname, {$ctxfields}
                  FROM {tool_imageoptimizer_files} o
             LEFT JOIN {files} f ON f.pathnamehash = o.pathnamehash
             LEFT JOIN {context} ctx ON ctx.id = o.contextid
             LEFT JOIN {course_modules} cm ON ctx.contextlevel = " . CONTEXT_MODULE . " AND cm.id = ctx.instanceid
             LEFT JOIN {modules} md ON md.id = cm.module
                 WHERE o.savedbytes > 0 {$where}";
    }

    /**
     * Turn a row of rows_sql() into what the lists and exports show.
     *
     * Preloads the row's context into the context cache and computes the context link.
     *
     * @param \stdClass $row a row of rows_sql()
     * @return \stdClass the same row, with contexturl (string or null)
     */
    public static function prepare_row(\stdClass $row): \stdClass {
        if (!empty($row->ctxid)) {
            \context_helper::preload_from_record($row);
        }
        $url = self::get_context_url($row);
        $row->contexturl = $url ? $url->out(false) : null;
        return $row;
    }

    /**
     * ORDER BY for a list of files: the first sortable column given, then the row id.
     *
     * One key only, so the database can read it straight off an index; columns that
     * are not sortable are ignored.
     *
     * @param array $sortcolumns column name => SORT_ASC or SORT_DESC
     * @param array|null $allowed sortable column names, or null for all of SORT_COLUMNS
     * @return string
     */
    public static function order_sql(array $sortcolumns, ?array $allowed = null): string {
        foreach ($sortcolumns as $column => $direction) {
            if (!isset(self::SORT_COLUMNS[$column]) || ($allowed !== null && !in_array($column, $allowed))) {
                continue;
            }
            $dir = $direction == SORT_ASC ? ' ASC' : ' DESC';
            return self::SORT_COLUMNS[$column] . $dir . ', o.id' . $dir;
        }
        return 'o.timeprocessed DESC, o.id DESC';
    }

    /**
     * Get one page of reduced files.
     *
     * The page is chosen on the tracking table alone (an index walk), and only its
     * rows are then joined to files, contexts and modules, so a deep page costs no
     * join for the rows it skips.
     *
     * @param string $where extra conditions on alias o, starting with AND
     * @param array $params parameters of $where
     * @param string $order ORDER BY from order_sql()
     * @param int $limitfrom first row
     * @param int $limitnum number of rows
     * @return \stdClass[] rows of rows_sql(), not yet prepared, in page order
     */
    public static function get_page(string $where, array $params, string $order, int $limitfrom, int $limitnum): array {
        global $DB;

        $ids = array_keys($DB->get_records_sql(
            "SELECT o.id FROM {tool_imageoptimizer_files} o WHERE o.savedbytes > 0 {$where} ORDER BY {$order}",
            $params,
            $limitfrom,
            $limitnum
        ));
        if (!$ids) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pageid');
        $records = $DB->get_records_sql(self::rows_sql(" AND o.id {$insql}"), $inparams);
        $page = [];
        foreach ($ids as $id) {
            if (isset($records[$id])) {
                $page[] = $records[$id];
            }
        }
        return $page;
    }

    /**
     * Get one page of reduced files across the site.
     *
     * Only the indexed columns sort the site-wide list (SITE_SORT_COLUMNS).
     *
     * @param array $sortcolumns column name => SORT_ASC or SORT_DESC
     * @param int $limitfrom first row
     * @param int $limitnum number of rows
     * @return \stdClass[]
     */
    public static function get_files(array $sortcolumns, int $limitfrom, int $limitnum): array {
        $order = self::order_sql($sortcolumns, self::SITE_SORT_COLUMNS);
        return array_map([self::class, 'prepare_row'], self::get_page('', [], $order, $limitfrom, $limitnum));
    }

    /**
     * Get the five tracked files with the largest savings (index on savedbytes).
     *
     * @return \stdClass[] Files ordered by savings, then tracking ID.
     */
    public static function get_top_savings(): array {
        return self::get_files(['savedbytes' => SORT_DESC], 0, self::LIST_SIZE);
    }

    /**
     * Get the five most recently optimized files (index on timeprocessed).
     *
     * @return \stdClass[] Files ordered by processing time, then tracking ID.
     */
    public static function get_recent_optimizations(): array {
        return self::get_files(['timeprocessed' => SORT_DESC], 0, self::LIST_SIZE);
    }

    /**
     * Get all optimized files for export, most recent first.
     *
     * Rows are prepared one at a time as they are read, so memory stays flat.
     *
     * @return \Generator of rows of rows_sql(), prepared
     */
    public static function get_optimized_files(): \Generator {
        global $DB;

        $records = $DB->get_recordset_sql(self::rows_sql() . ' ORDER BY ' . self::order_sql([]));
        try {
            foreach ($records as $record) {
                yield self::prepare_row($record);
            }
        } finally {
            $records->close();
        }
    }

    /**
     * Get the columns used by the CSV export.
     *
     * @return array
     */
    public static function get_export_columns(): array {
        return [
            get_string('report:filename', 'tool_imageoptimizer'),
            get_string('report:context', 'tool_imageoptimizer'),
            get_string('report:originalbytes', 'tool_imageoptimizer'),
            get_string('report:optimizedbytes', 'tool_imageoptimizer'),
            get_string('report:savedbytes', 'tool_imageoptimizer'),
            get_string('report:processedutc', 'tool_imageoptimizer'),
        ];
    }

    /**
     * Format an optimized file for CSV export.
     *
     * A row the viewer may not see (visible = false, set by the course report)
     * is exported without its name and link.
     *
     * @param \stdClass $file A tracked file record.
     * @return array
     */
    public static function format_export_row(\stdClass $file): array {
        if (isset($file->visible) && !$file->visible) {
            $filename = get_string('report:hiddenfile', 'tool_imageoptimizer');
            $contexturl = '';
        } else {
            $filename = $file->filename;
            // Moodle 5.0's original CSV writer does not escape spreadsheet formulas.
            if (preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/', $filename)) {
                $filename = "'" . $filename;
            }
            if (property_exists($file, 'contexturl')) {
                $contexturl = (string) $file->contexturl;
            } else {
                $url = self::get_context_url($file);
                $contexturl = $url ? $url->out(false) : '';
            }
        }
        return [
            $filename,
            $contexturl,
            (int) $file->originalsize,
            (int) $file->optimizedsize,
            (int) $file->savedbytes,
            gmdate('Y-m-d H:i:s', (int) $file->timeprocessed),
        ];
    }

    /**
     * Get the Moodle context URL for a tracked file that still exists.
     *
     * An activity's link is built from the module name joined by rows_sql(), as
     * context_module::get_url() would run one query per row.
     *
     * @param \stdClass $file A tracked file record.
     * @return \moodle_url|null The context URL, or null if the file or context no longer exists.
     */
    public static function get_context_url(\stdClass $file): ?\moodle_url {
        if (empty($file->fileid)) {
            return null;
        }
        if (
            !empty($file->modname) && !empty($file->contextinstanceid) &&
            isset($file->contextlevel) && (int) $file->contextlevel === CONTEXT_MODULE
        ) {
            return new \moodle_url('/mod/' . $file->modname . '/view.php', ['id' => (int) $file->contextinstanceid]);
        }

        $context = \context::instance_by_id((int) $file->contextid, IGNORE_MISSING);
        if (!$context) {
            return null;
        }
        return $context->get_url();
    }
}
