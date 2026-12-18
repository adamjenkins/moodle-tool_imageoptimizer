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

namespace tool_imageoptimizer\event;

/**
 * A course was opted out of image optimization, or back into it.
 *
 * Logged because opting back in lets the next run recompress the course's
 * images for good: the course log records who allowed it.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @property-read array $other {
 *      - bool optout: whether the course is now opted out
 *      - int|null enabled: the course's activation, 1 or 0, null for the site default (since 1.8.0)
 *      - string|null sourceformats: the course's formats, comma-separated, null for the site default (since 1.8.0)
 * }
 */
class course_optout_updated extends \core\event\base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'tool_imageoptimizer_course';
    }

    /**
     * Create the event for a course.
     *
     * @param int $courseid
     * @param int $recordid the tool_imageoptimizer_course row
     * @param bool $optout whether the course is now opted out
     * @param int|null $enabled the course's activation, null for the site default
     * @param string|null $sourceformats the stored format list (",a,b,"), null for the site default
     * @return self
     */
    public static function create_for_course(
        int $courseid,
        int $recordid,
        bool $optout,
        ?int $enabled = null,
        ?string $sourceformats = null
    ): self {
        return self::create([
            'context' => \context_course::instance($courseid),
            'objectid' => $recordid,
            'other' => [
                'optout' => $optout,
                'enabled' => $enabled,
                'sourceformats' => $sourceformats === null ? null : trim($sourceformats, ','),
            ],
        ]);
    }

    /**
     * Return the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:courseoptoutupdated', 'tool_imageoptimizer');
    }

    /**
     * Return a description of what happened.
     *
     * @return string
     */
    public function get_description() {
        // Events logged before 1.8.0 carry only "optout".
        $enabled = $this->other['enabled'] ?? null;
        if (!empty($this->other['optout'])) {
            $what = "opted the course with id '$this->courseid' out of image optimization";
        } else if ($enabled === 1) {
            $what = "switched image optimization on for the course with id '$this->courseid'";
        } else if (array_key_exists('enabled', $this->other)) {
            $what = "set the course with id '$this->courseid' to the site default for image optimization";
        } else {
            $what = "opted the course with id '$this->courseid' back into image optimization";
        }
        $formats = $this->other['sourceformats'] ?? null;
        if ($formats !== null) {
            $what .= ', source formats: ' . ($formats === '' ? 'none' : $formats);
        }
        return "The user with id '$this->userid' $what.";
    }

    /**
     * Return the URL of the opt-out page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/imageoptimizer/course.php', ['id' => $this->courseid]);
    }

    /**
     * Validate the event data.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['optout'])) {
            throw new \coding_exception('The \'optout\' value must be set in other.');
        }
    }

    /**
     * Mapping of the object id for restore: the row is not restored by id.
     *
     * @return int base::NOT_MAPPED
     */
    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
    }

    /**
     * Mapping of the "other" values for restore: none are ids.
     *
     * @return bool false: nothing to map
     */
    public static function get_other_mapping() {
        return false;
    }
}
