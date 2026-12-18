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
 * Backup of the course opt-out.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/backup/moodle2/backup_tool_plugin.class.php');

/**
 * Writes the course's opt-out into the backup, so restores, copies and imports keep it.
 *
 * The flag goes into course.xml and into each activity's module.xml. A restore into an existing
 * course (an import) reads course.xml only when the course configuration is overwritten, but it
 * always reads the activities, so the flag on each activity carries the opt-out across an import.
 * The course element also carries explicit course settings, without copying them on activity imports.
 *
 * A site without this plugin ignores the flag: a restore reads only the paths that installed
 * plugins ask for.
 */
class backup_tool_imageoptimizer_plugin extends backup_tool_plugin {
    /**
     * The flag in course.xml.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        return $this->define_optout(true);
    }

    /**
     * The flag in each activity's module.xml.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        return $this->define_optout();
    }

    /**
     * The opt-out element, filled only when the backed-up course is opted out.
     *
     * @param bool $includesettings include course-level settings
     * @return backup_plugin_element
     */
    protected function define_optout(bool $includesettings = false) {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $optout = new backup_nested_element('optout', null, ['optout']);
        $plugin->add_child($wrapper);
        $wrapper->add_child($optout);
        $optout->set_source_sql(
            'SELECT optout FROM {tool_imageoptimizer_course} WHERE courseid = ? AND optout = 1',
            [backup::VAR_COURSEID]
        );
        if ($includesettings) {
            // Element names must be unique in the whole course structure, other plugins included:
            // a bare "settings" clashes with local_gradeheatmap's and breaks every course backup.
            $settings = new backup_nested_element('imageoptimizer_settings', null, ['enabled', 'sourceformats']);
            $wrapper->add_child($settings);
            $settings->set_source_sql(
                "SELECT COALESCE(enabled, -1) AS enabled, COALESCE(sourceformats, '-') AS sourceformats
                   FROM {tool_imageoptimizer_course}
                  WHERE courseid = ? AND (enabled IS NOT NULL OR sourceformats IS NOT NULL)",
                [backup::VAR_COURSEID]
            );
        }
        return $plugin;
    }
}
