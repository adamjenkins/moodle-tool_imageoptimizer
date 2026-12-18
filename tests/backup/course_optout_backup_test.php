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

namespace tool_imageoptimizer\backup;

use tool_imageoptimizer\course_optout;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * The course opt-out in backups, restores and imports.
 *
 * @package    tool_imageoptimizer
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_tool_imageoptimizer_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_tool_imageoptimizer_plugin::class)]
final class course_optout_backup_test extends \advanced_testcase {
    /**
     * A course with one activity.
     *
     * @return \stdClass
     */
    protected function make_course(): \stdClass {
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        return $course;
    }

    /**
     * Back a course up, as the admin, and return the backup's folder name in the temp area.
     *
     * @param int $courseid the course
     * @param int $mode backup::MODE_GENERAL or backup::MODE_IMPORT
     * @return string
     */
    protected function backup(int $courseid, int $mode = \backup::MODE_GENERAL): string {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        if ($mode === \backup::MODE_GENERAL) {
            // A general backup is packed into a .mbz file and its folder removed: unpack it,
            // as core's restore_test::backup_course() does.
            $packer = get_file_packer('application/vnd.moodle.backup');
            $bc->get_results()['backup_destination']->extract_to_pathname($packer, make_backup_temp_directory($backupid));
        }
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restore a backup folder into a course.
     *
     * @param string $backupid the folder
     * @param int $courseid the course to restore into
     * @param int $target backup::TARGET_NEW_COURSE or backup::TARGET_EXISTING_ADDING
     * @param int $mode backup::MODE_GENERAL or backup::MODE_IMPORT
     */
    protected function restore(string $backupid, int $courseid, int $target, int $mode = \backup::MODE_GENERAL): void {
        global $USER;
        $rc = new \restore_controller($backupid, $courseid, \backup::INTERACTIVE_NO, $mode, $USER->id, $target);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Restoring an opted-out course into a new course opts the new course out.
     */
    public function test_restore_to_new_course_keeps_optout(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        course_optout::set_opted_out((int) $source->id, true);

        $backupid = $this->backup((int) $source->id);
        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);

        $this->assertTrue(course_optout::is_opted_out($newid));
    }

    public function test_restore_to_new_course_keeps_course_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        course_optout::save_settings((int) $source->id, 1, ['png']);
        $backupid = $this->backup((int) $source->id);
        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);
        $settings = course_optout::get_settings($newid);
        $this->assertSame(1, (int) $settings->enabled);
        $this->assertSame(',png,', $settings->sourceformats);
    }

    public function test_restore_keeps_empty_format_override_and_inherited_activation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        course_optout::save_settings((int) $source->id, null, []);
        $backupid = $this->backup((int) $source->id);
        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);
        $settings = course_optout::get_settings($newid);
        $this->assertNull($settings->enabled);
        $this->assertSame(',,', $settings->sourceformats);
    }

    public function test_restore_keeps_inherited_formats(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        course_optout::save_settings((int) $source->id, 1, null);
        $backupid = $this->backup((int) $source->id);
        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);
        $settings = course_optout::get_settings($newid);
        $this->assertSame(1, (int) $settings->enabled);
        $this->assertNull($settings->sourceformats);
    }

    /**
     * A backup with a format or activation this version does not know (a later version, or an
     * edited backup) restores the rest instead of failing the whole restore.
     */
    public function test_restore_ignores_unknown_settings_values(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        $DB->insert_record('tool_imageoptimizer_course', (object) [
            'courseid' => $source->id,
            'optout' => 0,
            'enabled' => 1,
            'sourceformats' => ',png,bmp,',
            'timemodified' => time(),
        ]);
        $backupid = $this->backup((int) $source->id);
        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);
        $settings = course_optout::get_settings($newid);
        $this->assertSame(1, (int) $settings->enabled);
        $this->assertSame(',png,', $settings->sourceformats);
    }

    /**
     * Importing activities from an opted-out course into an existing course opts it out too,
     * although an import does not restore the course's own settings.
     */
    public function test_import_into_existing_course_opts_it_out(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        $target = $this->make_course();
        course_optout::set_opted_out((int) $source->id, true);

        $backupid = $this->backup((int) $source->id, \backup::MODE_IMPORT);
        $this->restore($backupid, (int) $target->id, \backup::TARGET_EXISTING_ADDING, \backup::MODE_IMPORT);

        $this->assertTrue(course_optout::is_opted_out((int) $target->id));
    }

    /**
     * An import by a teacher who may not manage the opt-out leaves the target course opted in.
     */
    public function test_import_without_capability_does_not_opt_out(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        $target = $this->make_course();
        course_optout::set_opted_out((int) $source->id, true);
        $backupid = $this->backup((int) $source->id, \backup::MODE_IMPORT);

        $teacher = $this->getDataGenerator()->create_and_enrol($target, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $targetcontext = \context_course::instance($target->id);
        assign_capability('tool/imageoptimizer:manageoptout', CAP_PROHIBIT, $roleid, $targetcontext->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);

        $this->restore($backupid, (int) $target->id, \backup::TARGET_EXISTING_ADDING, \backup::MODE_IMPORT);

        $this->assertFalse(course_optout::is_opted_out((int) $target->id));
    }

    /**
     * A course that is not opted out restores and imports as before: nothing is written, and an
     * opted-out target stays opted out (a restore never turns the opt-out off).
     */
    public function test_course_not_opted_out_changes_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        $target = $this->make_course();
        course_optout::set_opted_out((int) $target->id, true);

        $backupid = $this->backup((int) $source->id);
        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_course', ['courseid' => $newid]));

        $backupid = $this->backup((int) $source->id, \backup::MODE_IMPORT);
        $this->restore($backupid, (int) $target->id, \backup::TARGET_EXISTING_ADDING, \backup::MODE_IMPORT);
        $this->assertTrue(course_optout::is_opted_out((int) $target->id));
    }

    /**
     * A backup without the flag (made before this release, or on a site without the plugin)
     * restores cleanly and leaves the new course opted in.
     */
    public function test_backup_without_flag_restores_cleanly(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->make_course();
        course_optout::set_opted_out((int) $source->id, true);
        $backupid = $this->backup((int) $source->id);

        // Take the plugin's data out of every file of the backup, as an older backup would be.
        $dir = $CFG->tempdir . '/backup/' . $backupid;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        $stripped = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'xml') {
                continue;
            }
            $xml = file_get_contents($file->getPathname());
            $clean = preg_replace('~<plugin_tool_imageoptimizer_[a-z]+>.*?</plugin_tool_imageoptimizer_[a-z]+>~s', '', $xml);
            if ($clean !== $xml) {
                file_put_contents($file->getPathname(), $clean);
                $stripped++;
            }
        }
        // The course and its one activity carried the flag.
        $this->assertSame(2, $stripped);

        $newid = \restore_dbops::create_new_course('Copy', 'copy', (int) $source->category);
        $this->restore($backupid, $newid, \backup::TARGET_NEW_COURSE);
        $this->assertFalse(course_optout::is_opted_out($newid));
    }
}
