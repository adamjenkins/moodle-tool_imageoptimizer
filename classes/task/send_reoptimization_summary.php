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
 * Send a completed reoptimization's results.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer\task;

/**
 * Email the primary administrator; Moodle retries the task if sending fails,
 * but not when email is switched off or the administrator cannot receive it.
 */
class send_reoptimization_summary extends \core\task\adhoc_task {
    /**
     * Name shown in Moodle's task administration.
     *
     * @return string task name
     */
    public function get_name() {
        return get_string('task:reoptimizationsubject', 'tool_imageoptimizer');
    }

    /**
     * Send the additional savings from one reoptimization pass.
     */
    public function execute() {
        $data = $this->get_custom_data();
        if (
            !is_object($data) || !isset($data->files, $data->savedbytes) ||
            !is_int($data->files) || !is_int($data->savedbytes) ||
            $data->files < 0 || $data->savedbytes < 0
        ) {
            throw new \coding_exception('Invalid image optimizer reoptimization summary');
        }

        $details = (object) [
            'files' => $data->files,
            'bytes' => $data->savedbytes,
            'size' => display_size($data->savedbytes),
            'url' => (new \moodle_url('/admin/tool/imageoptimizer/report.php'))->out(false),
        ];
        $body = get_string('task:reoptimizationbody', 'tool_imageoptimizer', $details);
        if (!\tool_imageoptimizer\admin_notification::can_receive()) {
            // Switched off on purpose: retrying cannot deliver it.
            mtrace('tool_imageoptimizer: reoptimization summary not emailed: email is disabled ' .
                'or the primary administrator cannot receive email.');
            return;
        }
        if (!\tool_imageoptimizer\admin_notification::send($this->get_name(), $body)) {
            throw new \moodle_exception('task:reoptimizationemailfailed', 'tool_imageoptimizer');
        }
        mtrace('tool_imageoptimizer: reoptimization summary emailed to the primary administrator.');
    }
}
