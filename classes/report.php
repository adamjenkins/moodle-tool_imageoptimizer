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
     * Get the ten tracked files with the largest savings.
     *
     * @return \stdClass[] Files ordered by savings, then tracking ID.
     */
    public static function get_top_savings(): array {
        global $DB;

        return $DB->get_records_sql(
            "SELECT o.id, o.filename, o.contextid, f.id AS fileid, o.originalsize, o.optimizedsize,
                    o.originalsize - o.optimizedsize AS savedbytes
               FROM {tool_imageoptimizer_files} o
          LEFT JOIN {files} f ON f.pathnamehash = o.pathnamehash
              WHERE o.originalsize > o.optimizedsize
           ORDER BY savedbytes DESC, o.id ASC",
            [],
            0,
            10
        );
    }

    /**
     * Get the Moodle context URL for a tracked file that still exists.
     *
     * @param \stdClass $file A record returned by get_top_savings().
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
