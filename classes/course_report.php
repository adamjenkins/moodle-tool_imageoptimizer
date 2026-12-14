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
 * Course report data, with the names of files the viewer cannot open withheld.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

/**
 * Provides course report data.
 *
 * Cost model: the course's context ids are read first (context.path index), and
 * every query then filters the tracking table on contextid (its index): the totals
 * are one aggregate, the lists page over the course's rows only; the file browser
 * is asked about each row actually shown or exported, never about every file of
 * the course.
 */
class course_report {
    /** Components whose files belong to questions; the file browser does not serve them. */
    const QUESTION_COMPONENTS = ['question'];

    /**
     * Whether the course report is enabled (on by default).
     *
     * @return bool
     */
    public static function is_allowed(): bool {
        $value = get_config('tool_imageoptimizer', 'allowcoursereport');
        return $value === false || $value === null || (bool) $value;
    }

    /**
     * SQL condition and params restricting tracking rows (alias o) to a course and the contexts inside it.
     *
     * The context ids are read first, with a plain LIKE on the path as core's
     * context::get_child_contexts() does: a case-sensitive sql_like() adds a binary
     * collation on MySQL, which stops the path index from being used.
     *
     * @param \context_course $coursecontext Course context.
     * @return array [sql starting with AND, params]
     */
    protected static function course_where(\context_course $coursecontext): array {
        global $DB;

        $ids = $DB->get_fieldset_sql(
            "SELECT id FROM {context} WHERE path = :path OR path LIKE :children",
            ['path' => $coursecontext->path, 'children' => $coursecontext->path . '/%']
        );
        $ids[] = $coursecontext->id;
        [$insql, $params] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED, 'coursectx');
        return [" AND o.contextid {$insql}", $params];
    }

    /**
     * Totals over every tracked image in the course and its activities.
     *
     * The totals are counts and bytes only; names are never part of them.
     *
     * @param \context_course $coursecontext Course context.
     * @return \stdClass containing filestracked, filesoptimized and savedbytes.
     */
    public static function get_summary(\context_course $coursecontext): \stdClass {
        global $DB;

        [$where, $params] = self::course_where($coursecontext);
        return report::summary_from_record($DB->get_record_sql(
            "SELECT COUNT(1) AS filestracked,
                    COALESCE(SUM(CASE WHEN o.savedbytes > 0 THEN 1 ELSE 0 END), 0) AS filesoptimized,
                    COALESCE(SUM(o.savedbytes), 0) AS savedbytes
               FROM {tool_imageoptimizer_files} o
              WHERE 1 = 1 {$where}",
            $params
        ));
    }

    /**
     * Get one page of reduced files in the course, each marked visible or not for the current user.
     *
     * @param \context_course $coursecontext Course context.
     * @param array $sortcolumns column name => SORT_ASC or SORT_DESC
     * @param int $limitfrom first row
     * @param int $limitnum number of rows
     * @return \stdClass[]
     */
    public static function get_files(\context_course $coursecontext, array $sortcolumns, int $limitfrom, int $limitnum): array {
        [$where, $params] = self::course_where($coursecontext);
        $rows = report::get_page($where, $params, report::order_sql($sortcolumns), $limitfrom, $limitnum);
        return array_map([self::class, 'prepare_row'], $rows);
    }

    /**
     * Get the course's five files with the largest savings.
     *
     * @param \context_course $coursecontext Course context.
     * @return \stdClass[]
     */
    public static function get_top_savings(\context_course $coursecontext): array {
        return self::get_files($coursecontext, ['savedbytes' => SORT_DESC], 0, report::LIST_SIZE);
    }

    /**
     * Get the course's five most recently optimized files.
     *
     * @param \context_course $coursecontext Course context.
     * @return \stdClass[]
     */
    public static function get_recent_optimizations(\context_course $coursecontext): array {
        return self::get_files($coursecontext, ['timeprocessed' => SORT_DESC], 0, report::LIST_SIZE);
    }

    /**
     * Iterate the course's optimized files for CSV export, most recent first.
     *
     * @param \context_course $coursecontext Course context.
     * @return \Generator
     */
    public static function get_optimized_files(\context_course $coursecontext): \Generator {
        global $DB;

        [$where, $params] = self::course_where($coursecontext);
        $records = $DB->get_recordset_sql(report::rows_sql($where) . ' ORDER BY ' . report::order_sql([]), $params);
        try {
            foreach ($records as $record) {
                yield self::prepare_row($record);
            }
        } finally {
            $records->close();
        }
    }

    /**
     * Prepare a row for display and mark whether the current user may see its name and link.
     *
     * @param \stdClass $row a row of report::rows_sql()
     * @return \stdClass
     */
    public static function prepare_row(\stdClass $row): \stdClass {
        $row = report::prepare_row($row);
        $row->visible = self::can_view($row);
        if (!$row->visible) {
            $row->contexturl = null;
        }
        return $row;
    }

    /**
     * Whether the current user can open this file in the course.
     *
     * Activity files follow each activity's own file-browser rules (hidden
     * activities, availability, the activity's group checks), plus separate groups
     * for assignment submissions, which the assignment's rules do not check. Question
     * files in a question bank, which the file browser does not serve, need
     * moodle/question:viewall; those of attempts are withheld.
     * Any error counts as "cannot open": one broken activity must not break the page.
     *
     * @param \stdClass $file Tracked file and storage metadata.
     * @return bool
     */
    public static function can_view(\stdClass $file): bool {
        if (empty($file->fileid) || $file->filepath === null) {
            return false;
        }
        try {
            $context = \context::instance_by_id((int) $file->contextid, IGNORE_MISSING);
            if (!$context) {
                return false;
            }
            if (in_array($file->component, self::QUESTION_COMPONENTS) || strpos($file->component, 'qtype_') === 0) {
                return self::can_view_question_file($context);
            }
            if (!self::can_view_submission_group($file, $context)) {
                return false;
            }
            $info = get_file_browser()->get_file_info(
                $context,
                $file->component,
                $file->filearea,
                $file->itemid,
                $file->filepath,
                $file->filename
            );
            if (!$info || !$info->is_readable()) {
                return false;
            }
            // The module's callback is told only the file area, not the component, so
            // check that the file it found is the tracked one and not a namesake.
            $params = $info->get_params();
            return (string) $params['contextid'] === (string) $file->contextid &&
                $params['component'] === $file->component &&
                $params['filearea'] === $file->filearea &&
                (string) $params['itemid'] === (string) $file->itemid &&
                $params['filepath'] === $file->filepath &&
                $params['filename'] === $file->filename;
        } catch (\Throwable $e) {
            debugging('tool_imageoptimizer: cannot check access to tracked file ' . $file->id . ': ' .
                $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
    }

    /**
     * Whether the current user can see the questions whose files are stored in this context.
     *
     * Only question banks (mod_qbank) qualify. A question file in any other
     * activity, such as a quiz, belongs to an attempt (an essay's attachment, for
     * example), which only the activity's own review rules may show: its name is
     * withheld.
     *
     * @param \context $context the file's context
     * @return bool
     */
    protected static function can_view_question_file(\context $context): bool {
        if ($context->contextlevel != CONTEXT_MODULE) {
            return false;
        }
        $modinfo = get_fast_modinfo($context->get_course_context()->instanceid);
        $cm = $modinfo->get_cms()[$context->instanceid] ?? null;
        if (!$cm || $cm->modname !== 'qbank' || !$cm->uservisible) {
            return false;
        }
        return has_capability('moodle/question:viewall', $context);
    }

    /**
     * Enforce separate-group restrictions on assignment submissions.
     *
     * @param \stdClass $file Tracked file and storage metadata.
     * @param \context $context File context.
     * @return bool
     */
    private static function can_view_submission_group(\stdClass $file, \context $context): bool {
        global $DB, $USER;

        if (strpos($file->component, 'assignsubmission_') !== 0 || $context->contextlevel != CONTEXT_MODULE) {
            return true;
        }
        $coursecontext = $context->get_course_context();
        $modinfo = get_fast_modinfo($coursecontext->instanceid);
        $cm = $modinfo->get_cms()[$context->instanceid] ?? null;
        if (!$cm || $cm->modname !== 'assign') {
            return false;
        }
        if (
            groups_get_activity_groupmode($cm) != SEPARATEGROUPS ||
            has_capability('moodle/site:accessallgroups', $context)
        ) {
            return true;
        }
        $submission = $DB->get_record('assign_submission', ['id' => $file->itemid, 'assignment' => $cm->instance]);
        if (!$submission) {
            return false;
        }
        if ((int) $submission->userid === (int) $USER->id) {
            return true;
        }
        $allowedgroups = groups_get_activity_allowed_groups($cm);
        if ($submission->groupid) {
            return isset($allowedgroups[$submission->groupid]);
        }
        if (!$submission->userid) {
            return false;
        }
        $usergroups = groups_get_all_groups($cm->course, $submission->userid, $cm->groupingid, 'g.*', false, true);
        return (bool) array_intersect_key($allowedgroups, $usergroups);
    }
}
