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
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

/**
 * Tests for report totals.
 *
 * @covers \tool_imageoptimizer\report
 */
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
            'filename' => "image{$index}.jpg",
            'mimetype' => 'image/jpeg',
            'originalsize' => $originalsize,
            'optimizedsize' => $optimizedsize,
            'timeprocessed' => time(),
        ]);
    }

    public function test_get_summary_with_no_tracked_files(): void {
        $this->resetAfterTest();

        $summary = report::get_summary();

        $this->assertSame(0, (int) $summary->filestracked);
        $this->assertSame(0, (int) $summary->filesoptimized);
        $this->assertSame(0, (int) $summary->savedbytes);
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

    public function test_get_top_savings(): void {
        $this->resetAfterTest();

        $this->assertSame([], report::get_top_savings());
        $this->create_tracking_record(13, 10000, 10000);
        $this->create_tracking_record(14, 10000, 10001);
        $this->assertSame([], report::get_top_savings());

        for ($i = 1; $i <= 12; $i++) {
            $this->create_tracking_record($i, 1000, 1000 - $i * 10);
        }

        $files = array_values(report::get_top_savings());

        $this->assertCount(10, $files);
        $this->assertSame(
            ['image12.jpg', 'image11.jpg', 'image10.jpg', 'image9.jpg', 'image8.jpg',
                'image7.jpg', 'image6.jpg', 'image5.jpg', 'image4.jpg', 'image3.jpg'],
            array_column($files, 'filename')
        );
        $this->assertSame(1000, (int) $files[0]->originalsize);
        $this->assertSame(880, (int) $files[0]->optimizedsize);
        $this->assertSame(120, (int) $files[0]->savedbytes);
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

        $tracking = array_values(report::get_top_savings())[0];
        $this->assertEquals($context->get_url(), report::get_context_url($tracking));

        $DB->set_field('tool_imageoptimizer_files', 'contextid', 999999999);
        $tracking = array_values(report::get_top_savings())[0];
        $this->assertNull(report::get_context_url($tracking));

        $DB->set_field('tool_imageoptimizer_files', 'contextid', $context->id);
        $file->delete();
        $tracking = array_values(report::get_top_savings())[0];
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
}
