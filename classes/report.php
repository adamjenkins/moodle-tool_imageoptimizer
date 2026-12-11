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
}
