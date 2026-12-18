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

namespace tool_imageoptimizer;

/**
 * Per-course opt-out: teachers can exclude the files of their course from optimization.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_optout {
    /** @var string Table holding the opt-outs. */
    const TABLE = 'tool_imageoptimizer_course';

    /**
     * Get the stored overrides for a course.
     *
     * @param int $courseid course id
     * @return \stdClass|null
     */
    public static function get_settings(int $courseid): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['courseid' => $courseid]);
        return $record ?: null;
    }

    /**
     * Save explicit course settings; null values inherit the administrator's defaults.
     *
     * @param int $courseid course id
     * @param int|null $enabled explicit activation, or null
     * @param array|null $formats format keys, or null
     */
    public static function save_settings(int $courseid, ?int $enabled, ?array $formats): void {
        global $DB;
        if ($enabled !== null && !in_array($enabled, [0, 1], true)) {
            throw new \invalid_parameter_exception('Invalid course activation setting');
        }
        if ($formats !== null) {
            $known = array_keys(\tool_imageoptimizer\task\process_images::SOURCE_FORMATS);
            if (array_diff($formats, $known)) {
                throw new \invalid_parameter_exception('Invalid source format');
            }
            $formats = array_values(array_intersect($known, $formats));
        }
        $record = self::get_settings($courseid);
        $wasoptedout = $record && (bool) $record->optout;
        $values = (object) [
            'courseid' => $courseid,
            'optout' => (int) ($enabled === 0),
            'enabled' => $enabled,
            'sourceformats' => $formats === null ? null : ',' . implode(',', $formats) . ',',
            'timemodified' => time(),
        ];
        if ($record) {
            $values->id = $record->id;
            $DB->update_record(self::TABLE, $values);
            $recordid = (int) $record->id;
        } else {
            $recordid = (int) $DB->insert_record(self::TABLE, $values);
        }
        if ($wasoptedout !== (bool) $values->optout) {
            \tool_imageoptimizer\event\course_optout_updated::create_for_course(
                $courseid,
                $recordid,
                (bool) $values->optout
            )->trigger();
        }
    }

    /**
     * Source formats effective for a file's context.
     *
     * @param int $contextid file context
     * @return array enabled format definitions
     */
    public static function formats_for_context(int $contextid): array {
        $formats = \tool_imageoptimizer\task\process_images::enabled_source_formats();
        if (!self::is_allowed()) {
            return $formats;
        }
        $context = \context::instance_by_id($contextid);
        $coursecontext = $context->get_course_context(false);
        $record = $coursecontext ? self::get_settings($coursecontext->instanceid) : null;
        if ($record && $record->sourceformats !== null) {
            $formats = array_intersect_key(
                \tool_imageoptimizer\task\process_images::SOURCE_FORMATS,
                array_flip(explode(',', $record->sourceformats))
            );
        }
        return $formats;
    }

    /**
     * Whether any files can be eligible when the site default is disabled.
     *
     * @return bool
     */
    public static function any_explicitly_enabled(): bool {
        global $DB;
        return self::is_allowed() && $DB->record_exists(self::TABLE, ['enabled' => 1]);
    }

    /**
     * Whether a course explicitly selected a source format.
     *
     * @param string $format source format key
     * @return bool
     */
    public static function any_custom_format(string $format): bool {
        global $DB;
        if (!self::is_allowed() || !isset(\tool_imageoptimizer\task\process_images::SOURCE_FORMATS[$format])) {
            return false;
        }
        $condition = $DB->sql_like('sourceformats', ':format', true, true);
        return $DB->record_exists_select(self::TABLE, $condition, ['format' => '%,' . $format . ',%']);
    }

    /**
     * Build the per-course format and activation condition before applying the batch limit.
     *
     * The query must join the file context as ctx and the file as f.
     *
     * @param bool $tiffavailable whether TIFF can be decoded
     * @return array SQL and parameters
     */
    public static function selection_sql(bool $tiffavailable): array {
        global $DB;
        $defaults = \tool_imageoptimizer\task\process_images::enabled_source_formats();
        $siteenabled = (bool) get_config('tool_imageoptimizer', 'enabled');
        $allowcourses = self::is_allowed() && $DB->record_exists_select(
            self::TABLE,
            'optout = 1 OR enabled IS NOT NULL OR sourceformats IS NOT NULL'
        );
        $prefix = $DB->sql_concat('cctx.path', "'/'");
        $descendant = $DB->sql_substr('ctx.path', 1, $DB->sql_length($prefix));
        $coursejoin = ' FROM {' . self::TABLE . '} oc JOIN {context} cctx ' .
            'ON cctx.instanceid = oc.courseid AND cctx.contextlevel = ' . CONTEXT_COURSE .
            " WHERE (ctx.id = cctx.id OR {$descendant} = {$prefix})";
        $conditions = [];
        $params = [];
        foreach (\tool_imageoptimizer\task\process_images::SOURCE_FORMATS as $key => $format) {
            if ($key === 'tiff' && !$tiffavailable) {
                continue;
            }
            $defaultformat = isset($defaults[$key]);
            $defaultallowed = $siteenabled && $defaultformat;
            if (!$allowcourses) {
                if (!$defaultallowed) {
                    continue;
                }
                $selection = '1 = 1';
            } else {
                $defaultenabled = $siteenabled ? '1' : '0';
                $enabled = "COALESCE(oc.enabled, CASE WHEN oc.optout = 1 THEN 0 ELSE {$defaultenabled} END)";
                $likeparam = 'courselike' . $key;
                $formatmatch = $DB->sql_like('oc.sourceformats', ':' . $likeparam, true, true);
                $params[$likeparam] = '%,' . $key . ',%';
                if ($defaultformat) {
                    $formatmatch = "(oc.sourceformats IS NULL OR {$formatmatch})";
                }
                $override = "EXISTS (SELECT 1 {$coursejoin} AND {$enabled} = 1 AND {$formatmatch})";
                $selection = $defaultallowed
                    ? "({$override} OR NOT EXISTS (SELECT 1 {$coursejoin}))" : $override;
            }
            $param = 'coursefmt' . $key;
            $conditions[] = "(f.mimetype = :{$param} AND {$selection})";
            $params[$param] = $format['mimetype'];
        }
        return [$conditions ? '(' . implode(' OR ', $conditions) . ')' : '1 = 0', $params];
    }

    /**
     * Whether teachers are allowed to opt their courses out (site setting, on by default).
     *
     * @return bool
     */
    public static function is_allowed(): bool {
        $value = get_config('tool_imageoptimizer', 'allowcourseoptout');
        return $value === false || $value === null || (bool) $value;
    }

    /**
     * Whether the files of a course are excluded from optimization.
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_opted_out(int $courseid): bool {
        global $DB;
        return self::is_allowed() && $DB->record_exists(self::TABLE, ['courseid' => $courseid, 'optout' => 1]);
    }

    /**
     * Opt a course out of, or back into, image optimization.
     *
     * Files already optimized are not restored: the plugin keeps no backup.
     *
     * @param int $courseid
     * @param bool $optout
     */
    public static function set_opted_out(int $courseid, bool $optout): void {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['courseid' => $courseid]);
        if ($record) {
            if ((bool) $record->optout === $optout && $record->enabled === null) {
                return;
            }
            $record->optout = (int) $optout;
            $record->enabled = null;
            $record->timemodified = time();
            $DB->update_record(self::TABLE, $record);
            $recordid = (int) $record->id;
        } else if ($optout) {
            $recordid = (int) $DB->insert_record(self::TABLE, (object) [
                'courseid' => $courseid,
                'optout' => 1,
                'timemodified' => time(),
            ]);
        } else {
            return;
        }
        \tool_imageoptimizer\event\course_optout_updated::create_for_course($courseid, $recordid, $optout)->trigger();
    }

    /**
     * SQL condition excluding the files of opted-out courses (the course context and
     * everything below it). The query must join the file's context as "ctx".
     *
     * @return string empty when nothing has to be excluded
     */
    public static function get_exclusion_sql(): string {
        global $DB;
        if (!self::is_allowed() || !$DB->record_exists(self::TABLE, ['optout' => 1])) {
            return '';
        }
        $prefix = $DB->sql_concat('cctx.path', "'/'");
        $descendant = $DB->sql_substr('ctx.path', 1, $DB->sql_length($prefix));
        return "AND NOT EXISTS (
                    SELECT 1
                      FROM {" . self::TABLE . "} oc
                      JOIN {context} cctx ON cctx.instanceid = oc.courseid AND cctx.contextlevel = " . CONTEXT_COURSE . "
                     WHERE oc.optout = 1 AND (ctx.id = cctx.id OR {$descendant} = {$prefix})
                )";
    }

    /**
     * Forget the opt-out of a deleted course.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $event->objectid]);
    }
}
