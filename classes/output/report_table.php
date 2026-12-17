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
 * Shared rendering for optimization report tables.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer\output;

/**
 * Renders report summaries and file lists.
 */
class report_table {
    /**
     * Render the scheduled optimization task's status.
     *
     * @return string
     */
    public static function scheduled_task(): string {
        global $OUTPUT, $PAGE;

        $classname = \tool_imageoptimizer\task\process_images::class;
        $url = new \moodle_url('/admin/tool/task/scheduledtasks.php', ['lastchanged' => $classname]);
        $link = \html_writer::tag('p', \html_writer::link($url, get_string('report:viewtask', 'tool_imageoptimizer')));
        $task = \core\task\manager::get_scheduled_task($classname);
        if (!$task) {
            return $OUTPUT->notification(
                get_string('report:taskmissing', 'tool_imageoptimizer'),
                \core\output\notification::NOTIFY_WARNING
            ) . $link;
        }

        $renderer = $PAGE->get_renderer('tool_task');
        $table = new \html_table();
        $table->data = [
            [get_string('lastruntime', 'tool_task'), $renderer->last_run_time($task)],
            [get_string('nextruntime', 'tool_task'), $renderer->next_run_time($task)],
        ];
        return \html_writer::tag('p', get_string('report:tasknote', 'tool_imageoptimizer')) .
            \html_writer::tag('p', get_string(
                'report:batchlimit',
                'tool_imageoptimizer',
                \tool_imageoptimizer\task\process_images::BATCH_LIMIT
            )) .
            \html_writer::table($table) . $link;
    }

    /**
     * Render the reoptimization control, disabled while a pass is active.
     *
     * @param \moodle_url $url Reoptimization confirmation URL.
     * @param bool $active Whether a reoptimization is queued or running.
     * @return string
     */
    public static function reoptimization_button(\moodle_url $url, bool $active): string {
        $label = get_string('report:reoptimize', 'tool_imageoptimizer');
        if ($active) {
            return \html_writer::tag('button', $label, [
                'type' => 'button',
                'class' => 'btn btn-secondary',
                'disabled' => 'disabled',
                'title' => get_string('report:reoptimizationactive', 'tool_imageoptimizer'),
            ]);
        }
        return \html_writer::link($url, $label, ['class' => 'btn btn-secondary']);
    }

    /**
     * Render summary totals.
     *
     * @param \stdClass $summary Report totals.
     * @return string
     */
    public static function summary(\stdClass $summary): string {
        $table = new \html_table();
        $table->head = [
            get_string('report:metric', 'tool_imageoptimizer'),
            get_string('report:value', 'tool_imageoptimizer'),
        ];
        $table->data = [
            [get_string('report:filestracked', 'tool_imageoptimizer'), (int) $summary->filestracked],
            [get_string('report:filesoptimized', 'tool_imageoptimizer'), (int) $summary->filesoptimized],
            [get_string('report:savedspace', 'tool_imageoptimizer'), display_size((int) $summary->savedbytes)],
            [
                get_string('report:averagesaving', 'tool_imageoptimizer'),
                display_size((int) $summary->averagebytes),
            ],
            [
                get_string('report:averagepercent', 'tool_imageoptimizer'),
                format_float((float) $summary->averagepercent, 1) . ' %',
            ],
        ];
        return \html_writer::table($table);
    }

    /**
     * A file's name, escaped, or a notice when the viewer cannot open the file.
     *
     * @param \stdClass $file a row of the report, possibly marked visible = false
     * @return string HTML
     */
    public static function filename(\stdClass $file): string {
        if (isset($file->visible) && !$file->visible) {
            return \html_writer::span(get_string('report:hiddenfile', 'tool_imageoptimizer'), 'text-muted');
        }
        return s($file->filename);
    }

    /**
     * A link to the file's context, or a notice when there is none to give.
     *
     * @param \stdClass $file a row of the report
     * @return string HTML
     */
    public static function context_link(\stdClass $file): string {
        if (isset($file->visible) && !$file->visible) {
            return '';
        }
        if (property_exists($file, 'contexturl')) {
            $contexturl = $file->contexturl ? new \moodle_url($file->contexturl) : null;
        } else {
            $contexturl = \tool_imageoptimizer\report::get_context_url($file);
        }
        return $contexturl
            ? \html_writer::link($contexturl, get_string('report:viewcontext', 'tool_imageoptimizer'))
            : get_string('report:contextunavailable', 'tool_imageoptimizer');
    }
}
