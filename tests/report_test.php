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
     */
    private function create_tracking_record(int $index, int $originalsize, int $optimizedsize): void {
        global $DB;

        $DB->insert_record('tool_imageoptimizer_files', (object) [
            'pathnamehash' => str_pad((string) $index, 40, '0', STR_PAD_LEFT),
            'contextid' => \context_system::instance()->id,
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
}
