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
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_imageoptimizer_report');

$download = optional_param('download', '', PARAM_ALPHA);
if ($download === 'csv') {
    $records = \tool_imageoptimizer\report::get_optimized_recordset();
    try {
        \core\dataformat::download_data(
            'image-optimizations',
            'csv',
            \tool_imageoptimizer\report::get_export_columns(),
            $records,
            [\tool_imageoptimizer\report::class, 'format_export_row']
        );
    } finally {
        $records->close();
    }
    exit;
} else if ($download !== '') {
    throw new invalid_parameter_exception('Unsupported download format');
}

$PAGE->set_url(new moodle_url('/admin/tool/imageoptimizer/report.php'));
$PAGE->set_title(get_string('report:title', 'tool_imageoptimizer'));
$PAGE->set_heading(get_string('pluginname', 'tool_imageoptimizer'));

$summary = \tool_imageoptimizer\report::get_summary();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report:title', 'tool_imageoptimizer'));
$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'tool_imageoptimizer_settings']);
echo html_writer::tag('p', html_writer::link($settingsurl, get_string('report:settings', 'tool_imageoptimizer')));
$downloadurl = new moodle_url('/admin/tool/imageoptimizer/report.php', ['download' => 'csv']);
echo html_writer::tag('p', html_writer::link($downloadurl, get_string('report:downloadcsv', 'tool_imageoptimizer')));
$imagickstatus = class_exists('Imagick') ? 'report:imagickavailable' : 'report:imagickmissing';
$imagickmessage = get_string($imagickstatus, 'tool_imageoptimizer') . ' ' .
    get_string('report:imagicktaskphp', 'tool_imageoptimizer');
echo $OUTPUT->notification($imagickmessage, \core\output\notification::NOTIFY_INFO);
echo $OUTPUT->notification(get_string('report:retention', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);

echo \tool_imageoptimizer\output\report_table::summary($summary);

echo $OUTPUT->heading(get_string('report:task', 'tool_imageoptimizer'), 3, 'mt-3');
echo \tool_imageoptimizer\output\report_table::scheduled_task();

$sections = [
    [get_string('report:topsavings', 'tool_imageoptimizer'), \tool_imageoptimizer\report::get_top_savings()],
    [get_string('report:recent', 'tool_imageoptimizer'), \tool_imageoptimizer\report::get_recent_optimizations()],
];
foreach ($sections as [$heading, $files]) {
    echo $OUTPUT->heading($heading, 3, 'mt-3');
    echo \tool_imageoptimizer\output\report_table::files($files);
}

echo $OUTPUT->footer();
