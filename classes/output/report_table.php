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
            \html_writer::table($table) . $link;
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
        ];
        return \html_writer::table($table);
    }

    /**
     * Render tracked optimized files.
     *
     * @param array $files Optimized file records.
     * @return string
     */
    public static function files(array $files): string {
        if (!$files) {
            return \html_writer::tag('p', get_string('report:nooptimizations', 'tool_imageoptimizer'));
        }
        $table = new \html_table();
        $table->head = [
            get_string('report:filename', 'tool_imageoptimizer'),
            get_string('report:context', 'tool_imageoptimizer'),
            get_string('report:originalsize', 'tool_imageoptimizer'),
            get_string('report:optimizedsize', 'tool_imageoptimizer'),
            get_string('report:savedspace', 'tool_imageoptimizer'),
            get_string('report:processed', 'tool_imageoptimizer'),
        ];
        foreach ($files as $file) {
            $table->data[] = [
                self::filename($file),
                self::context_link($file),
                display_size((int) $file->originalsize),
                display_size((int) $file->optimizedsize),
                display_size((int) $file->savedbytes),
                userdate($file->timeprocessed),
            ];
        }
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
