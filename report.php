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
 * Administrator report for tool_imageoptimizer.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_imageoptimizer_report');

$PAGE->set_url(new moodle_url('/admin/tool/imageoptimizer/report.php'));
$PAGE->set_title(get_string('report:title', 'tool_imageoptimizer'));
$PAGE->set_heading(get_string('pluginname', 'tool_imageoptimizer'));

$summary = \tool_imageoptimizer\report::get_summary();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report:title', 'tool_imageoptimizer'));
echo $OUTPUT->notification(get_string('report:retention', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);

$table = new html_table();
$table->head = [
    get_string('report:metric', 'tool_imageoptimizer'),
    get_string('report:value', 'tool_imageoptimizer'),
];
$table->data = [
    [
        get_string('report:filestracked', 'tool_imageoptimizer'),
        (int) $summary->filestracked,
    ],
    [
        get_string('report:filesoptimized', 'tool_imageoptimizer'),
        (int) $summary->filesoptimized,
    ],
    [
        get_string('report:savedspace', 'tool_imageoptimizer'),
        display_size((int) $summary->savedbytes),
    ],
];
echo html_writer::table($table);

echo $OUTPUT->footer();
