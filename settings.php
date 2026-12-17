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
 * Admin settings for tool_imageoptimizer.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_imageoptimizer_settings', get_string('pluginname', 'tool_imageoptimizer'));
    $ADMIN->add('tools', $settings);

    $reporturl = new moodle_url('/admin/tool/imageoptimizer/report.php');
    $ADMIN->add('reports', new admin_externalpage(
        'tool_imageoptimizer_report',
        get_string('report:title', 'tool_imageoptimizer'),
        $reporturl,
        'moodle/site:config'
    ));

    $settings->add(new admin_setting_heading(
        'tool_imageoptimizer/reportlink',
        '',
        html_writer::link($reporturl, get_string('report:title', 'tool_imageoptimizer'))
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_imageoptimizer/enabled',
        get_string('settings:enabled', 'tool_imageoptimizer'),
        get_string('settings:enabled_desc', 'tool_imageoptimizer'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_imageoptimizer/allowcoursereport',
        get_string('settings:allowcoursereport', 'tool_imageoptimizer'),
        get_string('settings:allowcoursereport_desc', 'tool_imageoptimizer'),
        1
    ));

    $settings->add(new admin_setting_heading(
        'tool_imageoptimizer/selectionheading',
        get_string('settings:selectionheading', 'tool_imageoptimizer'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_imageoptimizer/allowcourseoptout',
        get_string('settings:allowcourseoptout', 'tool_imageoptimizer'),
        get_string('settings:allowcourseoptout_desc', 'tool_imageoptimizer'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'tool_imageoptimizer/minsizekb',
        get_string('settings:minsizekb', 'tool_imageoptimizer'),
        get_string('settings:minsizekb_desc', 'tool_imageoptimizer'),
        500,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configmulticheckbox(
        'tool_imageoptimizer/sourceformats',
        get_string('settings:sourceformats', 'tool_imageoptimizer'),
        get_string('settings:sourceformats_desc', 'tool_imageoptimizer'),
        array_fill_keys(\tool_imageoptimizer\task\process_images::DEFAULT_SOURCE_FORMATS, 1),
        [
            'jpeg' => get_string('format:jpeg', 'tool_imageoptimizer'),
            'png' => get_string('format:png', 'tool_imageoptimizer'),
            'gif' => get_string('format:gif', 'tool_imageoptimizer'),
            'webp' => get_string('format:webp', 'tool_imageoptimizer'),
            'avif' => get_string('format:avif', 'tool_imageoptimizer'),
            'tiff' => get_string('format:tiff', 'tool_imageoptimizer'),
        ]
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_imageoptimizer/allowtiffmetadataloss',
        get_string('settings:allowtiffmetadataloss', 'tool_imageoptimizer'),
        get_string('settings:allowtiffmetadataloss_desc', 'tool_imageoptimizer'),
        0
    ));

    $settings->add(new \tool_imageoptimizer\admin\setting_excludedcomponents(
        'tool_imageoptimizer/excludedcomponents',
        get_string('settings:excludedcomponents', 'tool_imageoptimizer'),
        get_string('settings:excludedcomponents_desc', 'tool_imageoptimizer')
    ));

    $settings->add(new admin_setting_heading(
        'tool_imageoptimizer/optimizationheading',
        get_string('settings:optimizationheading', 'tool_imageoptimizer'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_imageoptimizer/allowmetadataloss',
        get_string('settings:allowmetadataloss', 'tool_imageoptimizer'),
        get_string('settings:allowmetadataloss_desc', 'tool_imageoptimizer'),
        0
    ));

    $dimensionsselection = get_string('settings:dimensionsselection', 'tool_imageoptimizer');

    $settings->add(new admin_setting_configtext(
        'tool_imageoptimizer/maxwidth',
        get_string('settings:maxwidth', 'tool_imageoptimizer'),
        get_string('settings:maxwidth_desc', 'tool_imageoptimizer', $dimensionsselection),
        1920,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'tool_imageoptimizer/maxheight',
        get_string('settings:maxheight', 'tool_imageoptimizer'),
        get_string('settings:maxheight_desc', 'tool_imageoptimizer', $dimensionsselection),
        1080,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'tool_imageoptimizer/quality',
        get_string('settings:quality', 'tool_imageoptimizer'),
        get_string('settings:quality_desc', 'tool_imageoptimizer'),
        80,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configselect(
        'tool_imageoptimizer/targetformat',
        get_string('settings:targetformat', 'tool_imageoptimizer'),
        get_string('settings:targetformat_desc', 'tool_imageoptimizer'),
        'keep',
        [
            'keep' => get_string('format:keep', 'tool_imageoptimizer'),
            'jpeg' => get_string('format:jpeg', 'tool_imageoptimizer'),
            'webp' => get_string('format:webp', 'tool_imageoptimizer'),
            'avif' => get_string('format:avif', 'tool_imageoptimizer'),
        ]
    ));

    $reoptimizationurl = new moodle_url('/admin/tool/imageoptimizer/report.php', ['reoptimize' => 1]);
    // This file runs whenever the admin tree is built: read only the config here,
    // and leave the progress figures (a count over the tracking table) to the report.
    $reoptimizationactive = \tool_imageoptimizer\task\process_images::reoptimization_active();
    $reoptimizationdescription = html_writer::tag('p', get_string('settings:reoptimizationdesc', 'tool_imageoptimizer'));
    if ($reoptimizationactive) {
        $reoptimizationdescription .= html_writer::tag(
            'p',
            get_string('report:reoptimizationactive', 'tool_imageoptimizer'),
            ['class' => 'text-muted']
        );
    }
    $settings->add(new admin_setting_heading(
        'tool_imageoptimizer/reoptimization',
        '',
        $reoptimizationdescription .
        html_writer::tag('p', \tool_imageoptimizer\output\report_table::reoptimization_button(
            $reoptimizationurl,
            $reoptimizationactive
        ))
    ));
}
