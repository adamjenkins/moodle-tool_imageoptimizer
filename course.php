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
 * Course page where teachers opt their course out of image optimization.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_imageoptimizer\course_optout;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('tool/imageoptimizer:manageoptout', $context);

$url = new moodle_url('/admin/tool/imageoptimizer/course.php', ['id' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('nav:course', 'tool_imageoptimizer'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if (!course_optout::is_allowed()) {
    // Opt-outs are switched off: show why, and never process the form.
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('nav:course', 'tool_imageoptimizer'));
    echo $OUTPUT->notification(get_string('course:notallowed', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$form = new \tool_imageoptimizer\form\course_optout($url);
if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/view.php', ['id' => $courseid]));
} else if ($data = $form->get_data()) {
    course_optout::set_opted_out($courseid, !empty($data->optout));
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('nav:course', 'tool_imageoptimizer'));
if (!get_config('tool_imageoptimizer', 'enabled')) {
    // The choice is kept and applies once the administrator switches optimization on.
    echo $OUTPUT->notification(get_string('course:disabled', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);
}
echo html_writer::tag('p', get_string('course:intro', 'tool_imageoptimizer'));
$form->set_data(['optout' => (int) course_optout::is_opted_out($courseid)]);
$form->display();
echo $OUTPUT->footer();
