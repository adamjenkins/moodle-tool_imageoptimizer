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
            if ((bool) $record->optout === $optout) {
                return;
            }
            $record->optout = (int) $optout;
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
