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
 * Library functions for tool_imageoptimizer.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the image optimization page to the course navigation.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context_course $context
 */
function tool_imageoptimizer_extend_navigation_course($navigation, $course, $context) {
    // Shown while optimization is still switched off too, so a teacher can opt
    // out before the first run after the administrator switches it on.
    $canoptout = \tool_imageoptimizer\course_optout::is_allowed() &&
        has_capability('tool/imageoptimizer:manageoptout', $context);
    $canviewreport = \tool_imageoptimizer\course_report::is_allowed() &&
        has_capability('tool/imageoptimizer:viewcoursereport', $context);
    if (!$canoptout && !$canviewreport) {
        return;
    }
    $navigation->add(
        get_string('nav:course', 'tool_imageoptimizer'),
        new moodle_url('/admin/tool/imageoptimizer/course.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'tool_imageoptimizer',
        new pix_icon('i/settings', '')
    );
}
