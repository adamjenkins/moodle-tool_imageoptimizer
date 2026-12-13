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

namespace tool_imageoptimizer\admin;

use tool_imageoptimizer\component_exclusion;

/**
 * Searchable multi-select of the site's components for the excluded components.
 *
 * Choosing from the installed components rules out typos, which would otherwise
 * leave the files they were meant to protect to be optimized. The list is built
 * when the setting is shown, saved or searched, not whenever the admin tree loads.
 * A component already chosen whose code is missing stays on the list, so saving
 * the page does not silently make its images eligible again.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 jsAce7
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_excludedcomponents extends \core_admin\local\settings\autocomplete {
    /**
     * Create the setting with an empty default and the choices loaded on demand.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     */
    public function __construct(string $name, string $visiblename, string $description) {
        parent::__construct($name, $visiblename, $description, [], null, [
            'placeholder' => get_string('settings:excludedcomponents_placeholder', 'tool_imageoptimizer'),
            'noselectionstring' => get_string('none'),
            'manageurl' => false,
            'managetext' => false,
        ]);
    }

    /**
     * Load the installed components as choices, plus any component already
     * chosen that is not installed now.
     *
     * @return bool
     */
    public function load_choices() {
        if (!is_array($this->choices)) {
            $choices = component_exclusion::get_component_choices();
            $saved = component_exclusion::parse((string) $this->config_read($this->name));
            foreach ($saved as $component) {
                if (!array_key_exists($component, $choices)) {
                    $choices[$component] = s(get_string(
                        'settings:excludedcomponents_notinstalled',
                        'tool_imageoptimizer',
                        $component
                    ));
                }
            }
            $this->choices = $choices;
        }
        return true;
    }
}
