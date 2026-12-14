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
 * Course report data restricted to files visible to the current user.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

/**
 * Provides course report data.
 */
class course_report {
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
     * Iterate tracked files in the course that the current user can browse.
     *
     * @param \context_course $coursecontext Course context.
     * @return \Generator
     */
    public static function get_visible_files(\context_course $coursecontext): \Generator {
        global $DB;

        $like = $DB->sql_like('ctx.path', ':coursepath');
        $records = $DB->get_recordset_sql(
            "SELECT o.id, o.filename, o.contextid, o.originalsize, o.optimizedsize,
                    o.originalsize - o.optimizedsize AS savedbytes, o.timeprocessed,
                    f.id AS fileid, f.component, f.filearea, f.itemid, f.filepath
               FROM {tool_imageoptimizer_files} o
               JOIN {files} f ON f.pathnamehash = o.pathnamehash AND f.contextid = o.contextid
               JOIN {context} ctx ON ctx.id = o.contextid
              WHERE ctx.id = :coursecontext OR {$like}
           ORDER BY o.timeprocessed DESC, o.id DESC",
            [
                'coursecontext' => $coursecontext->id,
                'coursepath' => $DB->sql_like_escape($coursecontext->path) . '/%',
            ]
        );
        try {
            $browser = get_file_browser();
            foreach ($records as $file) {
                $context = \context::instance_by_id((int) $file->contextid, IGNORE_MISSING);
                if (!$context || !self::can_view_submission_group($file, $context)) {
                    continue;
                }
                $info = $browser->get_file_info(
                    $context,
                    $file->component,
                    $file->filearea,
                    $file->itemid,
                    $file->filepath,
                    $file->filename
                );
                if (!$info || !$info->is_readable()) {
                    continue;
                }
                $params = $info->get_params();
                if (
                    (string) $params['contextid'] !== (string) $file->contextid ||
                    $params['component'] !== $file->component ||
                    $params['filearea'] !== $file->filearea ||
                    (string) $params['itemid'] !== (string) $file->itemid ||
                    $params['filepath'] !== $file->filepath ||
                    $params['filename'] !== $file->filename
                ) {
                    continue;
                }
                yield $file;
            }
        } finally {
            $records->close();
        }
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
        $cm = $modinfo->get_cm($context->instanceid);
        if (
            $cm->modname !== 'assign' ||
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

    /**
     * Summarize visible files and select the best and most recent reductions.
     *
     * @param \context_course $context Course context.
     * @return \stdClass Summary and lists.
     */
    public static function get_report(\context_course $context): \stdClass {
        $result = (object) [
            'filestracked' => 0,
            'filesoptimized' => 0,
            'savedbytes' => 0,
            'topsavings' => [],
            'recent' => [],
        ];
        foreach (self::get_visible_files($context) as $file) {
            $result->filestracked++;
            if ($file->savedbytes <= 0) {
                continue;
            }
            $result->filesoptimized++;
            $result->savedbytes += (int) $file->savedbytes;
            if (count($result->recent) < 5) {
                $result->recent[] = $file;
            }
            $result->topsavings[] = $file;
            usort($result->topsavings, static function ($a, $b) {
                return ($b->savedbytes <=> $a->savedbytes) ?: ($a->id <=> $b->id);
            });
            if (count($result->topsavings) > 5) {
                array_pop($result->topsavings);
            }
        }
        return $result;
    }

    /**
     * Iterate visible optimized files for CSV export.
     *
     * @param \context_course $context Course context.
     * @return \Generator
     */
    public static function get_optimized_files(\context_course $context): \Generator {
        foreach (self::get_visible_files($context) as $file) {
            if ($file->savedbytes > 0) {
                yield $file;
            }
        }
    }
}
