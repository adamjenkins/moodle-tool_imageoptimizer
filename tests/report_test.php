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
 * Tests for the tool_imageoptimizer administrator report.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

/**
 * Tests for report totals.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_imageoptimizer\report::class)]
final class report_test extends \advanced_testcase {
    /**
     * Insert a tracking record with the given size values.
     *
     * @param int $index Unique record index.
     * @param int $originalsize Original size in bytes.
     * @param int $optimizedsize Optimized size in bytes.
     * @param \stored_file|null $file An existing file to associate with the record.
     */
    private function create_tracking_record(
        int $index,
        int $originalsize,
        int $optimizedsize,
        ?\stored_file $file = null
    ): void {
        global $DB;

        $DB->insert_record('tool_imageoptimizer_files', (object) [
            'pathnamehash' => $file ? $file->get_pathnamehash() : str_pad((string) $index, 40, '0', STR_PAD_LEFT),
            'contextid' => $file ? $file->get_contextid() : \context_system::instance()->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'userid' => null,
            'filename' => $file ? $file->get_filename() : "image{$index}.jpg",
            'mimetype' => 'image/jpeg',
            'originalsize' => $originalsize,
            'optimizedsize' => $optimizedsize,
            'timeprocessed' => time(),
            'savedbytes' => max(0, $originalsize - $optimizedsize),
        ]);
    }

    public function test_course_report_setting_defaults_to_enabled(): void {
        $this->resetAfterTest();

        unset_config('allowcoursereport', 'tool_imageoptimizer');
        $this->assertTrue(course_report::is_allowed());
        set_config('allowcoursereport', 0, 'tool_imageoptimizer');
        $this->assertFalse(course_report::is_allowed());
        set_config('allowcoursereport', 1, 'tool_imageoptimizer');
        $this->assertTrue(course_report::is_allowed());
    }

    public function test_admin_backup_path_shows_original_hash_or_unknown(): void {
        $table = new \tool_imageoptimizer\output\files_table(new \moodle_url('/'), 1);
        $row = (object) [
            'fileid' => 1,
            'contextid' => 42,
            'component' => 'course',
            'filearea' => 'section',
            'itemid' => 7,
            'filepath' => '/images/',
            'filename' => '<photo>.png',
            'originalhash' => str_repeat('ab', 20),
        ];
        $path = $table->col_backuppath($row);
        $this->assertStringContainsString('/42/course/section/7/images/&lt;photo&gt;.png', $path);
        $this->assertStringContainsString('filedir/ab/ab/' . $row->originalhash, $path);

        $row->originalhash = null;
        $this->assertStringContainsString(
            get_string('report:originalpathunknown', 'tool_imageoptimizer'),
            $table->col_backuppath($row)
        );
    }

    public function test_get_summary_with_no_tracked_files(): void {
        $this->resetAfterTest();

        $summary = report::get_summary();

        $this->assertSame(0, (int) $summary->filestracked);
        $this->assertSame(0, (int) $summary->filesoptimized);
        $this->assertSame(0, (int) $summary->savedbytes);
    }

    public function test_reoptimization_button_is_disabled_while_a_pass_is_active(): void {
        $url = new \moodle_url('/admin/tool/imageoptimizer/report.php', ['reoptimize' => 1]);

        $button = \tool_imageoptimizer\output\report_table::reoptimization_button($url, true);
        $this->assertStringContainsString('<button', $button);
        $this->assertStringContainsString('disabled="disabled"', $button);
        $this->assertStringNotContainsString('href=', $button);

        $link = \tool_imageoptimizer\output\report_table::reoptimization_button($url, false);
        $this->assertStringContainsString('<a', $link);
        $this->assertStringContainsString('href=', $link);
        $this->assertStringNotContainsString('disabled=', $link);
    }

    public function test_scheduled_task_status_in_report(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(\context_system::instance());
        $classname = '\\' . \tool_imageoptimizer\task\process_images::class;
        $next = time() + HOURSECS;
        $DB->set_field('task_scheduled', 'lastruntime', 0, ['classname' => $classname]);
        $DB->set_field('task_scheduled', 'nextruntime', $next, ['classname' => $classname]);
        $DB->set_field('task_scheduled', 'disabled', 0, ['classname' => $classname]);

        $html = \tool_imageoptimizer\output\report_table::scheduled_task();
        $this->assertStringContainsString(get_string('never'), $html);
        $this->assertStringContainsString(
            get_string('report:batchlimit', 'tool_imageoptimizer', \tool_imageoptimizer\task\process_images::BATCH_LIMIT),
            $html
        );
        $this->assertStringContainsString(userdate($next), $html);
        $this->assertStringContainsString('scheduledtasks.php?lastchanged=', $html);
        $this->assertStringContainsString(rawurlencode(\tool_imageoptimizer\task\process_images::class), $html);

        $last = time() - HOURSECS;
        $DB->set_field('task_scheduled', 'lastruntime', $last, ['classname' => $classname]);
        $DB->set_field('task_scheduled', 'disabled', 1, ['classname' => $classname]);
        $html = \tool_imageoptimizer\output\report_table::scheduled_task();
        $this->assertStringContainsString(userdate($last), $html);
        $this->assertStringContainsString(get_string('taskdisabled', 'tool_task'), $html);

        $DB->set_field('task_scheduled', 'disabled', 0, ['classname' => $classname]);
        $DB->set_field('task_scheduled', 'nextruntime', time() - 1, ['classname' => $classname]);
        $this->assertStringContainsString(
            get_string('asap', 'tool_task'),
            \tool_imageoptimizer\output\report_table::scheduled_task()
        );

        $DB->delete_records('task_scheduled', ['classname' => $classname]);
        $html = \tool_imageoptimizer\output\report_table::scheduled_task();
        $this->assertStringContainsString(get_string('report:taskmissing', 'tool_imageoptimizer'), $html);
        $this->assertStringContainsString('scheduledtasks.php?lastchanged=', $html);
    }

    public function test_get_summary_only_counts_actual_size_reductions(): void {
        $this->resetAfterTest();
        $this->create_tracking_record(1, 1000, 700);
        $this->create_tracking_record(2, 500, 500);
        $this->create_tracking_record(3, 300, 400);

        $summary = report::get_summary();

        $this->assertSame(3, (int) $summary->filestracked);
        $this->assertSame(1, (int) $summary->filesoptimized);
        $this->assertSame(300, (int) $summary->savedbytes);
    }

    public function test_get_summary_reports_average_saving_per_file(): void {
        $this->resetAfterTest();
        $this->assertSame(0, report::get_summary()->averagebytes);

        $this->create_tracking_record(1, 1000, 900);
        $this->create_tracking_record(2, 500, 500);
        $this->create_tracking_record(3, 1000, 500);
        $summary = report::get_summary();
        $this->assertSame(300, $summary->averagebytes);
        $this->assertSame(30.0, $summary->averagepercent);
    }

    public function test_cached_totals_drop_legacy_short_lists_when_updated(): void {
        $this->resetAfterTest();
        $stats = report::rebuild_site_stats();
        $stats->topsavings = [(object) ['filename' => 'old.jpg']];
        $stats->recent = [(object) ['filename' => 'old.jpg']];
        \cache::make('tool_imageoptimizer', 'sitestats')->set(report::CACHE_KEY, $stats);

        $updated = report::apply_delta(1, 1, 100);
        $this->assertSame(1, $updated->summary->filestracked);
        $this->assertSame(100, $updated->summary->savedbytes);
        $this->assertObjectNotHasProperty('topsavings', $updated);
        $this->assertObjectNotHasProperty('recent', report::get_site_stats());
    }

    public function test_get_files_sorted_by_savings(): void {
        $this->resetAfterTest();

        $this->assertSame([], report::get_files(['savedbytes' => SORT_DESC], 0, 5));
        $this->create_tracking_record(13, 10000, 10000);
        $this->create_tracking_record(14, 10000, 10001);
        $this->assertSame([], report::get_files(['savedbytes' => SORT_DESC], 0, 5));

        for ($i = 1; $i <= 12; $i++) {
            $this->create_tracking_record($i, 1000, 1000 - $i * 10);
        }

        $files = report::get_files(['savedbytes' => SORT_DESC], 0, 5);

        $this->assertCount(5, $files);
        $this->assertSame(
            ['image12.jpg', 'image11.jpg', 'image10.jpg', 'image9.jpg', 'image8.jpg'],
            array_column($files, 'filename')
        );
        $this->assertSame(1000, (int) $files[0]->originalsize);
        $this->assertSame(880, (int) $files[0]->optimizedsize);
        $this->assertSame(120, (int) $files[0]->savedbytes);
    }

    public function test_get_files_sorted_by_date(): void {
        global $DB;
        $this->resetAfterTest();

        $this->assertSame([], report::get_files(['timeprocessed' => SORT_DESC], 0, 5));
        for ($i = 1; $i <= 8; $i++) {
            $this->create_tracking_record($i, 1000, 900);
            $DB->set_field('tool_imageoptimizer_files', 'timeprocessed', 1000 + $i, ['filename' => "image{$i}.jpg"]);
        }
        $DB->set_field('tool_imageoptimizer_files', 'timeprocessed', 1008, ['filename' => 'image7.jpg']);
        $this->create_tracking_record(9, 10000, 10000);
        $this->create_tracking_record(10, 10000, 10001);

        $files = report::get_files(['timeprocessed' => SORT_DESC], 0, 5);

        $this->assertSame(
            ['image8.jpg', 'image7.jpg', 'image6.jpg', 'image5.jpg', 'image4.jpg'],
            array_column($files, 'filename')
        );
    }

    public function test_csv_export_contains_all_optimized_files(): void {
        global $DB;
        $this->resetAfterTest();

        for ($i = 1; $i <= 7; $i++) {
            $this->create_tracking_record($i, 1000, 900);
            $DB->set_field('tool_imageoptimizer_files', 'timeprocessed', 1000 + $i, ['filename' => "image{$i}.jpg"]);
        }
        $DB->set_field('tool_imageoptimizer_files', 'filename', '=SUM(1,2).jpg', ['filename' => 'image7.jpg']);
        $DB->set_field('tool_imageoptimizer_files', 'filename', '  +1.jpg', ['filename' => 'image6.jpg']);
        $DB->set_field('tool_imageoptimizer_files', 'filename', "\tname.jpg", ['filename' => 'image5.jpg']);
        $this->create_tracking_record(8, 1000, 1000);
        $this->create_tracking_record(9, 1000, 1001);

        $path = \core\dataformat::write_data(
            'image-optimizations',
            'csv',
            report::get_export_columns(),
            report::get_optimized_files(),
            [report::class, 'format_export_row']
        );

        $handle = fopen($path, 'r');
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        $this->assertSame(report::get_export_columns(), $header);
        $rows = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        $this->assertCount(7, $rows);
        $this->assertSame(["'=SUM(1,2).jpg", '', '1000', '900', '100', '1970-01-01 00:16:47'], $rows[0]);
        $this->assertSame("'  +1.jpg", $rows[1][0]);
        $this->assertSame("'\tname.jpg", $rows[2][0]);
        $this->assertSame('image1.jpg', $rows[6][0]);
    }

    public function test_get_context_url(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.jpg',
        ], 'image contents');
        $this->create_tracking_record(1, 1000, 100, $file);

        $tracking = report::get_files(['savedbytes' => SORT_DESC], 0, 1)[0];
        $this->assertEquals($context->get_url(), report::get_context_url($tracking));
        $this->assertSame($context->get_url()->out(false), report::format_export_row($tracking)[1]);

        $DB->set_field('tool_imageoptimizer_files', 'contextid', 999999999);
        $tracking = report::get_files(['savedbytes' => SORT_DESC], 0, 1)[0];
        $this->assertNull(report::get_context_url($tracking));

        $DB->set_field('tool_imageoptimizer_files', 'contextid', $context->id);
        $file->delete();
        $tracking = report::get_files(['savedbytes' => SORT_DESC], 0, 1)[0];
        $this->assertNull(report::get_context_url($tracking));
    }

    public function test_get_context_url_for_activity(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);
        $tracking = (object) ['fileid' => 1, 'contextid' => $context->id];

        $this->assertEquals(
            new \moodle_url('/mod/page/view.php', ['id' => $page->cmid]),
            report::get_context_url($tracking)
        );
    }

    public function test_course_report_only_includes_readable_files_in_course(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $page = $generator->create_module('page', ['course' => $course->id]);
        $otherpage = $generator->create_module('page', ['course' => $othercourse->id]);
        $hiddenpage = $generator->create_module('page', ['course' => $course->id, 'visible' => 0]);

        $fs = get_file_storage();
        foreach ([$page, $otherpage, $hiddenpage] as $index => $activity) {
            $file = $fs->create_file_from_string([
                'contextid' => \context_module::instance($activity->cmid)->id,
                'component' => 'mod_page',
                'filearea' => 'intro',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => "photo{$index}.jpg",
            ], 'image contents');
            $this->create_tracking_record($index + 1, 1000, 100, $file);
        }
        $unsupported = $fs->create_file_from_string([
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'unknown',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'private.jpg',
        ], 'private image');
        $this->create_tracking_record(4, 1000, 100, $unsupported);

        $this->setUser($teacher);
        $context = \context_course::instance($course->id);
        // The totals count every tracked image of the course, and nothing from the other course.
        $summary = course_report::get_summary($context);
        $this->assertSame(3, $summary->filestracked);
        $this->assertSame(3, $summary->filesoptimized);
        $this->assertSame(2700, $summary->savedbytes);
        // Editing teachers can view their own course's hidden activities; the file the
        // file browser does not serve is listed without its name.
        $this->assertEqualsCanonicalizing(['photo0.jpg', 'photo2.jpg'], $this->visible_names(
            course_report::get_files($context, ['savedbytes' => SORT_DESC], 0, 5)
        ));
        $this->assertSame(1, $this->hidden_count(course_report::get_files($context, ['savedbytes' => SORT_DESC], 0, 5)));
        $export = iterator_to_array(course_report::get_optimized_files($context), false);
        $this->assertCount(3, $export);
        $this->assertEqualsCanonicalizing(['photo0.jpg', 'photo2.jpg'], $this->visible_names($export));
        $rows = array_map([report::class, 'format_export_row'], $export);
        $this->assertNotContains('private.jpg', array_column($rows, 0));
        $this->assertContains(get_string('report:hiddenfile', 'tool_imageoptimizer'), array_column($rows, 0));
    }

    /**
     * Names of the rows the current user may see.
     *
     * @param \stdClass[] $rows prepared course rows
     * @return string[]
     */
    private function visible_names(array $rows): array {
        return array_values(array_column(array_filter($rows, fn($row) => $row->visible), 'filename'));
    }

    /**
     * Number of rows whose name is withheld from the current user.
     *
     * @param \stdClass[] $rows prepared course rows
     * @return int
     */
    private function hidden_count(array $rows): int {
        return count(array_filter($rows, fn($row) => !$row->visible));
    }

    public function test_course_report_limits_and_orders_lists_but_exports_all_reductions(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $page = $generator->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);

        for ($i = 1; $i <= 8; $i++) {
            $file = get_file_storage()->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_page',
                'filearea' => 'intro',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => "photo{$i}.jpg",
            ], 'image contents');
            $this->create_tracking_record($i, 1000, $i === 8 ? 1000 : 1000 - $i * 10, $file);
            $DB->set_field(
                'tool_imageoptimizer_files',
                'timeprocessed',
                1000 + (8 - $i),
                ['pathnamehash' => $file->get_pathnamehash()]
            );
        }

        $this->setUser($teacher);
        $coursecontext = \context_course::instance($course->id);
        $summary = course_report::get_summary($coursecontext);
        $this->assertSame(8, $summary->filestracked);
        $this->assertSame(7, $summary->filesoptimized);
        $this->assertSame(280, $summary->savedbytes);
        $this->assertSame(
            ['photo7.jpg', 'photo6.jpg', 'photo5.jpg', 'photo4.jpg', 'photo3.jpg'],
            $this->visible_names(course_report::get_files($coursecontext, ['savedbytes' => SORT_DESC], 0, 5))
        );
        $this->assertSame(
            ['photo1.jpg', 'photo2.jpg', 'photo3.jpg', 'photo4.jpg', 'photo5.jpg'],
            $this->visible_names(course_report::get_files($coursecontext, ['timeprocessed' => SORT_DESC], 0, 5))
        );
        $this->assertCount(7, iterator_to_array(course_report::get_optimized_files($coursecontext), false));

        // The full list pages and sorts in SQL.
        $page = course_report::get_files($coursecontext, ['filename' => SORT_ASC], 2, 3);
        $this->assertSame(['photo3.jpg', 'photo4.jpg', 'photo5.jpg'], $this->visible_names($page));
    }

    public function test_course_report_respects_assignment_separate_groups(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $teacher = $generator->create_user();
        $student1 = $generator->create_user();
        $student2 = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($student1->id, $course->id, 'student');
        $generator->enrol_user($student2->id, $course->id, 'student');
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group1->id, 'userid' => $teacher->id]);
        $generator->create_group_member(['groupid' => $group1->id, 'userid' => $student1->id]);
        $generator->create_group_member(['groupid' => $group2->id, 'userid' => $student2->id]);

        $activity = $generator->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($activity->cmid);
        $cm = get_coursemodule_from_id('assign', $activity->cmid, $course->id, false, MUST_EXIST);
        $assignment = new \assign($context, $cm, $course);
        $assignment->get_submission_plugin_by_type('file')->set_config('enabled', 1);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);

        foreach ([$student1, $student2] as $index => $student) {
            $submission = $assignment->get_user_submission($student->id, true);
            $file = get_file_storage()->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'assignsubmission_file',
                'filearea' => 'submission_files',
                'itemid' => $submission->id,
                'filepath' => '/',
                'filename' => "submission{$index}.jpg",
                'userid' => $student->id,
            ], 'image contents');
            $this->create_tracking_record($index + 1, 1000, 100, $file);
        }

        $this->setUser($teacher);
        $coursecontext = \context_course::instance($course->id);
        $this->assertSame(['submission0.jpg'], $this->visible_names(
            course_report::get_files($coursecontext, ['savedbytes' => SORT_DESC], 0, 5)
        ));
        $this->assertSame(1, $this->hidden_count(course_report::get_files($coursecontext, ['savedbytes' => SORT_DESC], 0, 5)));
        $export = iterator_to_array(course_report::get_optimized_files($coursecontext), false);
        $this->assertSame(['submission0.jpg'], $this->visible_names($export));

        assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $roleid, $context->id, true);
        $export = iterator_to_array(course_report::get_optimized_files($coursecontext), false);
        $this->assertEqualsCanonicalizing(['submission0.jpg', 'submission1.jpg'], $this->visible_names($export));
    }

    /**
     * A file of another component stored under a module's own area, item, path and
     * name is not reported under the module's file: the module's callback is only
     * told the area, so the plugin compares the file it found with the tracked one.
     */
    public function test_course_report_hides_a_namesake_of_a_module_file(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $page = $generator->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);
        $fs = get_file_storage();
        $base = ['contextid' => $context->id, 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'same.jpg'];
        $fs->create_file_from_string($base + ['component' => 'mod_page'], 'page image');
        $foreign = $fs->create_file_from_string($base + ['component' => 'tool_imageoptimizer_test'], 'other image');
        $this->create_tracking_record(1, 1000, 100, $foreign);

        $this->setUser($teacher);
        $rows = course_report::get_files(\context_course::instance($course->id), ['savedbytes' => SORT_DESC], 0, 5);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $this->hidden_count($rows));
    }

    /**
     * Question images, which the file browser does not serve, are named for those
     * who may view all questions of the bank, and withheld from others.
     */
    public function test_course_report_question_files_follow_question_viewall(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $viewer = $generator->create_and_enrol($course, 'teacher');
        $qbank = $generator->create_module('qbank', ['course' => $course->id]);
        $context = \context_module::instance($qbank->cmid);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'question',
            'filearea' => 'questiontext',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'diagram.png',
        ], 'question image');
        $this->create_tracking_record(1, 1000, 100, $file);
        $DB->set_field('tool_imageoptimizer_files', 'component', 'question');

        $coursecontext = \context_course::instance($course->id);
        $this->setUser($teacher);
        $this->assertSame(['diagram.png'], $this->visible_names(
            course_report::get_files($coursecontext, ['savedbytes' => SORT_DESC], 0, 5)
        ));

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability('moodle/question:viewall', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->setUser($viewer);
        $this->assertSame(1, $this->hidden_count(course_report::get_files($coursecontext, ['savedbytes' => SORT_DESC], 0, 5)));
    }

    /**
     * A submission file whose activity's course module row is gone (a broken
     * deletion) is withheld, instead of the page failing on an unknown module.
     */
    public function test_course_report_survives_a_file_of_a_missing_activity(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($assign->cmid);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'assignsubmission_file',
            'filearea' => 'submission_files',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'orphan.jpg',
        ], 'orphan image');
        $this->create_tracking_record(1, 1000, 100, $file);
        $DB->set_field('tool_imageoptimizer_files', 'component', 'assignsubmission_file');
        $DB->delete_records('course_modules', ['id' => $assign->cmid]);
        rebuild_course_cache($course->id, true);

        $this->setUser($teacher);
        $rows = course_report::get_files(\context_course::instance($course->id), ['savedbytes' => SORT_DESC], 0, 5);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $this->hidden_count($rows));
    }

    /**
     * Sorting only ever uses known columns; anything else falls back to the default.
     */
    public function test_order_sql_uses_only_known_columns(): void {
        $this->assertSame('o.filename ASC, o.id ASC', report::order_sql(['filename' => SORT_ASC]));
        $this->assertSame(
            'o.savedbytes DESC, o.id DESC',
            report::order_sql(['savedbytes' => SORT_DESC, 'context' => SORT_ASC, 'id; DROP TABLE x' => SORT_ASC])
        );
        $this->assertSame('o.timeprocessed DESC, o.id DESC', report::order_sql([]));
        // The site-wide list sorts on indexed columns only.
        $this->assertSame(
            'o.timeprocessed DESC, o.id DESC',
            report::order_sql(['filename' => SORT_ASC], report::SITE_SORT_COLUMNS)
        );
        $this->assertSame(
            'o.savedbytes ASC, o.id ASC',
            report::order_sql(['savedbytes' => SORT_ASC, 'timeprocessed' => SORT_DESC], report::SITE_SORT_COLUMNS)
        );
    }

    /**
     * A question file outside a question bank belongs to an attempt (an essay's
     * attachment): its name is withheld even from those who may view all questions.
     */
    public function test_course_report_hides_question_files_of_attempts(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'question',
            'filearea' => 'response_attachments',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'student_sicknote.jpg',
        ], 'attempt image');
        $this->create_tracking_record(1, 1000, 100, $file);

        $this->setUser($teacher);
        $this->assertTrue(has_capability('moodle/question:viewall', $context));
        $rows = course_report::get_files(\context_course::instance($course->id), ['savedbytes' => SORT_DESC], 0, 5);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $this->hidden_count($rows));
    }

    /**
     * The site report's paged list sorts and pages in SQL.
     */
    public function test_site_files_page_and_sort(): void {
        $this->resetAfterTest();

        for ($i = 1; $i <= 6; $i++) {
            $this->create_tracking_record($i, 1000, 1000 - $i * 10);
        }
        $this->create_tracking_record(7, 1000, 1000);

        $page = report::get_files(['savedbytes' => SORT_ASC], 1, 2);
        $this->assertSame(['image2.jpg', 'image3.jpg'], array_values(array_column($page, 'filename')));
        $this->assertSame(6, report::get_site_stats()->summary->filesoptimized);
    }

    public function test_report_table_escapes_file_names(): void {
        $file = (object) [
            'filename' => '<script>alert(1)</script>.jpg',
            'fileid' => null,
            'originalsize' => 1000,
            'optimizedsize' => 100,
            'savedbytes' => 900,
            'timeprocessed' => 1000,
        ];

        $html = \tool_imageoptimizer\output\report_table::filename($file);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
