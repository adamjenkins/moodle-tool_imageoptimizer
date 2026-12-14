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
 * Course page for image optimization settings and report.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_imageoptimizer\course_optout;
use tool_imageoptimizer\course_report;
use tool_imageoptimizer\output\files_table;
use tool_imageoptimizer\output\report_table;
use tool_imageoptimizer\report;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);

// Two separate rights: changing the opt-out (write) and reading the report (read).
$canmanage = has_capability('tool/imageoptimizer:manageoptout', $context);
$canview = has_capability('tool/imageoptimizer:viewcoursereport', $context);
if (!$canmanage && !$canview) {
    require_capability('tool/imageoptimizer:viewcoursereport', $context);
}

$url = new moodle_url('/admin/tool/imageoptimizer/course.php', ['id' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('nav:course', 'tool_imageoptimizer'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$download = optional_param('download', '', PARAM_ALPHA);
if ($download === 'csv') {
    require_capability('tool/imageoptimizer:viewcoursereport', $context);
    if (!course_report::is_allowed()) {
        redirect($url, get_string('course:reportdisabled', 'tool_imageoptimizer'), null, \core\output\notification::NOTIFY_ERROR);
    }
    \core\dataformat::download_data(
        'course-image-optimizations',
        'csv',
        report::get_export_columns(),
        course_report::get_optimized_files($context),
        [report::class, 'format_export_row']
    );
    exit;
} else if ($download !== '') {
    throw new invalid_parameter_exception('Unsupported download format');
}

$form = null;
if ($canmanage && course_optout::is_allowed()) {
    $form = new \tool_imageoptimizer\form\course_optout($url);
    if ($form->is_cancelled()) {
        redirect(new moodle_url('/course/view.php', ['id' => $courseid]));
    } else if ($data = $form->get_data()) {
        course_optout::set_opted_out($courseid, !empty($data->optout));
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('nav:course', 'tool_imageoptimizer'));
if ($canmanage) {
    if (!get_config('tool_imageoptimizer', 'enabled')) {
        // The choice is kept and applies once the administrator switches optimization on.
        echo $OUTPUT->notification(get_string('course:disabled', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);
    }
    if ($form) {
        echo html_writer::tag('p', get_string('course:intro', 'tool_imageoptimizer'));
        $form->set_data(['optout' => (int) course_optout::is_opted_out($courseid)]);
        $form->display();
    } else {
        echo $OUTPUT->notification(get_string('course:notallowed', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);
    }
}

if ($canview && course_report::is_allowed()) {
    $summary = course_report::get_summary($context);
    echo $OUTPUT->heading(get_string('course:report', 'tool_imageoptimizer'), 3, 'mt-3');
    echo html_writer::tag('p', get_string('course:reportvisibility', 'tool_imageoptimizer'));
    echo report_table::summary($summary);
    echo $OUTPUT->heading(get_string('report:topsavings', 'tool_imageoptimizer'), 3, 'mt-3');
    echo report_table::files(course_report::get_top_savings($context));
    echo $OUTPUT->heading(get_string('report:recent', 'tool_imageoptimizer'), 3, 'mt-3');
    echo report_table::files(course_report::get_recent_optimizations($context));

    echo $OUTPUT->heading(get_string('report:allfiles', 'tool_imageoptimizer'), 3, 'mt-3');
    $downloadurl = new moodle_url($url, ['download' => 'csv']);
    echo html_writer::tag('p', html_writer::link($downloadurl, get_string('report:downloadcsv', 'tool_imageoptimizer')));
    if ($summary->filesoptimized) {
        $table = new files_table($url, $summary->filesoptimized, $context);
        $table->out(files_table::PAGE_SIZE, false);
    } else {
        echo html_writer::tag('p', get_string('report:nooptimizations', 'tool_imageoptimizer'));
    }
}
echo $OUTPUT->footer();
