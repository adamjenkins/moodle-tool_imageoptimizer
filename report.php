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

use tool_imageoptimizer\output\files_table;
use tool_imageoptimizer\output\report_table;
use tool_imageoptimizer\report;
use tool_imageoptimizer\task\process_images;

admin_externalpage_setup('tool_imageoptimizer_report');

$url = new moodle_url('/admin/tool/imageoptimizer/report.php');
$reoptimize = optional_param('reoptimize', 0, PARAM_BOOL);
if ($reoptimize && data_submitted()) {
    require_sesskey();
    $result = process_images::start_reoptimization(optional_param('all', 0, PARAM_BOOL));
    redirect($url, get_string('report:reoptimization' . $result, 'tool_imageoptimizer'));
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('report:title', 'tool_imageoptimizer'));
$PAGE->set_heading(get_string('pluginname', 'tool_imageoptimizer'));

if ($reoptimize) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('report:reoptimize', 'tool_imageoptimizer'));
    // A confirmation with one choice: also re-encode images already reduced (off by default).
    $form = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'reoptimize', 'value' => 1]) .
        html_writer::div(
            html_writer::checkbox('all', 1, false, get_string('report:reoptimizeall', 'tool_imageoptimizer'), [
                'id' => 'tool_imageoptimizer_reoptimizeall',
                'class' => 'form-check-input',
            ], ['class' => 'form-check-label']) .
            html_writer::div(get_string('report:reoptimizeall_warning', 'tool_imageoptimizer'), 'form-text text-muted'),
            'form-check mb-3'
        ) .
        html_writer::tag('button', get_string('report:reoptimize', 'tool_imageoptimizer'), [
            'type' => 'submit',
            'class' => 'btn btn-primary me-2',
        ]) .
        html_writer::link($url, get_string('cancel'), ['class' => 'btn btn-secondary']);
    echo $OUTPUT->box(
        html_writer::tag('p', get_string('report:reoptimizationconfirm', 'tool_imageoptimizer')) .
        html_writer::tag('form', $form, ['method' => 'post', 'action' => $url->out(false)]),
        'generalbox'
    );
    echo $OUTPUT->footer();
    exit;
}

$download = optional_param('download', '', PARAM_ALPHA);
if ($download === 'csv') {
    \core\dataformat::download_data(
        'image-optimizations',
        'csv',
        report::get_export_columns(),
        report::get_optimized_files(),
        [report::class, 'format_export_row']
    );
    exit;
} else if ($download !== '') {
    throw new invalid_parameter_exception('Unsupported download format');
}

// Cached totals: viewing this page never aggregates the tracking table.
$stats = report::get_site_stats();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report:title', 'tool_imageoptimizer'));
$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'tool_imageoptimizer_settings']);
echo html_writer::tag('p', html_writer::link($settingsurl, get_string('report:settings', 'tool_imageoptimizer')));

if (class_exists('Imagick')) {
    $imagickmessage = get_string('report:imagickavailable', 'tool_imageoptimizer') . ' ' .
        get_string('report:imagicktaskphp', 'tool_imageoptimizer');
} else {
    $imagickmessage = get_string('report:imagickmissing', 'tool_imageoptimizer');
}
echo $OUTPUT->notification($imagickmessage, \core\output\notification::NOTIFY_INFO);
if (
    get_config('tool_imageoptimizer', 'targetformat') === 'webp' &&
    !class_exists('Imagick') && !function_exists('imagewebp')
) {
    echo $OUTPUT->notification(get_string('report:nowebp', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_WARNING);
}
if (
    get_config('tool_imageoptimizer', 'targetformat') === 'avif' &&
    !\tool_imageoptimizer\task\process_images::can_write_avif()
) {
    echo $OUTPUT->notification(get_string('report:noavif', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_WARNING);
}
if (
    get_config('tool_imageoptimizer', 'enabled') &&
    get_config('tool_imageoptimizer', 'suspended') &&
    !get_config('tool_imageoptimizer', 'allowmetadataloss')
) {
    echo $OUTPUT->notification(get_string('report:suspended', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_WARNING);
}
echo $OUTPUT->notification(get_string('report:retention', 'tool_imageoptimizer'), \core\output\notification::NOTIFY_INFO);

echo report_table::summary($stats->summary);
echo html_writer::tag('p', get_string('report:statsbuilt', 'tool_imageoptimizer', userdate($stats->timebuilt)), [
    'class' => 'text-muted small',
]);

echo $OUTPUT->heading(get_string('report:task', 'tool_imageoptimizer'), 3, 'mt-3');
echo report_table::scheduled_task();
$reoptimizationprogress = process_images::get_reoptimization_progress();
if ($reoptimizationprogress) {
    echo $OUTPUT->notification(
        get_string('report:reoptimizationactive', 'tool_imageoptimizer'),
        \core\output\notification::NOTIFY_INFO
    );
    echo $OUTPUT->notification(
        get_string('report:reoptimizationprogress', 'tool_imageoptimizer', $reoptimizationprogress),
        \core\output\notification::NOTIFY_INFO
    );
}
$reoptimizationurl = new moodle_url($url, ['reoptimize' => 1]);
echo html_writer::tag('p', report_table::reoptimization_button($reoptimizationurl, (bool) $reoptimizationprogress));

echo $OUTPUT->heading(get_string('report:allfiles', 'tool_imageoptimizer'), 3, 'mt-3');
$downloadurl = new moodle_url($url, ['download' => 'csv']);
echo html_writer::tag('p', html_writer::link($downloadurl, get_string('report:downloadcsv', 'tool_imageoptimizer')));
if ($stats->summary->filesoptimized) {
    $table = new files_table($url, (int) $stats->summary->filesoptimized);
    $table->out(files_table::PAGE_SIZE, false);
} else {
    echo html_writer::tag('p', get_string('report:nooptimizations', 'tool_imageoptimizer'));
}

echo $OUTPUT->footer();
