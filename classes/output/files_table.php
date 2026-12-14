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
 * Sortable list of optimized files.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer\output;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/tablelib.php');

use tool_imageoptimizer\course_report;
use tool_imageoptimizer\report;

/**
 * Sortable, paged list of every optimized file, for the site or for one course.
 *
 * The row count comes from the totals the page already has (cached for the site),
 * so no page view counts the tracking table. Each page is chosen on the tracking
 * table alone, ordered by one key, and only its rows are joined.
 */
class files_table extends \table_sql {
    /** Rows per page. */
    const PAGE_SIZE = 25;

    /** @var \context_course|null the course, or null for the whole site */
    protected $coursecontext;

    /** @var int number of optimized files, from the totals */
    protected $total;

    /**
     * Constructor.
     *
     * @param \moodle_url $baseurl the page the table is on
     * @param int $total number of optimized files, from the totals
     * @param \context_course|null $coursecontext the course, or null for the whole site
     */
    public function __construct(\moodle_url $baseurl, int $total, ?\context_course $coursecontext = null) {
        parent::__construct('tool_imageoptimizer_files' . ($coursecontext ? '_course' : '_site'));
        $this->coursecontext = $coursecontext;
        $this->total = $total;

        $this->define_columns(['filename', 'context', 'originalsize', 'optimizedsize', 'savedbytes', 'timeprocessed']);
        $this->define_headers([
            get_string('report:filename', 'tool_imageoptimizer'),
            get_string('report:context', 'tool_imageoptimizer'),
            get_string('report:originalsize', 'tool_imageoptimizer'),
            get_string('report:optimizedsize', 'tool_imageoptimizer'),
            get_string('report:savedspace', 'tool_imageoptimizer'),
            get_string('report:processed', 'tool_imageoptimizer'),
        ]);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'timeprocessed', SORT_DESC);
        $this->no_sorting('context');
        if (!$coursecontext) {
            // Site-wide, only indexed columns sort: any other would sort the whole
            // tracking table on every page view. A course's list is small enough.
            foreach (array_keys(report::SORT_COLUMNS) as $column) {
                if (!in_array($column, report::SITE_SORT_COLUMNS)) {
                    $this->no_sorting($column);
                }
            }
        }
        $this->collapsible(false);
        $this->set_attribute('class', 'generaltable');
        $this->pageable(true);
    }

    /**
     * Fetch one page of rows, sorted on the indexed or chosen column.
     *
     * @param int $pagesize rows per page
     * @param bool $useinitialsbar not used
     */
    public function query_db($pagesize, $useinitialsbar = true) {
        $this->pagesize($pagesize, $this->total);
        $sort = $this->get_sort_columns();
        if ($this->coursecontext) {
            $rows = course_report::get_files($this->coursecontext, $sort, $this->get_page_start(), $this->get_page_size());
        } else {
            $rows = report::get_files($sort, $this->get_page_start(), $this->get_page_size());
        }
        $this->rawdata = $rows;
    }

    /**
     * File name, withheld when the viewer cannot open the file.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_filename($row) {
        return report_table::filename($row);
    }

    /**
     * Link to the file's context.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_context($row) {
        return report_table::context_link($row);
    }

    /**
     * Size before optimization.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_originalsize($row) {
        return display_size((int) $row->originalsize);
    }

    /**
     * Size after optimization.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_optimizedsize($row) {
        return display_size((int) $row->optimizedsize);
    }

    /**
     * Space saved.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_savedbytes($row) {
        return display_size((int) $row->savedbytes);
    }

    /**
     * Date optimized.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timeprocessed($row) {
        return userdate((int) $row->timeprocessed);
    }
}
