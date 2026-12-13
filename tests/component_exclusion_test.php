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
 * Tests for the site-wide component exclusion.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 jsAce7
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for component_exclusion and its admin setting.
 */
#[CoversClass(component_exclusion::class)]
#[CoversClass(admin\setting_excludedcomponents::class)]
final class component_exclusion_test extends \advanced_testcase {
    public function test_parse_accepts_commas_line_breaks_and_spaces(): void {
        $this->assertSame(
            ['mod_assign', 'local_example', 'user'],
            component_exclusion::parse(" mod_assign,local_example\r\n\n user ,, mod_assign ")
        );
        $this->assertSame([], component_exclusion::parse(''));
        $this->assertSame([], component_exclusion::parse(" ,\n "));
    }

    public function test_component_choices_list_plugins_and_subsystems(): void {
        $choices = component_exclusion::get_component_choices();
        $this->assertArrayHasKey('mod_assign', $choices);
        $this->assertSame(get_string('pluginname', 'mod_assign') . ' (mod_assign)', $choices['mod_assign']);
        $this->assertArrayHasKey('tool_imageoptimizer', $choices);
        $this->assertArrayHasKey('core_user', $choices);
        $this->assertStringEndsWith('(core_user)', $choices['core_user']);
        $this->assertArrayNotHasKey('user', $choices);
    }

    public function test_excluded_components_match_subsystems_with_and_without_prefix(): void {
        $this->resetAfterTest();

        $this->assertSame([], component_exclusion::get_excluded_components());
        $this->assertSame(['', []], component_exclusion::get_exclusion_sql());

        set_config(component_exclusion::SETTING, "mod_assign\ncore_user", 'tool_imageoptimizer');
        $components = component_exclusion::get_excluded_components();
        sort($components);
        $this->assertSame(['core_user', 'mod_assign', 'user'], $components);

        set_config(component_exclusion::SETTING, 'user', 'tool_imageoptimizer');
        $components = component_exclusion::get_excluded_components();
        sort($components);
        $this->assertSame(['core_user', 'user'], $components);
    }

    public function test_setting_saves_only_offered_components(): void {
        $this->resetAfterTest();

        $setting = new admin\setting_excludedcomponents('tool_imageoptimizer/excludedcomponents', 'Excluded components', '');
        $this->assertSame([], $setting->get_defaultsetting());

        $this->assertSame('', $setting->write_setting(['xxxxx', 'mod_assign', 'core_user', 'local_doesnotexist']));
        $this->assertSame('mod_assign,core_user', get_config('tool_imageoptimizer', 'excludedcomponents'));
        $this->assertSame(['mod_assign', 'core_user'], $setting->get_setting());

        $components = component_exclusion::get_excluded_components();
        sort($components);
        $this->assertSame(['core_user', 'mod_assign', 'user'], $components);

        $html = $setting->output_html($setting->get_setting());
        $this->assertStringContainsString('value="mod_assign"', $html);
        $this->assertStringContainsString('value="core_user"', $html);
    }
}
