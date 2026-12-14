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
 * Provides aggregate data for the administrator report.
 */
class report {
    /**
     * Get totals from the currently tracked files.
     *
     * @return \stdClass containing filestracked, filesoptimized and savedbytes.
     */
    public static function get_summary(): \stdClass {
        global $DB;

        return $DB->get_record_sql(
            "SELECT COUNT(*) AS filestracked,
                    COALESCE(SUM(CASE WHEN originalsize > optimizedsize THEN 1 ELSE 0 END), 0) AS filesoptimized,
                    COALESCE(SUM(CASE WHEN originalsize > optimizedsize
                                      THEN originalsize - optimizedsize ELSE 0 END), 0) AS savedbytes
               FROM {tool_imageoptimizer_files}"
        );
    }

    /**
     * SQL for tracked files that were reduced in size.
     *
     * @return string
     */
    private static function optimized_files_sql(): string {
        return "SELECT o.id, o.filename, o.contextid, f.id AS fileid, o.originalsize, o.optimizedsize,
                       o.originalsize - o.optimizedsize AS savedbytes, o.timeprocessed
                  FROM {tool_imageoptimizer_files} o
             LEFT JOIN {files} f ON f.pathnamehash = o.pathnamehash
                 WHERE o.originalsize > o.optimizedsize";
    }

    /**
     * Get the five tracked files with the largest savings.
     *
     * @return \stdClass[] Files ordered by savings, then tracking ID.
     */
    public static function get_top_savings(): array {
        global $DB;

        return $DB->get_records_sql(self::optimized_files_sql() . " ORDER BY savedbytes DESC, o.id ASC", [], 0, 5);
    }

    /**
     * Get the five most recently optimized files.
     *
     * @return \stdClass[] Files ordered by processing time, then tracking ID.
     */
    public static function get_recent_optimizations(): array {
        global $DB;

        return $DB->get_records_sql(self::optimized_files_sql() . " ORDER BY o.timeprocessed DESC, o.id DESC", [], 0, 5);
    }

    /**
     * Get all optimized files for export, most recent first.
     *
     * The caller must close the returned recordset.
     *
     * @return \moodle_recordset
     */
    public static function get_optimized_recordset(): \moodle_recordset {
        global $DB;

        return $DB->get_recordset_sql(self::optimized_files_sql() . " ORDER BY o.timeprocessed DESC, o.id DESC");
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
     * @param \stdClass $file A tracked file record.
     * @return array
     */
    public static function format_export_row(\stdClass $file): array {
        $contexturl = self::get_context_url($file);
        $filename = $file->filename;
        // Moodle 5.0's original CSV writer does not escape spreadsheet formulas.
        if (preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/', $filename)) {
            $filename = "'" . $filename;
        }
        return [
            $filename,
            $contexturl ? $contexturl->out(false) : '',
            (int) $file->originalsize,
            (int) $file->optimizedsize,
            (int) $file->savedbytes,
            gmdate('Y-m-d H:i:s', (int) $file->timeprocessed),
        ];
    }

    /**
     * Get the Moodle context URL for a tracked file that still exists.
     *
     * @param \stdClass $file A tracked file record.
     * @return \moodle_url|null The context URL, or null if the file or context no longer exists.
     */
    public static function get_context_url(\stdClass $file): ?\moodle_url {
        if (empty($file->fileid)) {
            return null;
        }

        $context = \context::instance_by_id((int) $file->contextid, IGNORE_MISSING);
        if (!$context) {
            return null;
        }
        return $context->get_url();
    }
}
