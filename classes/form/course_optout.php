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

namespace tool_imageoptimizer\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Course opt-out form.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_optout extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $sitedefault = get_config('tool_imageoptimizer', 'enabled') ? get_string('yes') : get_string('no');
        $mform->addElement('select', 'enabled', get_string('course:enabled', 'tool_imageoptimizer'), [
            -1 => get_string('course:inherit', 'tool_imageoptimizer', $sitedefault),
            1 => get_string('yes'),
            0 => get_string('no'),
        ]);
        $mform->setType('enabled', PARAM_INT);
        $mform->addElement('advcheckbox', 'customformats', get_string('course:customformats', 'tool_imageoptimizer'));
        $sitetiff = isset(\tool_imageoptimizer\task\process_images::enabled_source_formats()['tiff']);
        foreach (array_keys(\tool_imageoptimizer\task\process_images::SOURCE_FORMATS) as $format) {
            if ($format === 'tiff' && !$sitetiff) {
                // TIFF widens what ImageMagick parses on the server: only the administrator turns it on.
                continue;
            }
            $name = 'format_' . $format;
            $mform->addElement('advcheckbox', $name, get_string('format:' . $format, 'tool_imageoptimizer'));
            $mform->disabledIf($name, 'customformats', 'notchecked');
        }
        $this->add_action_buttons();
    }
}
