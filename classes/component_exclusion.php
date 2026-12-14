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

namespace tool_imageoptimizer;

/**
 * Site-wide exclusion of components: the administrator can keep the files of whole
 * components (for example drag-and-drop questions or certificate templates) out
 * of optimization, also where there is no course to opt out.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 jsAce7
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class component_exclusion {
    /** @var string Name of the setting holding the excluded components. */
    const SETTING = 'excludedcomponents';

    /**
     * File components of core that are not named after a subsystem, keyed by the
     * choice that covers them: grade feedback and history files are stored as
     * "grade" (subsystem "grades"), category descriptions as "coursecat".
     */
    const CORE_ALIASES = [
        'core_grades' => ['grade'],
        'core_coursecat' => ['coursecat'],
    ];

    /**
     * Split the stored setting value into component names.
     *
     * The setting stores the chosen components separated by commas; surrounding
     * spaces, empty entries and duplicates are dropped.
     *
     * @param string $value
     * @return string[]
     */
    public static function parse(string $value): array {
        $entries = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique($entries));
    }

    /**
     * The components of this site, for the setting: plugins with their name, and
     * core subsystems, keyed by component and sorted by label. The labels are
     * escaped, since the setting prints them as HTML.
     *
     * @return array<string, string>
     */
    public static function get_component_choices(): array {
        $strings = get_string_manager();
        $choices = [];
        foreach (array_keys(\core_component::get_plugin_types()) as $type) {
            foreach (array_keys(\core_component::get_plugin_list($type)) as $name) {
                $component = $type . '_' . $name;
                $label = $strings->string_exists('pluginname', $component) ? get_string('pluginname', $component) : $component;
                $choices[$component] = s("{$label} ({$component})");
            }
        }
        $subsystems = array_keys(\core_component::get_core_subsystems());
        $subsystems[] = 'coursecat';
        foreach ($subsystems as $subsystem) {
            $label = get_string('settings:excludedcomponents_subsystem', 'tool_imageoptimizer', $subsystem);
            $choices['core_' . $subsystem] = s("{$label} (core_{$subsystem})");
        }
        \core_collator::asort($choices);
        return $choices;
    }

    /**
     * The component values to exclude, as they can appear in the files table.
     *
     * A core subsystem is matched both with and without the "core_" prefix, so
     * "user" and "core_user" exclude the same files, and with the names in
     * CORE_ALIASES.
     *
     * @return string[]
     */
    public static function get_excluded_components(): array {
        $value = (string) get_config('tool_imageoptimizer', self::SETTING);
        $components = [];
        foreach (self::parse($value) as $name) {
            $components[] = $name;
            $normalised = \core_component::normalize_componentname($name);
            $components[] = $normalised;
            if (str_starts_with($normalised, 'core_')) {
                $components[] = substr($normalised, strlen('core_'));
            }
            array_push($components, ...(self::CORE_ALIASES[$normalised] ?? []));
        }
        return array_values(array_unique($components));
    }

    /**
     * SQL condition excluding the files of the excluded components. The query
     * must select the file as "f".
     *
     * @return array [string $sql, array $params]; the SQL is empty when nothing is excluded
     */
    public static function get_exclusion_sql(): array {
        global $DB;
        $components = self::get_excluded_components();
        if (!$components) {
            return ['', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($components, SQL_PARAMS_NAMED, 'excomp', false);
        return ["AND f.component {$insql}", $params];
    }
}
