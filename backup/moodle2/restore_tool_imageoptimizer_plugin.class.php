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
 * Restore of the course opt-out.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/backup/moodle2/restore_tool_plugin.class.php');

/**
 * Opts the restored-into course out when the backup's course was opted out.
 *
 * This only ever turns the opt-out on, never off: restoring or importing from an opted-out
 * course opts the target out too, and restoring a backup without the flag (an older backup, or
 * one from a site without this plugin) leaves the target's own setting as it is. Keeping
 * originals is the safe side: optimizing cannot be undone, skipping it can.
 *
 * The opt-out is applied only when the user running the restore holds
 * tool/imageoptimizer:manageoptout in the target course, the same capability course.php checks.
 */
class restore_tool_imageoptimizer_plugin extends restore_tool_plugin {
    /**
     * The flag in course.xml.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [new restore_path_element('tool_imageoptimizer_optout', $this->get_pathfor('/optout'))];
    }

    /**
     * The flag in each activity's module.xml.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('tool_imageoptimizer_optout', $this->get_pathfor('/optout'))];
    }

    /**
     * Opt the target course out.
     *
     * @param array|stdClass $data the flag
     */
    public function process_tool_imageoptimizer_optout($data) {
        $data = (object) $data;
        if (empty($data->optout)) {
            return;
        }
        // Only someone who may opt the target course out can bring an opt-out in
        // with a restore or an import: the capability decides, as on course.php.
        $courseid = (int) $this->task->get_courseid();
        $context = \context_course::instance($courseid);
        if (!has_capability('tool/imageoptimizer:manageoptout', $context, $this->task->get_userid())) {
            return;
        }
        \tool_imageoptimizer\course_optout::set_opted_out($courseid, true);
    }
}
