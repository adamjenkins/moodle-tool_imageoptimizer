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

    /**
     * Plugin names are text, and the autocomplete prints option labels as HTML.
     */
    public function test_component_choice_labels_are_escaped(): void {
        global $CFG;
        $this->resetAfterTest();

        $root = make_request_directory();
        make_writable_directory("{$root}/en_local");
        file_put_contents(
            "{$root}/en_local/tool_imageoptimizer.php",
            "<?php\n\$string['pluginname'] = 'Images & <b>more</b>';\n"
        );
        $oldroot = $CFG->langlocalroot;
        $CFG->langlocalroot = $root;
        get_string_manager(true)->reset_caches();
        try {
            $choices = component_exclusion::get_component_choices();
        } finally {
            $CFG->langlocalroot = $oldroot;
            get_string_manager(true)->reset_caches();
        }
        $this->assertSame('Images &amp; &lt;b&gt;more&lt;/b&gt; (tool_imageoptimizer)', $choices['tool_imageoptimizer']);
    }

    /**
     * Grade files are stored as "grade" and category descriptions as "coursecat",
     * names that differ from their subsystems, and both can be excluded.
     */
    public function test_grade_and_category_files_can_be_excluded(): void {
        $this->resetAfterTest();

        $choices = component_exclusion::get_component_choices();
        $this->assertArrayHasKey('core_grades', $choices);
        $this->assertArrayHasKey('core_coursecat', $choices);

        set_config(component_exclusion::SETTING, 'core_grades,core_coursecat', 'tool_imageoptimizer');
        $components = component_exclusion::get_excluded_components();
        $this->assertContains('grade', $components);
        $this->assertContains('coursecat', $components);
    }

    /**
     * A chosen component whose code is missing stays chosen when the settings page is
     * saved, so its images are not optimized behind the administrator's back.
     */
    public function test_setting_keeps_saved_components_that_are_not_installed(): void {
        $this->resetAfterTest();

        set_config(component_exclusion::SETTING, 'local_gone,mod_assign', 'tool_imageoptimizer');
        $setting = new admin\setting_excludedcomponents('tool_imageoptimizer/excludedcomponents', 'Excluded components', '');
        $setting->load_choices();
        $this->assertArrayHasKey('local_gone', $setting->choices);
        $this->assertStringContainsString(
            get_string('settings:excludedcomponents_notinstalled', 'tool_imageoptimizer', 'local_gone'),
            $setting->choices['local_gone']
        );

        $this->assertSame('', $setting->write_setting(['xxxxx', 'local_gone', 'mod_assign']));
        $this->assertSame('local_gone,mod_assign', get_config('tool_imageoptimizer', 'excludedcomponents'));

        // Deselecting it removes it.
        $setting = new admin\setting_excludedcomponents('tool_imageoptimizer/excludedcomponents', 'Excluded components', '');
        $this->assertSame('', $setting->write_setting(['xxxxx', 'mod_assign']));
        $this->assertSame('mod_assign', get_config('tool_imageoptimizer', 'excludedcomponents'));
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
