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
 * Tests for the tool_imageoptimizer\task\process_images scheduled task.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 jsAce7
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer\task;

/**
 * Tests for process_images.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_imageoptimizer\task\process_images::class)]
final class process_images_test extends \advanced_testcase {
    /**
     * Most tests check what optimization does, so let GD run when this PHP has
     * no Imagick (as on CI). Tests of the Imagick gate unset this themselves.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
    }

    /**
     * Run the task, discarding its progress summary.
     *
     * @param \tool_imageoptimizer\task\process_images $task
     */
    private function execute_quietly(\tool_imageoptimizer\task\process_images $task): void {
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Build a solid-colour PNG of the given dimensions, large enough that
     * GD/Imagick re-encoding will reliably shrink it.
     *
     * @param int $width
     * @param int $height
     * @return string raw PNG bytes
     */
    private function make_png(int $width, int $height): string {
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x += 10) {
                $colour = imagecolorallocate($image, $x % 256, $y % 256, ($x + $y) % 256);
                imagefilledrectangle($image, $x, $y, $x + 10, $y, $colour);
            }
        }
        ob_start();
        imagepng($image, null, 0);
        $content = ob_get_clean();
        imagedestroy($image);
        return $content;
    }

    /**
     * Build a tiny solid-colour PNG. Such an image is already about as small as
     * PNG allows, so re-encoding it to JPEG (which carries a fixed quantisation
     * and Huffman-table overhead) reliably produces a *larger* file — a
     * deterministic "optimization did not help" case.
     *
     * @param int $width
     * @param int $height
     * @return string raw PNG bytes
     */
    private function make_solid_png(int $width, int $height): string {
        $image = imagecreatetruecolor($width, $height);
        $colour = imagecolorallocate($image, 200, 30, 30);
        imagefilledrectangle($image, 0, 0, $width, $height, $colour);
        ob_start();
        imagepng($image, null, 9);
        $content = ob_get_clean();
        imagedestroy($image);
        return $content;
    }

    /**
     * Call a protected/private method via reflection.
     *
     * @param object $object
     * @param string $method
     * @param array $args
     * @return mixed
     */
    private function call_protected(object $object, string $method, array $args) {
        $ref = new \ReflectionMethod($object, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    public function test_resolve_target_format_keep_preserves_png(): void {
        $task = new process_images();
        $result = $this->call_protected($task, 'resolve_target_format', ['image/png', 'keep']);
        $this->assertSame(['format' => 'png', 'mimetype' => 'image/png'], $result);
    }

    public function test_resolve_target_format_avif(): void {
        $task = new process_images();
        $expected = ['format' => 'avif', 'mimetype' => 'image/avif'];
        $this->assertSame($expected, $this->call_protected($task, 'resolve_target_format', ['image/avif', 'keep']));
        $this->assertSame($expected, $this->call_protected($task, 'resolve_target_format', ['image/png', 'avif']));
    }

    /**
     * GD drops metadata on re-encode, so the original EXIF segment is copied back.
     */
    public function test_optimize_with_gd_keeps_jpeg_exif(): void {
        $image = imagecreatetruecolor(800, 600);
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        imagedestroy($image);
        $exif = "Exif\x00\x00MM\x00\x2A\x00\x00\x00\x08\x00\x00";
        $source = "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);

        $result = $this->call_protected(new process_images(), 'optimize_with_gd', [$source, 'jpeg', 400, 300, 80]);
        $this->assertNotNull($result);
        $this->assertStringContainsString($exif, $result);
        $this->assertNotFalse(@imagecreatefromstring($result));
    }

    public function test_resolve_target_format_keep_preserves_webp(): void {
        $task = new process_images();
        $result = $this->call_protected($task, 'resolve_target_format', ['image/webp', 'keep']);
        $this->assertSame(['format' => 'webp', 'mimetype' => 'image/webp'], $result);
    }

    public function test_resolve_target_format_keep_preserves_jpeg(): void {
        $task = new process_images();
        $result = $this->call_protected($task, 'resolve_target_format', ['image/jpeg', 'keep']);
        $this->assertSame(['format' => 'jpeg', 'mimetype' => 'image/jpeg'], $result);
    }

    public function test_resolve_target_format_keep_converts_gif_to_png(): void {
        // GIF must not fall through to JPEG under "keep": that would flatten
        // transparency (and animation) to a black background. PNG preserves it.
        $task = new process_images();
        $result = $this->call_protected($task, 'resolve_target_format', ['image/gif', 'keep']);
        $this->assertSame(['format' => 'png', 'mimetype' => 'image/png'], $result);
    }

    public function test_resolve_target_format_keep_preserves_tiff(): void {
        $result = $this->call_protected(new process_images(), 'resolve_target_format', ['image/tiff', 'keep']);
        $this->assertSame(['format' => 'tiff', 'mimetype' => 'image/tiff'], $result);
    }

    public function test_resolve_target_format_explicit_webp_overrides_original(): void {
        $task = new process_images();
        $result = $this->call_protected($task, 'resolve_target_format', ['image/png', 'webp']);
        $this->assertSame(['format' => 'webp', 'mimetype' => 'image/webp'], $result);
    }

    public function test_resolve_target_format_explicit_jpeg_overrides_original(): void {
        $task = new process_images();
        $result = $this->call_protected($task, 'resolve_target_format', ['image/png', 'jpeg']);
        $this->assertSame(['format' => 'jpeg', 'mimetype' => 'image/jpeg'], $result);
    }

    public function test_optimize_with_gd_shrinks_and_resizes(): void {
        $task = new process_images();
        $content = $this->make_png(2000, 1500);

        $result = $this->call_protected($task, 'optimize_with_gd', [$content, 'jpeg', 1920, 1080, 80]);

        $this->assertNotNull($result);
        $this->assertLessThan(strlen($content), strlen($result));
        $info = getimagesizefromstring($result);
        $this->assertSame('image/jpeg', $info['mime']);
        $this->assertLessThanOrEqual(1920, $info[0]);
        $this->assertLessThanOrEqual(1080, $info[1]);
    }

    /**
     * Build a PNG with an alpha channel: a striped opaque centre on a fully
     * transparent background, stored uncompressed so that re-encoding shrinks it.
     *
     * @param int $width
     * @param int $height
     * @return string raw PNG bytes
     */
    private function make_transparent_png(int $width, int $height): string {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        for ($y = (int) ($height / 4); $y < (int) ($height * 3 / 4); $y++) {
            $colour = imagecolorallocatealpha($image, 200, $y % 256, 40, 0);
            imageline($image, (int) ($width / 4), $y, (int) ($width * 3 / 4), $y, $colour);
        }
        ob_start();
        imagepng($image, null, 0);
        $content = ob_get_clean();
        imagedestroy($image);
        return $content;
    }

    /**
     * The colour and alpha of one pixel of encoded image content.
     *
     * @param string $content
     * @param int $x
     * @param int $y
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    private function pixel(string $content, int $x, int $y): array {
        $image = imagecreatefromstring($content);
        $colour = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        imagedestroy($image);
        return $colour;
    }

    public function test_optimize_with_gd_keeps_png_transparency(): void {
        $task = new process_images();
        $result = $this->call_protected(
            $task,
            'optimize_with_gd',
            [$this->make_transparent_png(400, 300), 'png', 200, 150, 80]
        );
        $this->assertNotNull($result);
        // 127 is fully transparent in GD; the bug made it 0, opaque black.
        $this->assertSame(127, $this->pixel($result, 1, 1)['alpha']);
        $this->assertSame(0, $this->pixel($result, 100, 75)['alpha']);
    }

    public function test_optimize_with_gd_flattens_a_jpeg_onto_white(): void {
        $task = new process_images();
        $result = $this->call_protected(
            $task,
            'optimize_with_gd',
            [$this->make_transparent_png(400, 300), 'jpeg', 200, 150, 80]
        );
        $this->assertNotNull($result);
        $corner = $this->pixel($result, 1, 1);
        $this->assertGreaterThanOrEqual(245, min($corner['red'], $corner['green'], $corner['blue']));
    }

    public function test_transparent_png_is_not_converted_to_jpeg(): void {
        $this->resetAfterTest();
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');
        set_config('maxwidth', 400, 'tool_imageoptimizer');
        set_config('maxheight', 300, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        $fs = get_file_storage();
        $file = $fs->create_file_from_string(
            $this->file_record('logo.png', 'image/png'),
            $this->make_transparent_png(800, 600)
        );
        $task = new class extends process_images {
            /**
             * Use GD to make this test independent of Imagick.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }
        };

        $this->call_protected($task, 'optimize_file', [$file]);

        $after = $fs->get_file($file->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'logo.png');
        $this->assertSame('image/png', $after->get_mimetype());
        $this->assertSame(127, $this->pixel($after->get_content(), 1, 1)['alpha']);
        $this->assertLessThan($file->get_filesize(), $after->get_filesize());
    }

    public function test_may_have_transparency_reads_the_headers(): void {
        $transparentpng = $this->make_transparent_png(40, 30);
        $this->assertTrue(process_images::may_have_transparency($transparentpng, IMAGETYPE_PNG));
        $this->assertFalse(process_images::may_have_transparency($this->make_png(40, 30), IMAGETYPE_PNG));

        // A palette PNG and a GIF with a transparent colour index.
        $palette = imagecreate(40, 30);
        $background = imagecolorallocate($palette, 255, 255, 255);
        imagecolorallocate($palette, 200, 0, 0);
        imagecolortransparent($palette, $background);
        ob_start();
        imagepng($palette);
        $palettepng = ob_get_clean();
        ob_start();
        imagegif($palette);
        $transparentgif = ob_get_clean();
        imagedestroy($palette);
        // Never marked transparent: clearing the index afterwards leaves a flagged extension in some GD builds.
        $opaquepalette = imagecreate(40, 30);
        imagecolorallocate($opaquepalette, 255, 255, 255);
        ob_start();
        imagegif($opaquepalette);
        $opaquegif = ob_get_clean();
        imagedestroy($opaquepalette);
        $this->assertTrue(process_images::may_have_transparency($palettepng, IMAGETYPE_PNG));
        $this->assertTrue(process_images::may_have_transparency($transparentgif, IMAGETYPE_GIF));
        $this->assertFalse(process_images::may_have_transparency($opaquegif, IMAGETYPE_GIF));

        $image = imagecreatefromstring($transparentpng);
        imagesavealpha($image, true);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        $this->assertFalse(process_images::may_have_transparency($jpeg, IMAGETYPE_JPEG));
        if (function_exists('imagewebp')) {
            ob_start();
            imagewebp($image, null, 80);
            $this->assertTrue(process_images::may_have_transparency(ob_get_clean(), IMAGETYPE_WEBP));
            $opaque = imagecreatefromstring($this->make_png(40, 30));
            ob_start();
            imagewebp($opaque, null, 80);
            $this->assertFalse(process_images::may_have_transparency(ob_get_clean(), IMAGETYPE_WEBP));
            imagedestroy($opaque);
        }
        imagedestroy($image);
    }

    public function test_optimize_with_gd_returns_null_for_invalid_content(): void {
        $task = new process_images();
        $result = $this->call_protected($task, 'optimize_with_gd', ['not an image', 'jpeg', 1920, 1080, 80]);
        $this->assertNull($result);
    }

    public function test_optimize_with_imagick_shrinks_and_resizes(): void {
        if (!class_exists('Imagick')) {
            $this->markTestSkipped('Imagick extension is not available.');
        }

        $task = new process_images();
        $content = $this->make_png(2000, 1500);

        $result = $this->call_protected($task, 'optimize_with_imagick', [$content, 'jpeg', 1920, 1080, 80]);

        $this->assertNotNull($result);
        $this->assertLessThan(strlen($content), strlen($result));
        $info = getimagesizefromstring($result);
        $this->assertSame('image/jpeg', $info['mime']);
        $this->assertLessThanOrEqual(1920, $info[0]);
        $this->assertLessThanOrEqual(1080, $info[1]);
    }

    public function test_optimize_with_imagick_returns_null_for_invalid_content(): void {
        if (!class_exists('Imagick')) {
            $this->markTestSkipped('Imagick extension is not available.');
        }

        $task = new process_images();
        $result = $this->call_protected($task, 'optimize_with_imagick', ['not an image', 'jpeg', 1920, 1080, 80]);
        $this->assertNull($result);
    }

    public function test_execute_skips_when_disabled(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 0, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
        ];
        $fs->create_file_from_string($filerecord, $this->make_png(2000, 1500));

        $task = new process_images();
        $task->execute();

        $this->assertSame(0, $DB->count_records('tool_imageoptimizer_files'));
    }

    public function test_manual_reoptimization_preserves_history_and_respects_exclusions(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 100000, 'tool_imageoptimizer');
        set_config('maxwidth', 150, 'tool_imageoptimizer');
        set_config('maxheight', 150, 'tool_imageoptimizer');
        set_config('quality', 70, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');
        set_config('excludedcomponents', 'tool_imageoptimizer_excluded', 'tool_imageoptimizer');
        $this->assertSame('empty', process_images::start_reoptimization());

        $fs = get_file_storage();
        $context = \context_system::instance();
        $create = function (
            string $filename,
            string $component,
            string $content,
            int $saving,
            ?\context $filecontext = null
        ) use (
            $DB,
            $fs,
            $context
        ) {
            $filecontext = $filecontext ?? $context;
            $file = $fs->create_file_from_string([
                'contextid' => $filecontext->id,
                'component' => $component,
                'filearea' => 'test',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $filename,
            ], $content);
            $size = $file->get_filesize();
            $DB->insert_record('tool_imageoptimizer_files', (object) [
                'pathnamehash' => $file->get_pathnamehash(),
                'contextid' => $filecontext->id,
                'component' => $component,
                'filearea' => 'test',
                'itemid' => 0,
                'userid' => null,
                'filename' => $filename,
                'mimetype' => 'image/png',
                'originalsize' => $size + $saving,
                'optimizedsize' => $size,
                'savedbytes' => $saving,
                'timeprocessed' => 100,
            ]);
            return $file;
        };
        $image = $this->make_png(400, 300);
        $reduced = $create('reduced.png', 'tool_imageoptimizer_test', $image, 1000);
        $unchanged = $create('unchanged.png', 'tool_imageoptimizer_test', $image, 0);
        $tiny = $create('tiny.png', 'tool_imageoptimizer_test', $this->make_solid_png(1, 1), 0);
        $excluded = $create('excluded.png', 'tool_imageoptimizer_excluded', $image, 0);
        $replaced = $create('replaced.png', 'tool_imageoptimizer_test', $image, 1000);
        $replaced->delete();
        $neworiginal = $this->make_png(500, 350);
        $replaced = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'replaced.png',
        ], $neworiginal);
        $course = $this->getDataGenerator()->create_course();
        $coursefile = $create('course.png', 'tool_imageoptimizer_test', $image, 0, \context_course::instance($course->id));
        set_config('allowcourseoptout', 1, 'tool_imageoptimizer');
        \tool_imageoptimizer\course_optout::set_opted_out($course->id, true);
        $task = new class extends process_images {
            /**
             * Use GD to make this test independent of Imagick.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }

            /**
             * Simulate successful warning delivery.
             * @return bool
             */
            protected function send_imagick_missing_email(): bool {
                return true;
            }
        };

        // Changing the target alone does not revisit tracked files.
        $task->execute();
        $this->assertSame($image, $fs->get_file_by_id($reduced->get_id())->get_content());
        $this->assertSame('started', process_images::start_reoptimization());
        $this->assertSame('active', process_images::start_reoptimization());

        // A newly tracked file is not part of this already queued pass.
        $late = $create('late.png', 'tool_imageoptimizer_test', $image, 0);
        $upload = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'upload.png',
        ], $image);
        $before = \tool_imageoptimizer\report::rebuild_site_stats()->summary;
        $this->assertSame(7, $before->filestracked);
        $this->assertSame(2, $before->filesoptimized);
        $this->assertSame(2000, $before->savedbytes);

        set_config('enabled', 0, 'tool_imageoptimizer');
        $task->execute();
        $this->assertNotFalse(get_config('tool_imageoptimizer', 'reoptimization'));
        $this->assertSame($image, $fs->get_file_by_id($reduced->get_id())->get_content());

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('allowmetadataloss', 0, 'tool_imageoptimizer');
        $this->expectOutputRegex('/optimization suspended because Imagick is unavailable/');
        $task->execute();
        $this->assertNotFalse(get_config('tool_imageoptimizer', 'reoptimization'));
        $this->assertSame($image, $fs->get_file_by_id($reduced->get_id())->get_content());
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');

        // A pass can span multiple cron windows; no summary is queued yet.
        $this->call_protected($task, 'process_reoptimization', [1]);
        $state = json_decode(get_config('tool_imageoptimizer', 'reoptimization'));
        $this->assertSame(1, $state->files);
        $this->assertGreaterThan(0, $state->savedbytes);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(send_reoptimization_summary::class));
        \tool_imageoptimizer\report::rebuild_site_stats();
        set_config('minsizekb', max(1, intdiv($upload->get_filesize(), 1024)), 'tool_imageoptimizer');
        $task->execute();
        $this->assertFalse(get_config('tool_imageoptimizer', 'reoptimization'));

        $newreduced = $fs->get_file($context->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'reduced.png');
        $newunchanged = $fs->get_file($context->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'unchanged.png');
        $this->assertSame('image/jpeg', $newreduced->get_mimetype());
        $this->assertSame('image/jpeg', $newunchanged->get_mimetype());
        $this->assertLessThan(strlen($image), $newreduced->get_filesize());
        $this->assertSame($image, $fs->get_file_by_id($excluded->get_id())->get_content());
        $this->assertSame($image, $fs->get_file_by_id($coursefile->get_id())->get_content());
        $this->assertSame($image, $fs->get_file_by_id($late->get_id())->get_content());
        $this->assertSame($tiny->get_content(), $fs->get_file_by_id($tiny->get_id())->get_content());

        $first = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $reduced->get_pathnamehash()], '*', MUST_EXIST);
        $second = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $unchanged->get_pathnamehash()], '*', MUST_EXIST);
        $third = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $replaced->get_pathnamehash()], '*', MUST_EXIST);
        $newupload = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $upload->get_pathnamehash()], '*', MUST_EXIST);
        $this->assertEquals(strlen($image) + 1000, $first->originalsize);
        $this->assertEquals(strlen($image) + 1000 - $newreduced->get_filesize(), $first->savedbytes);
        $this->assertEquals(strlen($image) - $newunchanged->get_filesize(), $second->savedbytes);
        $this->assertEquals(strlen($neworiginal), $third->originalsize);
        $summary = \tool_imageoptimizer\report::get_site_stats()->summary;
        $this->assertSame(8, $summary->filestracked);
        $this->assertSame(4, $summary->filesoptimized);
        $this->assertSame(
            (int) $first->savedbytes + (int) $second->savedbytes + (int) $third->savedbytes + (int) $newupload->savedbytes,
            $summary->savedbytes
        );

        $gain = strlen($image) - $newreduced->get_filesize()
            + strlen($image) - $newunchanged->get_filesize()
            + strlen($neworiginal) - (int) $third->optimizedsize;
        $queued = array_values(\core\task\manager::get_adhoc_tasks(send_reoptimization_summary::class));
        $this->assertCount(1, $queued);
        $this->assertEquals((object) ['files' => 3, 'savedbytes' => $gain], $queued[0]->get_custom_data());
        $sink = $this->redirectEmails();
        $queued[0]->execute();
        $emails = $sink->get_messages();
        $this->assertCount(1, $emails);
        $this->assertSame(get_admin()->email, $emails[0]->to);
        $body = quoted_printable_decode($emails[0]->body);
        $this->assertStringContainsString('Files reduced: 3', $body);
        $this->assertStringContainsString("({$gain} bytes)", $body);
        $sink->close();

        // The completed pass is not repeated automatically.
        $hash = $newreduced->get_contenthash();
        $task->execute();
        $this->assertSame($hash, $fs->get_file_by_id($newreduced->get_id())->get_contenthash());
    }

    public function test_reoptimization_advances_by_window_and_stops_at_snapshot(): void {
        global $DB;
        $this->resetAfterTest();
        $fs = get_file_storage();
        $create = function (string $name) use ($DB, $fs): int {
            $file = $fs->create_file_from_string($this->file_record($name, 'image/png'), 'not an image');
            return $DB->insert_record('tool_imageoptimizer_files', (object) [
                'pathnamehash' => $file->get_pathnamehash(),
                'contextid' => $file->get_contextid(),
                'component' => $file->get_component(),
                'filearea' => $file->get_filearea(),
                'itemid' => $file->get_itemid(),
                'filename' => $name,
                'mimetype' => 'image/png',
                'originalsize' => $file->get_filesize(),
                'optimizedsize' => $file->get_filesize(),
                'savedbytes' => 0,
                'timeprocessed' => 100,
            ]);
        };
        $firstid = $create('first.png');
        $lastid = $create('second.png');
        $this->assertSame('started', process_images::start_reoptimization());
        $this->assertEquals((object) [
            'total' => 2,
            'processed' => 0,
            'remaining' => 2,
            'percent' => 0,
        ], process_images::get_reoptimization_progress());
        $create('later.png');
        $task = new process_images();

        $this->call_protected($task, 'process_reoptimization', [1]);
        $state = json_decode(get_config('tool_imageoptimizer', 'reoptimization'));
        $this->assertSame($firstid, $state->cursor);
        $this->assertSame($lastid, $state->lastid);
        $this->assertEquals((object) [
            'total' => 2,
            'processed' => 1,
            'remaining' => 1,
            'percent' => 50,
        ], process_images::get_reoptimization_progress());

        $this->call_protected($task, 'process_reoptimization', [1]);
        $this->assertFalse(get_config('tool_imageoptimizer', 'reoptimization'));
        $queued = array_values(\core\task\manager::get_adhoc_tasks(send_reoptimization_summary::class));
        $this->assertCount(1, $queued);
        $this->assertEquals((object) ['files' => 0, 'savedbytes' => 0], $queued[0]->get_custom_data());
        $sink = $this->redirectEmails();
        $this->expectOutputRegex('/summary emailed/');
        $queued[0]->execute();
        $emails = $sink->get_messages();
        $this->assertCount(1, $emails);
        $this->assertStringContainsString('Files reduced: 0', quoted_printable_decode($emails[0]->body));
        $sink->close();
    }

    public function test_reoptimization_summary_email_is_retried_after_failure(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $summary = new send_reoptimization_summary();
        $summary->set_custom_data(['files' => 0, 'savedbytes' => 0]);
        $taskid = \core\task\manager::queue_adhoc_task($summary);
        // A deliverable-looking administrator whose mail Moodle refuses: over the bounce threshold.
        $CFG->handlebounces = 1;
        set_user_preference('email_bounce_count', 20, get_admin());
        set_user_preference('email_send_count', 20, get_admin());
        $this->expectOutputRegex('/summary emailed/');
        $task = \core\task\manager::get_next_adhoc_task($clock->time(), true, send_reoptimization_summary::class);
        $this->assertInstanceOf(send_reoptimization_summary::class, $task);
        try {
            $task->execute();
            $this->fail('The email must be retried when sending fails.');
        } catch (\moodle_exception $e) {
            $this->assertSame('task:reoptimizationemailfailed', $e->errorcode);
            $this->assertDebuggingCalled();
            \core\task\manager::adhoc_task_failed($task, false);
        }
        $this->assertTrue($DB->record_exists('task_adhoc', ['id' => $taskid]));

        $CFG->handlebounces = 0;
        $clock->bump(61);
        $sink = $this->redirectEmails();
        $task = \core\task\manager::get_next_adhoc_task($clock->time(), true, send_reoptimization_summary::class);
        $this->assertInstanceOf(send_reoptimization_summary::class, $task);
        $task->execute();
        \core\task\manager::adhoc_task_complete($task);
        $emails = $sink->get_messages();
        $this->assertCount(1, $emails);
        $this->assertStringContainsString('Files reduced: 0', quoted_printable_decode($emails[0]->body));
        $this->assertFalse($DB->record_exists('task_adhoc', ['id' => $taskid]));
        $sink->close();
    }

    public function test_reoptimization_with_deleted_files_queues_zero_summary(): void {
        global $DB;
        $this->resetAfterTest();
        $file = get_file_storage()->create_file_from_string($this->file_record('deleted.png', 'image/png'), 'image');
        $DB->insert_record('tool_imageoptimizer_files', (object) [
            'pathnamehash' => $file->get_pathnamehash(),
            'contextid' => $file->get_contextid(),
            'component' => $file->get_component(),
            'filearea' => $file->get_filearea(),
            'itemid' => $file->get_itemid(),
            'filename' => $file->get_filename(),
            'mimetype' => 'image/png',
            'originalsize' => $file->get_filesize(),
            'optimizedsize' => $file->get_filesize(),
            'savedbytes' => 0,
            'timeprocessed' => 100,
        ]);
        $this->assertSame('started', process_images::start_reoptimization());
        $file->delete();
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        (new process_images())->execute();

        $this->assertFalse(get_config('tool_imageoptimizer', 'reoptimization'));
        $queued = array_values(\core\task\manager::get_adhoc_tasks(send_reoptimization_summary::class));
        $this->assertCount(1, $queued);
        $this->assertEquals((object) ['files' => 0, 'savedbytes' => 0], $queued[0]->get_custom_data());
    }

    /**
     * Track a JPEG as already optimized, the way an earlier run leaves it.
     *
     * @param string $filename
     * @param int $width
     * @param int $height
     * @return \stored_file
     */
    private function create_shrunk_jpeg(string $filename, int $width, int $height): \stored_file {
        global $DB;
        $image = imagecreatefromstring($this->make_png($width, $height));
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = ob_get_clean();
        $file = get_file_storage()->create_file_from_string($this->file_record($filename, 'image/jpeg'), $jpeg);
        $DB->insert_record('tool_imageoptimizer_files', (object) [
            'pathnamehash' => $file->get_pathnamehash(),
            'contextid' => $file->get_contextid(),
            'component' => $file->get_component(),
            'filearea' => $file->get_filearea(),
            'itemid' => $file->get_itemid(),
            'filename' => $filename,
            'mimetype' => 'image/jpeg',
            'originalsize' => $file->get_filesize() + 5000,
            'optimizedsize' => $file->get_filesize(),
            'savedbytes' => 5000,
            'timeprocessed' => 100,
        ]);
        return $file;
    }

    public function test_reoptimization_skips_already_shrunk_images_unless_asked(): void {
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('maxwidth', 150, 'tool_imageoptimizer');
        set_config('maxheight', 150, 'tool_imageoptimizer');
        set_config('quality', 70, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');
        $fs = get_file_storage();
        $fits = $this->create_shrunk_jpeg('fits.jpg', 120, 90);
        $toowide = $this->create_shrunk_jpeg('toowide.jpg', 300, 90);
        $task = new class extends process_images {
            /**
             * Use GD to make this test independent of Imagick.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }
        };

        // By default, a shrunk image that the settings would not change is not re-encoded.
        $this->assertSame('started', process_images::start_reoptimization());
        $this->call_protected($task, 'process_reoptimization', [10]);
        $this->assertFalse(get_config('tool_imageoptimizer', 'reoptimization'));
        $same = $fs->get_file($fits->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'fits.jpg');
        $this->assertSame($fits->get_contenthash(), $same->get_contenthash());
        $wide = $fs->get_file($fits->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'toowide.jpg');
        $this->assertSame(150, $wide->get_imageinfo()['width']);
        $this->assertNotSame($toowide->get_contenthash(), $wide->get_contenthash());

        // Asked for every image, it is re-encoded too.
        $this->assertSame('started', process_images::start_reoptimization(true));
        $this->call_protected($task, 'process_reoptimization', [10]);
        $refit = $fs->get_file($fits->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'fits.jpg');
        $this->assertNotSame($fits->get_contenthash(), $refit->get_contenthash());
        $this->assertLessThan($fits->get_filesize(), $refit->get_filesize());
    }

    public function test_reoptimization_summary_finishes_when_email_is_off(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->noemailever = true;
        $summary = new send_reoptimization_summary();
        $summary->set_custom_data(['files' => 1, 'savedbytes' => 10]);
        $this->expectOutputRegex('/summary not emailed/');
        $summary->execute();
    }

    public function test_unreadable_reoptimization_state_is_cleared_not_thrown(): void {
        $this->resetAfterTest();
        set_config('reoptimization', '{not json', 'tool_imageoptimizer');
        $this->assertNull(process_images::get_reoptimization_progress());
        $this->expectOutputRegex('/could not be read/');
        $this->call_protected(new process_images(), 'process_reoptimization', [10]);
        $this->assertFalse(get_config('tool_imageoptimizer', 'reoptimization'));
    }

    public function test_missing_imagick_requires_consent_and_notifies_once(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 100, 'tool_imageoptimizer');
        set_config('maxheight', 100, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');
        unset_config('allowmetadataloss', 'tool_imageoptimizer');

        $fs = get_file_storage();
        $context = \context_system::instance();
        $file = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.png',
        ], $this->make_png(400, 300));
        $original = $file->get_content();
        $sink = $this->redirectEmails();
        $this->expectOutputRegex('/optimization suspended because Imagick is unavailable/');
        $task = new class extends process_images {
            /** @var bool simulated Imagick availability */
            public bool $available = false;

            /**
             * Return the simulated availability.
             * @return bool
             */
            protected function imagick_available(): bool {
                return $this->available;
            }
        };

        $task->execute();
        $task->execute();
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString(
            'admin/settings.php?section=tool_imageoptimizer_settings',
            quoted_printable_decode($messages[0]->body)
        );
        $this->assertStringContainsString($CFG->wwwroot, $messages[0]->body);
        $this->assertSame(get_admin()->email, $messages[0]->to);
        $this->assertSame($original, $fs->get_file_by_id($file->get_id())->get_content());
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]));

        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        $task->execute();
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]));
        $this->assertFalse(get_config('tool_imageoptimizer', 'imagickmissingnotified'));

        set_config('allowmetadataloss', 0, 'tool_imageoptimizer');
        $task->execute();
        $this->assertCount(2, $sink->get_messages());

        $task->available = true;
        $task->execute();
        $this->assertFalse(get_config('tool_imageoptimizer', 'imagickmissingnotified'));
        $task->available = false;
        $task->execute();
        $this->assertCount(3, $sink->get_messages());
        $sink->close();
    }

    public function test_failed_imagick_warning_is_retried(): void {
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_imageoptimizer');
        unset_config('allowmetadataloss', 'tool_imageoptimizer');
        $this->expectOutputRegex('/failed to email the administrator/');
        $task = new class extends process_images {
            /** @var int number of delivery attempts */
            public int $attempts = 0;

            /**
             * Simulate a missing extension.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }

            /**
             * Simulate a failed delivery.
             * @return bool
             */
            protected function send_imagick_missing_email(): bool {
                $this->attempts++;
                return false;
            }
        };
        $task->execute();
        $task->execute();
        $this->assertSame(2, $task->attempts);
        $this->assertFalse(get_config('tool_imageoptimizer', 'imagickmissingnotified'));
    }

    public function test_warning_waits_until_optimization_and_email_are_enabled(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('enabled', 0, 'tool_imageoptimizer');
        unset_config('allowmetadataloss', 'tool_imageoptimizer');
        $CFG->noemailever = true;
        $sink = $this->redirectEmails();
        $this->expectOutputRegex('/email is disabled/');
        $task = new class extends process_images {
            /**
             * Simulate a missing extension.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }
        };

        $task->execute();
        $this->assertCount(0, $sink->get_messages());
        set_config('enabled', 1, 'tool_imageoptimizer');
        $task->execute();
        $this->assertFalse(get_config('tool_imageoptimizer', 'imagickmissingnotified'));
        $CFG->noemailever = false;
        $task->execute();
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
    }

    public function test_gd_avif_fallback_requires_metadata_loss_consent(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('targetformat', 'avif', 'tool_imageoptimizer');
        unset_config('allowmetadataloss', 'tool_imageoptimizer');
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.png',
        ], $this->make_png(50, 50));
        $task = new class extends process_images {
            /** @var int Imagick encoder calls */
            public int $imagickcalls = 0;
            /** @var int GD encoder calls */
            public int $gdcalls = 0;

            /**
             * Simulate an available extension.
             * @return bool
             */
            protected function imagick_available(): bool {
                return true;
            }

            /**
             * Simulate an Imagick build without AVIF.
             * @return bool
             */
            protected static function imagick_can_write_avif(): bool {
                return false;
            }

            /**
             * Simulate a GD build with AVIF.
             * @return bool
             */
            protected static function gd_can_write_avif(): bool {
                return true;
            }

            /**
             * Record an Imagick encoding attempt.
             *
             * @param string $content
             * @param string $format
             * @param int $maxwidth
             * @param int $maxheight
             * @param int $quality
             * @param string|null $inputformat
             * @return string|null
             */
            protected function optimize_with_imagick(
                string $content,
                string $format,
                int $maxwidth,
                int $maxheight,
                int $quality,
                ?string $inputformat = null
            ): ?string {
                $this->imagickcalls++;
                return null;
            }

            /**
             * Record a GD encoding attempt.
             *
             * @param string $content
             * @param string $format
             * @param int $maxwidth
             * @param int $maxheight
             * @param int $quality
             * @return string|null
             */
            protected function optimize_with_gd(
                string $content,
                string $format,
                int $maxwidth,
                int $maxheight,
                int $quality
            ): ?string {
                $this->gdcalls++;
                return null;
            }
        };

        $this->call_protected($task, 'optimize_file', [$file]);
        $this->assertSame(1, $task->imagickcalls);
        $this->assertSame(0, $task->gdcalls);
        $DB->delete_records('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]);
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        $this->call_protected($task, 'optimize_file', [$file]);
        $this->assertSame(1, $task->gdcalls);
    }

    public function test_execute_records_and_skips_images_with_oversized_declared_dimensions(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');

        // A forged PNG header declaring an enormous canvas (50000x50000 =
        // 2.5 billion pixels) in a tiny file. GD/Imagick allocate memory
        // based on declared dimensions, not file size, so this must be
        // rejected before any decode is attempted.
        $ihdr = pack('NN', 50000, 50000) . pack('C5', 8, 2, 0, 0, 0);
        $content = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . "\x00\x00\x00\x00";

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'bomb.png',
        ];
        $fs->create_file_from_string($filerecord, $content);

        $task = new process_images();
        $this->execute_quietly($task);

        // The file itself must be left completely untouched...
        $unchanged = $fs->get_file($context->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'bomb.png');
        $this->assertNotFalse($unchanged);
        $this->assertSame(strlen($content), (int) $unchanged->get_filesize());

        // ...but it must still be recorded as processed, so it is not
        // re-selected and re-read on every run (which, with the id-ordered
        // capped batch, would otherwise starve other files).
        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $unchanged->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertSame((int) $tracking->originalsize, (int) $tracking->optimizedsize);

        // A second run must not reprocess it: the tracking row makes it
        // ineligible, so no further rows are created. (The base PHPUnit dataset
        // may hold other eligible images, so assert the total is stable across
        // runs rather than an absolute count.)
        $countafterfirst = $DB->count_records('tool_imageoptimizer_files');
        $this->execute_quietly($task);
        $this->assertSame($countafterfirst, $DB->count_records('tool_imageoptimizer_files'));
    }

    public function test_execute_records_files_that_do_not_shrink(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 4000, 'tool_imageoptimizer');
        set_config('maxheight', 4000, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        // Forcing JPEG output for a tiny solid PNG guarantees the re-encode is
        // larger than the original, exercising the "did not shrink" path.
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'solid.png',
        ];
        $original = $fs->create_file_from_string($filerecord, $this->make_solid_png(60, 60));
        $originalsize = (int) $original->get_filesize();

        $task = new process_images();
        $this->execute_quietly($task);

        // The original must be left untouched (still a PNG of the same size)...
        $unchanged = $fs->get_file($context->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'solid.png');
        $this->assertNotFalse($unchanged);
        $this->assertSame('image/png', $unchanged->get_mimetype());
        $this->assertSame($originalsize, (int) $unchanged->get_filesize());

        // ...but recorded so it is not re-decoded and re-encoded every run.
        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $unchanged->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertSame($originalsize, (int) $tracking->originalsize);
        $this->assertSame($originalsize, (int) $tracking->optimizedsize);

        // A second run must not reprocess it: assert the total is stable across
        // runs (the base PHPUnit dataset may hold other eligible images).
        $countafterfirst = $DB->count_records('tool_imageoptimizer_files');
        $this->execute_quietly($task);
        $this->assertSame($countafterfirst, $DB->count_records('tool_imageoptimizer_files'));
    }

    public function test_execute_skips_files_under_threshold(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 100000, 'tool_imageoptimizer');

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
        ];
        $fs->create_file_from_string($filerecord, $this->make_png(2000, 1500));

        $task = new process_images();
        $task->execute();

        $this->assertSame(0, $DB->count_records('tool_imageoptimizer_files'));
    }

    public function test_execute_optimizes_file_and_preserves_filename(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        set_config('maxwidth', 1920, 'tool_imageoptimizer');
        set_config('maxheight', 1080, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
        ];
        $original = $fs->create_file_from_string($filerecord, $this->make_png(2000, 1500));
        $originalsize = $original->get_filesize();
        $originalhash = $original->get_contenthash();

        $task = new process_images();
        $this->execute_quietly($task);

        // The filename must never change: embedded "@@PLUGINFILE@@/photo.png"
        // references in rich text content rely on the literal filename
        // staying stable, even though the underlying bytes/format change.
        $optimized = $fs->get_file($context->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'photo.png');
        $this->assertNotFalse($optimized);
        $this->assertSame('photo.png', $optimized->get_filename());
        $this->assertLessThan($originalsize, $optimized->get_filesize());

        // The mimetype must reflect the actual re-encoded content, not the
        // (unchanged) file extension.
        $this->assertSame('image/jpeg', $optimized->get_mimetype());
        $info = getimagesizefromstring($optimized->get_content());
        $this->assertSame('image/jpeg', $info['mime']);

        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $optimized->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertSame('photo.png', $tracking->filename);
        $this->assertSame((int) $originalsize, (int) $tracking->originalsize);
        $this->assertSame((int) $optimized->get_filesize(), (int) $tracking->optimizedsize);
        $this->assertSame($originalhash, $tracking->originalhash);
        $this->assertSame($optimized->get_contenthash(), $tracking->optimizedhash);
    }

    public function test_execute_does_not_reprocess_tracked_files(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        set_config('targetformat', 'keep', 'tool_imageoptimizer');

        $fs = get_file_storage();
        $context = \context_system::instance();
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
        ];
        $created = $fs->create_file_from_string($filerecord, $this->make_png(2000, 1500));

        $task = new process_images();
        $this->execute_quietly($task);
        // The file (filename, and therefore pathnamehash, is preserved) has a
        // tracking row after the first run.
        $this->assertTrue(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $created->get_pathnamehash()])
        );

        // Running again must not reprocess any already-tracked file: the total
        // number of tracking rows is unchanged. (Asserting a stable count
        // rather than an absolute value keeps the test robust to other eligible
        // images present in the base PHPUnit dataset.)
        $countafterfirst = $DB->count_records('tool_imageoptimizer_files');
        $this->execute_quietly($task);
        $this->assertSame($countafterfirst, $DB->count_records('tool_imageoptimizer_files'));
    }

    public function test_execute_records_owner_and_keeps_file_ownership(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        set_config('maxwidth', 1920, 'tool_imageoptimizer');
        set_config('maxheight', 1080, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $user = self::getDataGenerator()->create_user();
        $fs = get_file_storage();
        $context = \context_user::instance($user->id);
        $filerecord = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
            'userid'    => $user->id,
            'author'    => 'Jane Author',
            'license'   => 'cc-4.0',
            'source'    => 'photo.png',
            'timecreated' => 1000000000,
        ];
        $original = $fs->create_file_from_string($filerecord, $this->make_png(2000, 1500));
        $originalsize = (int) $original->get_filesize();

        $task = new process_images();
        $this->execute_quietly($task);

        $optimized = $fs->get_file($context->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'photo.png');
        $this->assertNotFalse($optimized);
        $this->assertLessThan($originalsize, (int) $optimized->get_filesize());

        // The replacement keeps the original owner and attribution.
        $this->assertEquals($user->id, $optimized->get_userid());
        $this->assertSame('Jane Author', $optimized->get_author());
        $this->assertSame('cc-4.0', $optimized->get_license());
        $this->assertSame('photo.png', $optimized->get_source());
        $this->assertEquals(1000000000, $optimized->get_timecreated());

        // The tracking row stores the owner, for the privacy provider.
        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $optimized->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertEquals($user->id, $tracking->userid);
    }

    public function test_execute_records_owner_of_files_that_do_not_shrink(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 4000, 'tool_imageoptimizer');
        set_config('maxheight', 4000, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $user = self::getDataGenerator()->create_user();
        $fs = get_file_storage();
        $context = \context_user::instance($user->id);
        $original = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'solid.png',
            'userid'    => $user->id,
        ], $this->make_solid_png(60, 60));

        $task = new process_images();
        $this->execute_quietly($task);

        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $original->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertEquals($user->id, $tracking->userid);
    }

    public function test_execute_purges_tracking_rows_of_deleted_files(): void {
        global $DB;
        $this->resetAfterTest();

        // Housekeeping must run even while optimization itself is disabled.
        set_config('enabled', 0, 'tool_imageoptimizer');

        $user = self::getDataGenerator()->create_user();
        $context = \context_user::instance($user->id);
        $fs = get_file_storage();
        $base = [
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'userid'    => $user->id,
        ];
        $kept = $fs->create_file_from_string($base + ['filename' => 'kept.jpg'], 'kept bytes');
        $gone = $fs->create_file_from_string($base + ['filename' => 'IMG_john_smith.jpg'], 'gone bytes');

        $ids = [];
        foreach ([$kept, $gone] as $file) {
            $ids[$file->get_filename()] = $DB->insert_record('tool_imageoptimizer_files', (object) [
                'pathnamehash'  => $file->get_pathnamehash(),
                'contextid'     => $context->id,
                'component'     => 'tool_imageoptimizer_test',
                'filearea'      => 'test',
                'itemid'        => 0,
                'userid'        => $user->id,
                'filename'      => $file->get_filename(),
                'mimetype'      => 'image/jpeg',
                'originalsize'  => 1000,
                'optimizedsize' => 100,
                'timeprocessed' => time(),
            ]);
        }

        // The user deletes one file; core removes its {files} row only.
        $gone->delete();
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['id' => $ids['IMG_john_smith.jpg']]));

        $task = new process_images();
        $task->execute();

        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['id' => $ids['IMG_john_smith.jpg']]));
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['id' => $ids['kept.jpg']]));
    }

    /**
     * Build a GIF89a with the given number of 1x1 frames.
     *
     * @param int $frames
     * @return string raw GIF bytes
     */
    private function make_gif(int $frames): string {
        // Header, logical screen descriptor (1x1, 2-colour global table), table.
        $gif = "GIF89a" . "\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xff\xff\xff";
        for ($i = 0; $i < $frames; $i++) {
            // Graphic control extension (10/100 s delay), image descriptor,
            // LZW minimum code size 2 and one data sub-block.
            $gif .= "\x21\xF9\x04\x00\x0A\x00\x00\x00";
            $gif .= "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00";
            $gif .= "\x02\x02\x44\x01\x00";
        }
        return $gif . "\x3B";
    }

    /**
     * Base file record used by the tests below.
     *
     * @param string $filename
     * @param string $mimetype
     * @return array
     */
    private function file_record(string $filename, string $mimetype): array {
        return [
            'contextid' => \context_system::instance()->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => $filename,
            'mimetype'  => $mimetype,
        ];
    }

    public function test_is_multi_frame_detects_animated_gif(): void {
        $this->assertTrue(process_images::is_multi_frame($this->make_gif(2), IMAGETYPE_GIF));
        $this->assertFalse(process_images::is_multi_frame($this->make_gif(1), IMAGETYPE_GIF));
    }

    public function test_is_multi_frame_detects_apng_and_animated_webp(): void {
        $this->assertFalse(process_images::is_multi_frame($this->make_solid_png(10, 10), IMAGETYPE_PNG));
        $this->assertTrue(process_images::is_multi_frame(
            "\x89PNG\r\n\x1a\n" . pack('N', 8) . 'acTL' . pack('NN', 2, 0),
            IMAGETYPE_PNG
        ));
        $this->assertTrue(process_images::is_multi_frame('RIFF....WEBPVP8X....ANIM....', IMAGETYPE_WEBP));
        $this->assertFalse(process_images::is_multi_frame('RIFF....WEBPVP8 ....', IMAGETYPE_WEBP));
    }

    public function test_execute_leaves_animated_gif_unchanged(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $fs = get_file_storage();
        $content = $this->make_gif(2);
        $original = $fs->create_file_from_string($this->file_record('anim.gif', 'image/gif'), $content);
        $contenthash = $original->get_contenthash();

        $task = new process_images();
        $this->execute_quietly($task);

        // Re-encoding would keep only one frame, so the animation must be left
        // exactly as uploaded...
        $after = $fs->get_file($original->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'anim.gif');
        $this->assertNotFalse($after);
        $this->assertSame($contenthash, $after->get_contenthash());
        $this->assertSame('image/gif', $after->get_mimetype());

        // ...and recorded as processed so it is not re-read every run.
        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $after->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertSame((int) $tracking->originalsize, (int) $tracking->optimizedsize);
    }

    public function test_execute_ignores_formats_outside_the_allowlist(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagebmp($image, null, false);
        $bmp = ob_get_clean();
        imagedestroy($image);

        $fs = get_file_storage();
        // A BMP stored as such is never selected.
        $stored = $fs->create_file_from_string($this->file_record('picture.bmp', 'image/bmp'), $bmp);
        // BMP bytes behind an allowed mimetype are sniffed, recorded and skipped.
        $disguised = $fs->create_file_from_string($this->file_record('picture.png', 'image/png'), $bmp);

        $task = new process_images();
        $this->execute_quietly($task);

        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $stored->get_pathnamehash()]));
        $after = $fs->get_file($stored->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'picture.bmp');
        $this->assertSame($stored->get_contenthash(), $after->get_contenthash());

        $after = $fs->get_file($disguised->get_contextid(), 'tool_imageoptimizer_test', 'test', 0, '/', 'picture.png');
        $this->assertSame($disguised->get_contenthash(), $after->get_contenthash());
        $tracking = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $disguised->get_pathnamehash()]);
        $this->assertNotFalse($tracking);
        $this->assertSame((int) $tracking->originalsize, (int) $tracking->optimizedsize);
    }

    public function test_source_format_setting_saves_checked_formats(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->setAdminUser();
        $page = admin_get_root(true)->locate('tool_imageoptimizer_settings');
        $setting = $page->settings->tool_imageoptimizersourceformats;
        $this->assertInstanceOf(\admin_setting_configmulticheckbox::class, $setting);
        $this->assertSame(array_fill_keys(process_images::DEFAULT_SOURCE_FORMATS, 1), $setting->get_defaultsetting());
        $this->assertArrayHasKey('tiff', $setting->choices);
        $html = $setting->output_html($setting->get_defaultsetting());
        $this->assertMatchesRegularExpression('/type="checkbox" name="[^"]+\[jpeg\]"[^>]*\bchecked\b/', $html);
        $this->assertMatchesRegularExpression('/type="checkbox" name="[^"]+\[tiff\]"/', $html);
        $this->assertDoesNotMatchRegularExpression('/type="checkbox" name="[^"]+\[tiff\]"[^>]*\bchecked\b/', $html);

        $this->assertSame('', $setting->write_setting(['png' => 1, 'tiff' => 1, 'xxxxx' => 1]));
        $this->assertSame(['png', 'tiff'], array_keys(process_images::enabled_source_formats()));
        $this->assertSame('', $setting->write_setting(['xxxxx' => 1]));
        $this->assertSame([], process_images::enabled_source_formats());
    }

    public function test_source_format_selection_applies_to_new_files_and_reoptimization(): void {
        global $DB;

        unset_config('sourceformats', 'tool_imageoptimizer');
        $this->assertSame(
            process_images::DEFAULT_SOURCE_FORMATS,
            array_keys(process_images::enabled_source_formats())
        );
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 200, 'tool_imageoptimizer');
        set_config('maxheight', 200, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'keep', 'tool_imageoptimizer');

        $fs = get_file_storage();
        $png = $fs->create_file_from_string($this->file_record('selected.png', 'image/png'), $this->make_png(400, 300));
        $image = imagecreatefromstring($this->make_png(400, 300));
        ob_start();
        imagejpeg($image, null, 90);
        $jpegcontent = ob_get_clean();
        imagedestroy($image);
        $jpeg = $fs->create_file_from_string($this->file_record('excluded.jpg', 'image/jpeg'), $jpegcontent);
        $task = new class extends process_images {
            /**
             * Exercise the GD path.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }
        };

        set_config('sourceformats', '', 'tool_imageoptimizer');
        $this->execute_quietly($task);
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $png->get_pathnamehash()]));
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $jpeg->get_pathnamehash()]));

        set_config('sourceformats', 'png', 'tool_imageoptimizer');
        $this->execute_quietly($task);
        $pngafter = $fs->get_file_by_hash($png->get_pathnamehash());
        $this->assertLessThan($png->get_filesize(), $pngafter->get_filesize());
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $jpeg->get_pathnamehash()]));

        set_config('sourceformats', '', 'tool_imageoptimizer');
        $this->assertSame('started', process_images::start_reoptimization(true));
        $this->execute_quietly($task);
        $this->assertFalse(process_images::reoptimization_active());
        $this->assertSame($pngafter->get_contenthash(), $fs->get_file_by_hash($png->get_pathnamehash())->get_contenthash());

        set_config('sourceformats', 'jpeg', 'tool_imageoptimizer');
        set_config('maxwidth', 50, 'tool_imageoptimizer');
        set_config('maxheight', 50, 'tool_imageoptimizer');
        $this->assertSame('started', process_images::start_reoptimization(true));
        $this->execute_quietly($task);
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $jpeg->get_pathnamehash()]));
        $this->assertSame($pngafter->get_contenthash(), $fs->get_file_by_hash($png->get_pathnamehash())->get_contenthash());

        set_config('sourceformats', 'png', 'tool_imageoptimizer');
        $this->assertSame('started', process_images::start_reoptimization(true));
        $this->execute_quietly($task);
        $this->assertNotSame($pngafter->get_contenthash(), $fs->get_file_by_hash($png->get_pathnamehash())->get_contenthash());
    }

    /**
     * TIFF needs Imagick, and multi-page files must never lose pages.
     */
    public function test_tiff_selection_and_multipage_safety(): void {
        global $DB;

        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF')) {
            $this->markTestSkipped('Imagick with TIFF support is required.');
        }
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 200, 'tool_imageoptimizer');
        set_config('maxheight', 200, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'keep', 'tool_imageoptimizer');
        unset_config('sourceformats', 'tool_imageoptimizer');
        // Metadata is not what this test is about: without consent the metadata
        // check would refuse the multi-page file before its pages are counted.
        set_config('allowtiffmetadataloss', 1, 'tool_imageoptimizer');

        $image = new \Imagick();
        $image->newImage(600, 400, new \ImagickPixel('transparent'), 'tiff');
        $image->setImageCompression(\Imagick::COMPRESSION_NO);
        $single = $image->getImageBlob();
        $image->newImage(600, 400, new \ImagickPixel('red'), 'tiff');
        $multi = $image->getImagesBlob();
        $image->destroy();
        $fs = get_file_storage();
        $file = $fs->create_file_from_string($this->file_record('single.tiff', 'image/tiff'), $single);
        $multipage = $fs->create_file_from_string($this->file_record('multi.tiff', 'image/tiff'), $multi);
        $task = new process_images();
        $this->execute_quietly($task);
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]));

        set_config('sourceformats', 'tiff', 'tool_imageoptimizer');
        $nogd = new class extends process_images {
            /**
             * Simulate an environment without Imagick.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }
        };
        ob_start();
        $nogd->execute();
        $message = ob_get_clean();
        $this->assertStringContainsString('TIFF files are deferred', $message);
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]));

        ob_start();
        $task->execute();
        $this->assertStringContainsString('has multiple pages or could not be encoded', ob_get_clean());
        $after = $fs->get_file_by_hash($file->get_pathnamehash());
        $this->assertLessThan(strlen($single), $after->get_filesize());
        $this->assertSame('image/tiff', $after->get_mimetype());
        $optimized = new \Imagick();
        $optimized->readImageBlob($after->get_content());
        $this->assertTrue($optimized->getImageAlphaChannel());
        $this->assertSame(200, $optimized->getImageWidth());
        $optimized->destroy();
        $this->assertSame($multipage->get_contenthash(), $fs->get_file_by_hash($multipage->get_pathnamehash())->get_contenthash());
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $multipage->get_pathnamehash()]));
    }

    public function test_tiff_to_jpeg_preserves_transparency_as_png(): void {
        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF')) {
            $this->markTestSkipped('Imagick with TIFF support is required.');
        }
        set_config('sourceformats', 'tiff', 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');
        unset_config('allowtiffmetadataloss', 'tool_imageoptimizer');
        set_config('maxwidth', 200, 'tool_imageoptimizer');
        set_config('maxheight', 200, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        $image = new \Imagick();
        $image->newImage(600, 400, new \ImagickPixel('transparent'), 'tiff');
        $image->setImageColorspace(\Imagick::COLORSPACE_GRAY);
        $image->setImageCompression(\Imagick::COMPRESSION_NO);
        $content = $image->getImageBlob();
        $image->destroy();

        $fs = get_file_storage();
        $file = $fs->create_file_from_string($this->file_record('transparent.tif', 'image/tiff'), $content);
        $this->call_protected(new process_images(), 'optimize_file', [$file]);
        $after = $fs->get_file_by_hash($file->get_pathnamehash());
        $this->assertSame('image/png', $after->get_mimetype());
        $result = new \Imagick();
        $result->readImageBlob($after->get_content());
        $this->assertEqualsWithDelta(0, $result->getImagePixelColor(1, 1)->getColor(true)['a'], 0.001);
        $result->destroy();
    }

    public function test_tiff_to_avif_does_not_fall_back_to_gd(): void {
        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF')) {
            $this->markTestSkipped('Imagick with TIFF support is required.');
        }
        set_config('sourceformats', 'tiff', 'tool_imageoptimizer');
        set_config('targetformat', 'avif', 'tool_imageoptimizer');
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        $image = new \Imagick();
        $image->newImage(200, 100, new \ImagickPixel('red'), 'tiff');
        $content = $image->getImageBlob();
        $image->destroy();
        $fs = get_file_storage();
        $file = $fs->create_file_from_string($this->file_record('input.tiff', 'image/tiff'), $content);
        $task = new class extends process_images {
            /**
             * Simulate Imagick without an AVIF encoder.
             * @return bool
             */
            protected static function imagick_can_write_avif(): bool {
                return false;
            }

            /**
             * Simulate GD with an AVIF encoder.
             * @return bool
             */
            protected static function gd_can_write_avif(): bool {
                return true;
            }
        };
        $this->expectOutputRegex('/needs Imagick with AVIF support/');
        $this->call_protected($task, 'optimize_file', [$file]);
        $this->assertSame($file->get_contenthash(), $fs->get_file_by_hash($file->get_pathnamehash())->get_contenthash());
    }

    public function test_tiff_conversion_applies_orientation(): void {
        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF')) {
            $this->markTestSkipped('Imagick with TIFF support is required.');
        }
        $image = new \Imagick();
        $image->newImage(200, 100, new \ImagickPixel('red'), 'tiff');
        $image->setImageOrientation(\Imagick::ORIENTATION_RIGHTTOP);
        $content = $image->getImageBlob();
        $image->destroy();

        $output = $this->call_protected(new process_images(), 'optimize_with_imagick', [
            $content, 'png', 1000, 1000, 80, 'tiff',
        ]);
        $this->assertNotNull($output);
        $info = getimagesizefromstring($output);
        $this->assertSame(100, $info[0]);
        $this->assertSame(200, $info[1]);
    }

    public function test_tiff_metadata_rejects_unknown_and_invalid_directories(): void {
        $task = new process_images();
        $little = "II\x2a\x00\x08\x00\x00\x00" .
            "\x01\x00" . "\x3b\x01\x02\x00\x02\x00\x00\x00A\x00\x00\x00" . "\x00\x00\x00\x00";
        $big = "MM\x00\x2a\x00\x00\x00\x08" .
            "\x00\x01" . "\x01\x3b\x00\x02\x00\x00\x00\x02A\x00\x00\x00" . "\x00\x00\x00\x00";
        $littlemetadata = $this->call_protected($task, 'tiff_metadata', [$little, true]);
        $bigmetadata = $this->call_protected($task, 'tiff_metadata', [$big, true]);
        $this->assertArrayHasKey(315, $littlemetadata);
        $this->assertSame($littlemetadata, $bigmetadata);
        $this->assertNull($this->call_protected($task, 'tiff_metadata', [substr($little, 0, 15), true]));
        $unknown = substr_replace($little, "\xff\xff", 10, 2);
        $this->assertNull($this->call_protected($task, 'tiff_metadata', [$unknown, true]));
    }

    public function test_tiff_metadata_loss_requires_consent(): void {
        global $DB;

        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF')) {
            $this->markTestSkipped('Imagick with TIFF support is required.');
        }
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('sourceformats', 'tiff', 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 200, 'tool_imageoptimizer');
        set_config('maxheight', 200, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'keep', 'tool_imageoptimizer');
        unset_config('allowtiffmetadataloss', 'tool_imageoptimizer');

        $image = new \Imagick();
        $image->newImage(600, 400, new \ImagickPixel('red'), 'tiff');
        $image->setImageCompression(\Imagick::COMPRESSION_NO);
        $content = $image->getImageBlob();
        $image->destroy();
        $short = substr($content, 0, 2) === 'II' ? 'v' : 'n';
        $long = $short === 'v' ? 'V' : 'N';
        $oldoffset = unpack($long, substr($content, 4, 4))[1];
        $count = unpack($short, substr($content, $oldoffset, 2))[1];
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $entries[] = substr($content, $oldoffset + 2 + $i * 12, 12);
        }
        if (strlen($content) % 2) {
            $content .= "\0";
        }
        $offset = strlen($content);
        $author = "Example author\0";
        $valueoffset = $offset + 2 + ($count + 1) * 12 + 4;
        $entries[] = pack($short, 315) . pack($short, 2) . pack($long, strlen($author)) . pack($long, $valueoffset);
        usort($entries, static fn($a, $b) => unpack($short, substr($a, 0, 2))[1] <=> unpack($short, substr($b, 0, 2))[1]);
        $content = substr_replace($content, pack($long, $offset), 4, 4) .
            pack($short, $count + 1) . implode('', $entries) . pack($long, 0) . $author;

        $fs = get_file_storage();
        $file = $fs->create_file_from_string($this->file_record('author.tiff', 'image/tiff'), $content);
        $task = new process_images();
        ob_start();
        $task->execute();
        $this->assertStringContainsString('metadata could not be verified', ob_get_clean());
        $this->assertSame($file->get_contenthash(), $fs->get_file_by_hash($file->get_pathnamehash())->get_contenthash());
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]));

        set_config('allowtiffmetadataloss', 1, 'tool_imageoptimizer');
        $this->assertSame('started', process_images::start_reoptimization());
        $this->execute_quietly($task);
        $this->assertLessThan($file->get_filesize(), $fs->get_file_by_hash($file->get_pathnamehash())->get_filesize());
    }

    public function test_tiff_conversion_does_not_change_orientation_with_xmp(): void {
        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF')) {
            $this->markTestSkipped('Imagick with TIFF support is required.');
        }
        $image = new \Imagick();
        $image->newImage(200, 100, new \ImagickPixel('red'), 'tiff');
        $image->setImageOrientation(\Imagick::ORIENTATION_RIGHTTOP);
        $image->profileImage('xmp', '<x:xmpmeta xmlns:x="adobe:ns:meta/"></x:xmpmeta>');
        $content = $image->getImageBlob();
        $image->destroy();

        $this->expectOutputRegex('/cannot safely convert an oriented TIFF with EXIF or XMP/');
        $output = $this->call_protected(new process_images(), 'optimize_with_imagick', [
            $content, 'png', 1000, 1000, 80, 'tiff',
        ]);
        $this->assertNull($output);
    }

    /**
     * Build an uncompressed TIFF and add ASCII tags to its first directory.
     *
     * @param array $tags tag number => text
     * @param int $dpi resolution written by Imagick (XResolution, YResolution, ResolutionUnit)
     * @return string TIFF bytes
     */
    private function make_tiff_with_tags(array $tags, int $dpi = 300): string {
        $image = new \Imagick();
        $image->newImage(600, 400, new \ImagickPixel('red'), 'tiff');
        $image->setImageCompression(\Imagick::COMPRESSION_NO);
        $image->setImageUnits(\Imagick::RESOLUTION_PIXELSPERINCH);
        $image->setImageResolution($dpi, $dpi);
        $content = $image->getImageBlob();
        $image->destroy();
        $short = substr($content, 0, 2) === 'II' ? 'v' : 'n';
        $long = $short === 'v' ? 'V' : 'N';
        $oldoffset = unpack($long, substr($content, 4, 4))[1];
        $count = unpack($short, substr($content, $oldoffset, 2))[1];
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $entry = substr($content, $oldoffset + 2 + $i * 12, 12);
            if (!isset($tags[unpack($short, substr($entry, 0, 2))[1]])) {
                $entries[] = $entry;
            }
        }
        if (strlen($content) % 2) {
            $content .= "\0";
        }
        $offset = strlen($content);
        $valueoffset = $offset + 2 + (count($entries) + count($tags)) * 12 + 4;
        $values = '';
        foreach ($tags as $tag => $text) {
            $text .= "\0";
            if (strlen($text) % 2) {
                $text .= "\0";
            }
            $entries[] = pack($short, $tag) . pack($short, 2) . pack($long, strlen($text)) .
                pack($long, $valueoffset + strlen($values));
            $values .= $text;
        }
        usort($entries, static fn($a, $b) => unpack($short, substr($a, 0, 2))[1] <=> unpack($short, substr($b, 0, 2))[1]);
        return substr_replace($content, pack($long, $offset), 4, 4) .
            pack($short, count($entries)) . implode('', $entries) . pack($long, 0) . $values;
    }

    public function test_tiff_technical_tags_do_not_block_conversion(): void {
        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF') || !\Imagick::queryFormats('WEBP')) {
            $this->markTestSkipped('Imagick with TIFF and WebP support is required.');
        }
        set_config('sourceformats', 'tiff', 'tool_imageoptimizer');
        set_config('targetformat', 'webp', 'tool_imageoptimizer');
        unset_config('allowtiffmetadataloss', 'tool_imageoptimizer');
        set_config('maxwidth', 200, 'tool_imageoptimizer');
        set_config('maxheight', 200, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');

        // A plain scan: resolution and the scanner's Software tag describe the file, not the picture.
        $scan = $this->make_tiff_with_tags([305 => 'Scanner 1.0']);
        $this->assertSame([], $this->call_protected(new process_images(), 'tiff_metadata', [$scan, false]));
        // A white point other than sRGB's (here D50's x) is colour information and still counts.
        $short = substr($scan, 0, 2) === 'II' ? 'v' : 'n';
        $long = $short === 'v' ? 'V' : 'N';
        $ifd = unpack($long, substr($scan, 4, 4))[1];
        $d50 = null;
        for ($i = 0; $i < unpack($short, substr($scan, $ifd, 2))[1]; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if (unpack($short, substr($scan, $entry, 2))[1] === 318) {
                $values = unpack($long, substr($scan, $entry + 8, 4))[1];
                $d50 = substr_replace($scan, pack($long, 3457) . pack($long, 10000), $values, 8);
            }
        }
        $this->assertNotNull($d50, 'ImageMagick wrote a white point');
        $this->assertArrayHasKey(318, $this->call_protected(new process_images(), 'tiff_metadata', [$d50, false]));
        $fs = get_file_storage();
        $file = $fs->create_file_from_string($this->file_record('scan.tif', 'image/tiff'), $scan);
        $this->call_protected(new process_images(), 'optimize_file', [$file]);
        $this->assertSame('image/webp', $fs->get_file_by_hash($file->get_pathnamehash())->get_mimetype());

        // Real metadata, such as the artist, still needs the administrator's consent.
        $signed = $this->make_tiff_with_tags([305 => 'Scanner 1.0', 315 => 'Example artist']);
        $other = $fs->create_file_from_string($this->file_record('signed.tif', 'image/tiff'), $signed);
        $this->expectOutputRegex('/metadata could not be verified/');
        $this->call_protected(new process_images(), 'optimize_file', [$other]);
        $this->assertSame($other->get_contenthash(), $fs->get_file_by_hash($other->get_pathnamehash())->get_contenthash());
    }

    public function test_tiff_metadata_is_checked_before_decoding(): void {
        if (!class_exists('Imagick') || !\Imagick::queryFormats('TIFF') || !\Imagick::queryFormats('WEBP')) {
            $this->markTestSkipped('Imagick with TIFF and WebP support is required.');
        }
        set_config('sourceformats', 'tiff', 'tool_imageoptimizer');
        set_config('targetformat', 'webp', 'tool_imageoptimizer');
        unset_config('allowtiffmetadataloss', 'tool_imageoptimizer');
        $task = new class extends process_images {
            /** @var int how often the image was decoded */
            public $decoded = 0;

            /**
             * Count the decodes.
             *
             * @param string $content
             * @param string $format
             * @param int $maxwidth
             * @param int $maxheight
             * @param int $quality
             * @param string|null $inputformat
             * @return string|null
             */
            protected function optimize_with_imagick(
                string $content,
                string $format,
                int $maxwidth,
                int $maxheight,
                int $quality,
                ?string $inputformat = null
            ): ?string {
                $this->decoded++;
                return parent::optimize_with_imagick($content, $format, $maxwidth, $maxheight, $quality, $inputformat);
            }
        };
        $fs = get_file_storage();
        $file = $fs->create_file_from_string(
            $this->file_record('signed.tif', 'image/tiff'),
            $this->make_tiff_with_tags([315 => 'Example artist'])
        );
        $this->expectOutputRegex('/metadata could not be verified/');
        $this->call_protected($task, 'optimize_file', [$file]);
        $this->assertSame(0, $task->decoded);
        $this->assertSame($file->get_contenthash(), $fs->get_file_by_hash($file->get_pathnamehash())->get_contenthash());
    }

    public function test_run_summary_counts_files_reduced_again_in_reoptimization(): void {
        global $DB;

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 0, 'tool_imageoptimizer');
        set_config('maxwidth', 400, 'tool_imageoptimizer');
        set_config('maxheight', 400, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'keep', 'tool_imageoptimizer');
        $fs = get_file_storage();
        $file = $fs->create_file_from_string($this->file_record('photo.png', 'image/png'), $this->make_png(800, 600));
        $task = new process_images();
        $this->execute_quietly($task);
        $first = $fs->get_file_by_hash($file->get_pathnamehash())->get_filesize();
        $before = $DB->get_records_menu('tool_imageoptimizer_files', null, '', 'pathnamehash, optimizedsize');
        $this->assertGreaterThan(0, (int) $DB->get_field('tool_imageoptimizer_files', 'savedbytes', [
            'pathnamehash' => $file->get_pathnamehash(),
        ]));

        // Smaller limits, then a pass over the files already reduced once.
        set_config('maxwidth', 200, 'tool_imageoptimizer');
        set_config('maxheight', 200, 'tool_imageoptimizer');
        $this->assertSame('started', process_images::start_reoptimization());
        ob_start();
        $task->execute();
        $output = ob_get_clean();
        $this->assertLessThan($first, $fs->get_file_by_hash($file->get_pathnamehash())->get_filesize());
        $reduced = 0;
        foreach ($DB->get_records_menu('tool_imageoptimizer_files', null, '', 'pathnamehash, optimizedsize') as $hash => $size) {
            $reduced += (int) (isset($before[$hash]) && (int) $size < (int) $before[$hash]);
        }
        $this->assertGreaterThanOrEqual(1, $reduced);
        $this->assertStringContainsString(
            'file(s) in reoptimization; ' . $reduced . ' file(s) reduced',
            $output
        );
    }

    public function test_optimize_with_imagick_keeps_transparency_and_flattens_jpeg_onto_white(): void {
        if (!class_exists('Imagick')) {
            $this->markTestSkipped('Imagick is required.');
        }
        $task = new process_images();
        $source = $this->make_transparent_png(400, 300);
        $png = $this->call_protected($task, 'optimize_with_imagick', [$source, 'png', 200, 150, 80, 'png']);
        $this->assertNotNull($png);
        $this->assertSame(127, $this->pixel($png, 0, 0)['alpha']);
        $this->assertSame(0, $this->pixel($png, 100, 75)['alpha']);

        $jpeg = $this->call_protected($task, 'optimize_with_imagick', [$source, 'jpeg', 200, 150, 80, 'png']);
        $this->assertNotNull($jpeg);
        $corner = $this->pixel($jpeg, 0, 0);
        $this->assertGreaterThanOrEqual(245, min($corner['red'], $corner['green'], $corner['blue']));
    }

    public function test_execute_leaves_aliases_and_their_targets_intact(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/repository/lib.php');
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        set_config('maxwidth', 1920, 'tool_imageoptimizer');
        set_config('maxheight', 1080, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $user = self::getDataGenerator()->create_user();
        $this->setUser($user);
        $usercontext = \context_user::instance($user->id);
        $syscontext = \context_system::instance();

        // Same set-up as core's file_storage_test::test_create_file_from_reference().
        $guestroleid = $DB->get_field('role', 'id', ['shortname' => 'guest']);
        assign_capability('repository/user:view', CAP_ALLOW, $guestroleid, $syscontext->id, true);
        $repos = \repository::get_instances(['type' => 'user']);
        $userrepository = reset($repos);
        $this->assertInstanceOf(\repository::class, $userrepository);

        $fs = get_file_storage();
        $targetrecord = [
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea'  => 'private',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
            'userid'    => $user->id,
        ];
        $target = $fs->create_file_from_string($targetrecord, $this->make_png(2000, 1500));
        $alias = $fs->create_file_from_reference([
            'contextid' => $syscontext->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
        ], $userrepository->id, $fs->pack_reference($targetrecord));
        $this->assertEquals(1, $fs->get_references_count_by_storedfile($target));

        $task = new process_images();
        $this->execute_quietly($task);

        // The target has an alias, so it is recorded but not replaced...
        $targetafter = $fs->get_file($usercontext->id, 'user', 'private', 0, '/', 'photo.png');
        $this->assertSame($target->get_contenthash(), $targetafter->get_contenthash());
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $target->get_pathnamehash()]));

        // ...the alias is never selected, and is still an alias.
        $aliasafter = $fs->get_file($syscontext->id, 'tool_imageoptimizer_test', 'test', 0, '/', 'photo.png');
        $this->assertTrue($aliasafter->is_external_file());
        $this->assertEquals($alias->get_id(), $aliasafter->get_id());
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $alias->get_pathnamehash()]));
        $this->assertEquals(1, $fs->get_references_count_by_storedfile($targetafter));
    }

    /**
     * Files of an opted-out course (and of its activities) are left alone, others are optimized.
     */
    public function test_execute_skips_opted_out_courses(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');

        $generator = $this->getDataGenerator();
        $optedout = $generator->create_course();
        $other = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $optedout->id]);
        $otherpage = $generator->create_module('page', ['course' => $other->id]);

        $fs = get_file_storage();
        $contexts = [
            'course' => \context_course::instance($optedout->id),
            'module' => \context_module::instance($page->cmid),
            'other' => \context_course::instance($other->id),
            'othermodule' => \context_module::instance($otherpage->cmid),
        ];
        $files = [];
        foreach ($contexts as $key => $context) {
            $files[$key] = $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'tool_imageoptimizer_test',
                'filearea'  => 'test',
                'itemid'    => 0,
                'filepath'  => '/',
                'filename'  => 'photo.png',
            ], $this->make_png(2000, 1500));
        }

        \tool_imageoptimizer\course_optout::set_opted_out($optedout->id, true);
        $this->execute_quietly(new process_images());

        $this->assertFalse(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['course']->get_pathnamehash()])
        );
        $this->assertFalse(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['module']->get_pathnamehash()])
        );
        $this->assertTrue(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['other']->get_pathnamehash()])
        );
        $this->assertTrue(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['othermodule']->get_pathnamehash()])
        );

        // Opting back in makes the course eligible again.
        \tool_imageoptimizer\course_optout::set_opted_out($optedout->id, false);
        $this->execute_quietly(new process_images());
        $this->assertTrue(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['course']->get_pathnamehash()])
        );
        $this->assertTrue(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['module']->get_pathnamehash()])
        );
    }

    public function test_course_activation_and_formats_override_site_defaults(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled', 0, 'tool_imageoptimizer');
        set_config('allowcourseoptout', 1, 'tool_imageoptimizer');
        set_config('sourceformats', 'jpeg', 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $fs = get_file_storage();
        $content = $this->make_png(2000, 1500);
        $files = [];
        $contexts = [
            'course' => \context_course::instance($course->id),
            'module' => \context_module::instance($page->cmid),
            'other' => \context_course::instance($other->id),
            'site' => \context_system::instance(),
        ];
        foreach ($contexts as $key => $context) {
            $files[$key] = $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'tool_imageoptimizer_test',
                'filearea' => 'test',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $key . '.png',
            ], $content);
        }
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, 1, ['png']);
        $this->execute_quietly(new process_images());
        foreach (['course', 'module'] as $key) {
            $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', [
                'pathnamehash' => $files[$key]->get_pathnamehash(),
            ]));
        }
        foreach (['other', 'site'] as $key) {
            $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', [
                'pathnamehash' => $files[$key]->get_pathnamehash(),
            ]));
        }

        $after = $fs->get_file_by_hash($files['course']->get_pathnamehash());
        set_config('maxwidth', 50, 'tool_imageoptimizer');
        set_config('maxheight', 50, 'tool_imageoptimizer');
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, 1, []);
        $this->assertSame([], \tool_imageoptimizer\course_optout::formats_for_context($files['course']->get_contextid()));
        $this->assertSame('started', process_images::start_reoptimization(true));
        $this->execute_quietly(new process_images());
        $this->assertSame(
            $after->get_contenthash(),
            $fs->get_file_by_hash($files['course']->get_pathnamehash())->get_contenthash()
        );
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, 1, ['png']);
        $this->assertSame('started', process_images::start_reoptimization(true));
        $this->execute_quietly(new process_images());
        $this->assertNotSame(
            $after->get_contenthash(),
            $fs->get_file_by_hash($files['course']->get_pathnamehash())->get_contenthash()
        );
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, null, null);
        $this->assertSame(
            ['jpeg'],
            array_keys(\tool_imageoptimizer\course_optout::formats_for_context($files['course']->get_contextid()))
        );

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('sourceformats', 'png', 'tool_imageoptimizer');
        $disabledfile = $fs->create_file_from_string([
            'contextid' => $files['course']->get_contextid(),
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'disabled.png',
        ], $content);
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, 0, null);
        $this->execute_quietly(new process_images());
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', [
            'pathnamehash' => $disabledfile->get_pathnamehash(),
        ]));
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', [
            'pathnamehash' => $files['other']->get_pathnamehash(),
        ]));
        set_config('allowcourseoptout', 0, 'tool_imageoptimizer');
        $this->execute_quietly(new process_images());
        $this->assertTrue($DB->record_exists('tool_imageoptimizer_files', [
            'pathnamehash' => $disabledfile->get_pathnamehash(),
        ]));
    }

    /**
     * A context whose path only shares a partial course ID remains eligible.
     */
    public function test_optout_does_not_exclude_partial_path_matches(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $optedout = $generator->create_course();
        $other = $generator->create_course();
        $optedoutcontext = \context_course::instance($optedout->id);
        $othercontext = \context_course::instance($other->id);
        $DB->set_field('context', 'path', $optedoutcontext->path . '0', ['id' => $othercontext->id]);
        \tool_imageoptimizer\course_optout::set_opted_out($optedout->id, true);
        set_config('enabled', 1, 'tool_imageoptimizer');

        [$selection, $params] = \tool_imageoptimizer\course_optout::selection_sql(false);
        $sql = "SELECT ctx.id FROM {context} ctx, (SELECT 'image/png' AS mimetype) f WHERE ctx.id = :id AND {$selection}";
        $this->assertTrue($DB->record_exists_sql($sql, ['id' => $othercontext->id] + $params));
        $this->assertFalse($DB->record_exists_sql($sql, ['id' => $optedoutcontext->id] + $params));
    }

    /**
     * The site setting can disable opt-outs, and deleting a course forgets its opt-out.
     */
    public function test_optout_setting_and_course_deletion(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        \tool_imageoptimizer\course_optout::set_opted_out($course->id, true);
        $this->assertTrue(\tool_imageoptimizer\course_optout::is_opted_out($course->id));

        set_config('allowcourseoptout', 0, 'tool_imageoptimizer');
        $this->assertFalse(\tool_imageoptimizer\course_optout::is_opted_out($course->id));
        set_config('enabled', 1, 'tool_imageoptimizer');
        [$selection] = \tool_imageoptimizer\course_optout::selection_sql(false);
        $this->assertStringNotContainsString('EXISTS', $selection);

        set_config('allowcourseoptout', 1, 'tool_imageoptimizer');
        delete_course($course, false);
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_course', ['courseid' => $course->id]));
    }

    /**
     * Files of excluded components are left untouched wherever they are, also in
     * contexts that no course opt-out reaches, such as a user context.
     */
    public function test_execute_skips_excluded_components(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');

        $user = $this->getDataGenerator()->create_user();
        $usercontext = \context_user::instance($user->id);
        $fs = get_file_storage();
        $files = [];
        foreach (['tool_imageoptimizer_excluded', 'tool_imageoptimizer_test', 'user'] as $component) {
            $files[$component] = $fs->create_file_from_string([
                'contextid' => $usercontext->id,
                'component' => $component,
                'filearea'  => $component === 'user' ? 'private' : 'test',
                'itemid'    => 0,
                'filepath'  => '/',
                'filename'  => 'photo.png',
            ], $this->make_png(2000, 1500));
        }

        // The setting only offers installed components, so the made-up test
        // component is written directly. "core_user" must also exclude files
        // that the file storage records as "user".
        set_config('excludedcomponents', 'tool_imageoptimizer_excluded,core_user', 'tool_imageoptimizer');
        $this->execute_quietly(new process_images());

        foreach (['tool_imageoptimizer_excluded', 'user'] as $component) {
            $this->assertFalse(
                $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files[$component]->get_pathnamehash()])
            );
            $file = $fs->get_file_by_hash($files[$component]->get_pathnamehash());
            $this->assertSame($files[$component]->get_contenthash(), $file->get_contenthash());
        }
        $this->assertTrue(
            $DB->record_exists(
                'tool_imageoptimizer_files',
                ['pathnamehash' => $files['tool_imageoptimizer_test']->get_pathnamehash()]
            )
        );

        // Removing a component from the list makes its files eligible again.
        set_config('excludedcomponents', 'tool_imageoptimizer_excluded', 'tool_imageoptimizer');
        $this->execute_quietly(new process_images());
        $this->assertTrue(
            $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $files['user']->get_pathnamehash()])
        );
        $this->assertFalse(
            $DB->record_exists(
                'tool_imageoptimizer_files',
                ['pathnamehash' => $files['tool_imageoptimizer_excluded']->get_pathnamehash()]
            )
        );
    }

    /**
     * A draft copy made while a teacher edits a form is never optimized, so saving the form
     * cannot write an optimized copy over the original of an opted-out course.
     */
    public function test_execute_skips_draft_copies(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        set_config('maxwidth', 1920, 'tool_imageoptimizer');
        set_config('maxheight', 1080, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $fs = get_file_storage();
        $original = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_page',
            'filearea'  => 'content',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'scan.png',
        ], $this->make_png(2000, 1500));
        \tool_imageoptimizer\course_optout::set_opted_out((int) $course->id, true);

        // The teacher opens the page's edit form: its files are copied into a draft area.
        $draftitemid = 0;
        file_prepare_draft_area($draftitemid, $context->id, 'mod_page', 'content', 0);
        $usercontext = \context_user::instance($teacher->id);
        $draft = $fs->get_file($usercontext->id, 'user', 'draft', $draftitemid, '/', 'scan.png');
        $this->assertNotFalse($draft);

        // Cron runs while the form is open, then the teacher saves it.
        $this->execute_quietly(new process_images());
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $draft->get_pathnamehash()]));
        file_save_draft_area_files($draftitemid, $context->id, 'mod_page', 'content', 0);

        $after = $fs->get_file($context->id, 'mod_page', 'content', 0, '/', 'scan.png');
        $this->assertSame($original->get_contenthash(), $after->get_contenthash());
        $this->assertSame('image/png', $after->get_mimetype());
    }

    /**
     * Embedded images are optimized after their draft areas are saved to the course.
     */
    public function test_execute_optimizes_saved_label_and_section_images(): void {
        global $DB;

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');
        set_config('maxwidth', 800, 'tool_imageoptimizer');
        set_config('maxheight', 600, 'tool_imageoptimizer');
        set_config('quality', 80, 'tool_imageoptimizer');
        set_config('targetformat', 'jpeg', 'tool_imageoptimizer');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $label = $generator->create_module('label', ['course' => $course->id]);
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 0], '*', MUST_EXIST);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $fs = get_file_storage();
        $usercontext = \context_user::instance($teacher->id);
        $image = $this->make_png(1000, 800);
        $areas = [
            [\context_module::instance($label->cmid)->id, 'mod_label', 'intro', 0],
            [\context_course::instance($course->id)->id, 'course', 'section', $section->id],
        ];
        $task = new process_images();

        foreach ($areas as [$contextid, $component, $filearea, $itemid]) {
            $draftitemid = file_get_unused_draft_itemid();
            $draft = $fs->create_file_from_string([
                'contextid' => $usercontext->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => 'screenshot test.png',
            ], $image);
            $url = \moodle_url::make_draftfile_url($draftitemid, '/', 'screenshot test.png')->out(false);

            $this->execute_quietly($task);
            $this->assertSame($draft->get_contenthash(), $fs->get_file_by_id($draft->get_id())->get_contenthash());
            $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $draft->get_pathnamehash()]));

            $html = file_save_draft_area_files(
                $draftitemid,
                $contextid,
                $component,
                $filearea,
                $itemid,
                ['subdirs' => true],
                '<img src="' . $url . '">'
            );
            $this->assertStringContainsString('@@PLUGINFILE@@/screenshot%20test.png', $html);
            $saved = $fs->get_file($contextid, $component, $filearea, $itemid, '/', 'screenshot test.png');
            $this->assertNotFalse($saved);

            $this->execute_quietly($task);
            $optimized = $fs->get_file($contextid, $component, $filearea, $itemid, '/', 'screenshot test.png');
            $this->assertNotFalse($optimized);
            $this->assertLessThan($saved->get_filesize(), $optimized->get_filesize());
            $this->assertSame('image/jpeg', $optimized->get_mimetype());
            $this->assertTrue(
                $DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $optimized->get_pathnamehash()])
            );
        }
    }

    /**
     * A file over the size limit is never selected: reading it whole could exhaust the
     * cron process's memory on every run, and then nothing else would be optimized.
     */
    public function test_execute_skips_files_over_the_size_limit(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('minsizekb', 1, 'tool_imageoptimizer');

        $fs = get_file_storage();
        $file = $fs->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'photo.png',
        ], $this->make_png(2000, 1500));
        $this->assertGreaterThan(2048, $file->get_filesize());

        $task = new class extends process_images {
            /**
             * A limit just above the minimum size, below the test image.
             *
             * @return int
             */
            protected static function max_filesize(): int {
                return 2048;
            }
        };
        $this->execute_quietly($task);

        // Other small images on the site may be processed; this one must not be.
        $this->assertFalse($DB->record_exists('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]));
        $this->assertSame($file->get_contenthash(), $fs->get_file_by_hash($file->get_pathnamehash())->get_contenthash());
    }

    /**
     * The default size limit leaves room for any image under the pixel limit.
     */
    public function test_max_filesize_default(): void {
        $this->assertSame(100 * 1024 * 1024, $this->call_protected(new process_images(), 'max_filesize', []));
    }

    /**
     * A GD build that cannot write WebP leaves the file alone instead of writing JPEG bytes
     * that would be stored under the image/webp mimetype.
     */
    public function test_optimize_with_gd_without_webp_support_returns_null(): void {
        $task = new class extends process_images {
            /**
             * Pretend this GD build has no WebP writer.
             *
             * @return bool
             */
            protected static function gd_can_write_webp(): bool {
                return false;
            }
        };
        $result = $this->call_protected($task, 'optimize_with_gd', [$this->make_png(800, 600), 'webp', 400, 300, 80]);
        $this->assertNull($result);
    }

    /**
     * The ImageMagick limits are put back after each image, and no time limit is set.
     */
    public function test_optimize_with_imagick_restores_resource_limits(): void {
        if (!class_exists('Imagick')) {
            $this->markTestSkipped('The Imagick extension is not installed.');
        }
        $this->assertArrayNotHasKey('RESOURCETYPE_TIME', process_images::imagick_limits());

        $area = \Imagick::RESOURCETYPE_AREA;
        $original = \Imagick::getResourceLimit($area);
        $before = 123456789;
        \Imagick::setResourceLimit($area, $before);
        try {
            $args = [$this->make_png(800, 600), 'jpeg', 400, 300, 80, 'png'];
            $this->call_protected(new process_images(), 'optimize_with_imagick', $args);
            $this->assertEquals($before, \Imagick::getResourceLimit($area));
        } finally {
            \Imagick::setResourceLimit($area, $original);
        }
    }

    /**
     * The course navigation offers the page only to authorized users, even when
     * optimization or either course feature is switched off.
     */
    public function test_course_navigation_link(): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/imageoptimizer/lib.php');
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $context = \context_course::instance($course->id);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');

        $haslink = function (\stdClass $user) use ($course, $context): bool {
            $this->setUser($user);
            $node = \navigation_node::create('root');
            tool_imageoptimizer_extend_navigation_course($node, $course, $context);
            return $node->find('tool_imageoptimizer', \navigation_node::TYPE_SETTING) !== false;
        };

        set_config('enabled', 0, 'tool_imageoptimizer');
        $this->assertTrue($haslink($teacher));
        $this->assertFalse($haslink($student));

        set_config('enabled', 1, 'tool_imageoptimizer');
        $this->assertTrue($haslink($teacher));

        set_config('allowcourseoptout', 0, 'tool_imageoptimizer');
        $this->assertTrue($haslink($teacher));
        $this->assertFalse($haslink($student));

        set_config('allowcoursereport', 0, 'tool_imageoptimizer');
        $this->assertFalse($haslink($teacher));
        $this->assertFalse($haslink($student));

        set_config('allowcourseoptout', 1, 'tool_imageoptimizer');
        $this->assertTrue($haslink($teacher));
        $this->assertFalse($haslink($student));

        // A non-editing teacher may read the report but not opt out: the link
        // follows the report switch alone.
        $viewer = $generator->create_and_enrol($course, 'teacher');
        $this->assertFalse($haslink($viewer));
        set_config('allowcoursereport', 1, 'tool_imageoptimizer');
        $this->assertTrue($haslink($viewer));
        set_config('allowcourseoptout', 0, 'tool_imageoptimizer');
        $this->assertTrue($haslink($viewer));
    }

    /**
     * The clean-up of deleted files' rows checks one window of rows per run and
     * carries on from there at the next run, wrapping round at the end.
     */
    public function test_purge_orphaned_records_walks_the_table_in_windows(): void {
        global $DB;
        $this->resetAfterTest();

        $context = \context_system::instance();
        $ids = [];
        for ($i = 1; $i <= 5; $i++) {
            // No {files} row: every one of these is orphaned.
            $ids[] = $DB->insert_record('tool_imageoptimizer_files', (object) [
                'pathnamehash'  => sha1('orphan' . $i),
                'contextid'     => $context->id,
                'component'     => 'tool_imageoptimizer_test',
                'filearea'      => 'test',
                'itemid'        => 0,
                'userid'        => null,
                'filename'      => "orphan{$i}.jpg",
                'mimetype'      => 'image/jpeg',
                'originalsize'  => 1000,
                'optimizedsize' => 100,
                'timeprocessed' => time(),
                'savedbytes'    => 900,
            ]);
        }
        unset_config('purgecursor', 'tool_imageoptimizer');

        $this->assertSame(2, process_images::purge_orphaned_records(2));
        $this->assertEquals($ids[1], get_config('tool_imageoptimizer', 'purgecursor'));
        $this->assertSame(2, process_images::purge_orphaned_records(2));
        $this->assertSame(1, process_images::purge_orphaned_records(2));
        // The last window reached the end of the table: the next run starts over.
        $this->assertEquals(0, get_config('tool_imageoptimizer', 'purgecursor'));
        $this->assertSame(0, $DB->count_records('tool_imageoptimizer_files', ['component' => 'tool_imageoptimizer_test']));
    }

    /**
     * A run that writes a tracking row rebuilds the cached report totals; reading
     * the report never aggregates the table itself while the cache holds them.
     */
    public function test_execute_rebuilds_report_totals_only_after_a_change(): void {
        global $DB;
        $this->resetAfterTest();

        set_config('enabled', 0, 'tool_imageoptimizer');
        $before = \tool_imageoptimizer\report::rebuild_site_stats();

        // Rows written behind the task's back are not seen while the cache holds the totals:
        // one for a file that exists (kept), one for a file that does not (cleaned up).
        $context = \context_system::instance();
        $kept = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea'  => 'test',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'kept.jpg',
        ], 'kept bytes');
        foreach ([$kept->get_pathnamehash() => 'kept.jpg', sha1('gone') => 'gone.jpg'] as $hash => $name) {
            $DB->insert_record('tool_imageoptimizer_files', (object) [
                'pathnamehash'  => $hash,
                'contextid'     => $context->id,
                'component'     => 'tool_imageoptimizer_test',
                'filearea'      => 'test',
                'itemid'        => 0,
                'userid'        => null,
                'filename'      => $name,
                'mimetype'      => 'image/jpeg',
                'originalsize'  => 1000,
                'optimizedsize' => 100,
                'timeprocessed' => time(),
                'savedbytes'    => 900,
            ]);
        }
        $this->assertEquals($before->summary, \tool_imageoptimizer\report::get_site_stats()->summary);

        // The clean-up deletes the row of the missing file, and the totals are adjusted by
        // exactly that row: they are not recounted, so the kept row is still not seen.
        (new process_images())->execute();
        $after = \tool_imageoptimizer\report::get_site_stats();
        // A recount would give 1 here: the kept row.
        $this->assertSame(max(0, $before->summary->filestracked - 1), $after->summary->filestracked);
        $this->assertSame(max(0, $before->summary->filesoptimized - 1), $after->summary->filesoptimized);
        $this->assertNotEquals(\tool_imageoptimizer\report::get_summary(), $after->summary);
        $this->assertSame(max(0, $before->summary->savedbytes - 900), $after->summary->savedbytes);

        // A run that changes nothing leaves the cached totals alone.
        (new process_images())->execute();
        $this->assertEquals($after, \tool_imageoptimizer\report::get_site_stats());

        // Totals a day old are recounted from the table at the next change, which corrects any drift.
        $stale = clone $after;
        $stale->timebuilt = time() - DAYSECS - 1;
        \cache::make('tool_imageoptimizer', 'sitestats')->set(\tool_imageoptimizer\report::CACHE_KEY, $stale);
        $recounted = \tool_imageoptimizer\report::apply_delta(0, 0, 0);
        $this->assertEquals(\tool_imageoptimizer\report::get_summary(), $recounted->summary);
    }

    /**
     * A privacy deletion invalidates the cached totals and moves the generation on, so
     * a rebuild that read the table before the deletion does not store what it read.
     */
    public function test_invalidate_site_stats_moves_the_generation_on(): void {
        $this->resetAfterTest();

        \tool_imageoptimizer\report::rebuild_site_stats();
        $cache = \cache::make('tool_imageoptimizer', 'sitestats');
        $this->assertNotFalse($cache->get(\tool_imageoptimizer\report::CACHE_KEY));
        $generation = (int) get_config('tool_imageoptimizer', 'statsgeneration');

        \tool_imageoptimizer\report::invalidate_site_stats();
        $this->assertFalse($cache->get(\tool_imageoptimizer\report::CACHE_KEY));
        $this->assertSame($generation + 1, (int) get_config('tool_imageoptimizer', 'statsgeneration'));
    }

    /**
     * Changing a course's opt-out is logged; setting the same value again is not.
     */
    public function test_set_opted_out_triggers_event_on_change(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $sink = $this->redirectEvents();

        \tool_imageoptimizer\course_optout::set_opted_out((int) $course->id, true);
        \tool_imageoptimizer\course_optout::set_opted_out((int) $course->id, true);
        \tool_imageoptimizer\course_optout::set_opted_out((int) $course->id, false);
        \tool_imageoptimizer\course_optout::set_opted_out((int) $course->id, false);

        $events = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \tool_imageoptimizer\event\course_optout_updated
        ));
        $sink->close();
        $this->assertCount(2, $events);
        $this->assertTrue($events[0]->other['optout']);
        $this->assertFalse($events[1]->other['optout']);
        $this->assertEquals(\context_course::instance($course->id), $events[0]->get_context());
        $this->assertStringContainsString('out of', $events[0]->get_description());
    }

    /**
     * Every change of a course's settings is logged, also switching it on or changing its formats.
     */
    public function test_save_settings_logs_every_change(): void {
        $this->resetAfterTest();
        set_config('enabled', 0, 'tool_imageoptimizer');
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $courseid = (int) $course->id;
        $sink = $this->redirectEvents();

        \tool_imageoptimizer\course_optout::save_settings($courseid, 1, null);
        \tool_imageoptimizer\course_optout::save_settings($courseid, 1, null);
        \tool_imageoptimizer\course_optout::save_settings($courseid, 1, ['png']);
        \tool_imageoptimizer\course_optout::save_settings($courseid, 0, ['png']);
        \tool_imageoptimizer\course_optout::save_settings($courseid, null, null);

        $events = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \tool_imageoptimizer\event\course_optout_updated
        ));
        $sink->close();
        $this->assertCount(4, $events);
        $this->assertSame(1, $events[0]->other['enabled']);
        $this->assertNull($events[0]->other['sourceformats']);
        $this->assertStringContainsString('switched image optimization on', $events[0]->get_description());
        $this->assertSame('png', $events[1]->other['sourceformats']);
        $this->assertTrue($events[2]->other['optout']);
        $this->assertNull($events[3]->other['enabled']);
    }

    /**
     * A course cannot choose TIFF unless the administrator enabled it for the site: TIFF widens
     * what ImageMagick parses, a server-wide risk.
     */
    public function test_course_cannot_enable_tiff_without_the_site(): void {
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('sourceformats', 'jpeg,png', 'tool_imageoptimizer');
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $context = \context_course::instance($course->id);
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, 1, ['png', 'tiff']);

        $this->assertSame(['png'], array_keys(\tool_imageoptimizer\course_optout::formats_for_context($context->id)));
        [$sql, $params] = \tool_imageoptimizer\course_optout::selection_sql(true);
        $this->assertNotContains('image/tiff', $params);

        set_config('sourceformats', 'jpeg,png,tiff', 'tool_imageoptimizer');
        $this->assertSame(
            ['png', 'tiff'],
            array_keys(\tool_imageoptimizer\course_optout::formats_for_context($context->id))
        );
        [$sql, $params] = \tool_imageoptimizer\course_optout::selection_sql(true);
        $this->assertContains('image/tiff', $params);
    }

    /**
     * With TIFF selected nowhere, a run does not ask Imagick for its TIFF support.
     */
    public function test_tiff_support_is_not_queried_when_tiff_is_off(): void {
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_imageoptimizer');
        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        set_config('sourceformats', 'jpeg,png', 'tool_imageoptimizer');
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        \tool_imageoptimizer\course_optout::save_settings((int) $course->id, 1, ['png']);
        $task = new class extends process_images {
            /** @var int TIFF support queries */
            public int $queries = 0;

            /**
             * Count the query.
             * @return bool
             */
            protected function tiff_available(): bool {
                $this->queries++;
                return false;
            }
        };
        $this->execute_quietly($task);
        $this->assertSame(0, $task->queries);
    }

    /**
     * Build a JPEG of the given size carrying an EXIF Orientation tag.
     *
     * @param int $width stored width
     * @param int $height stored height
     * @param int $orientation EXIF Orientation, 1-8
     * @param bool $bigendian write the TIFF header as MM (true) or II (false)
     * @return string JPEG bytes
     */
    private function make_oriented_jpeg(int $width, int $height, int $orientation, bool $bigendian = true): string {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = ob_get_clean();
        imagedestroy($image);
        [$s, $l] = $bigendian ? ['n', 'N'] : ['v', 'V'];
        $tiff = ($bigendian ? "MM" : "II") . pack($s, 42) . pack($l, 8)
            . pack($s, 1)
            . pack($s, 0x0112) . pack($s, 3) . pack($l, 1) . pack($s, $orientation) . "\x00\x00"
            . pack($l, 0);
        $exif = "Exif\x00\x00" . $tiff;
        return "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    public function test_jpeg_orientation_reads_both_byte_orders(): void {
        $task = new process_images();
        $this->assertSame(6, $this->call_protected($task, 'jpeg_orientation', [$this->make_oriented_jpeg(4, 2, 6)]));
        $this->assertSame(8, $this->call_protected($task, 'jpeg_orientation', [$this->make_oriented_jpeg(4, 2, 8, false)]));
        $this->assertSame(1, $this->call_protected($task, 'jpeg_orientation', [$this->make_png(4, 2)]));
    }

    /**
     * GD drops the EXIF Orientation when it writes another format, so a phone
     * photo stored sideways (orientation 6) must have its pixels turned.
     */
    public function test_optimize_with_gd_turns_an_oriented_jpeg_written_as_another_format(): void {
        $task = new process_images();
        $source = $this->make_oriented_jpeg(40, 20, 6);

        $png = $this->call_protected($task, 'optimize_with_gd', [$source, 'png', 1000, 1000, 80]);
        $this->assertNotNull($png);
        $info = getimagesizefromstring($png);
        $this->assertSame([20, 40], [$info[0], $info[1]]);

        // A JPEG keeps its EXIF (and so its orientation): the pixels stay as stored.
        $jpeg = $this->call_protected($task, 'optimize_with_gd', [$source, 'jpeg', 1000, 1000, 80]);
        $info = getimagesizefromstring($jpeg);
        $this->assertSame([40, 20], [$info[0], $info[1]]);
        $this->assertSame(6, $this->call_protected($task, 'jpeg_orientation', [$jpeg]));
    }

    /**
     * A header whose dimensions read as 0 x 0 gives a pixel product of 0, so the
     * decompression-bomb guard must refuse it before any decoder is reached.
     */
    public function test_optimize_file_refuses_a_header_without_dimensions(): void {
        global $DB;
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        // Overwrite the IHDR width and height with zeros.
        $content = substr($png, 0, 16) . pack('NN', 0, 0) . substr($png, 24);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'tool_imageoptimizer_test',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'zero.png',
        ], $content);
        $task = new class extends process_images {
            /** @var int decoder calls */
            public int $calls = 0;

            /**
             * Count an Imagick attempt.
             *
             * @param string $content
             * @param string $format
             * @param int $maxwidth
             * @param int $maxheight
             * @param int $quality
             * @param string|null $inputformat
             * @return string|null
             */
            protected function optimize_with_imagick(
                string $content,
                string $format,
                int $maxwidth,
                int $maxheight,
                int $quality,
                ?string $inputformat = null
            ): ?string {
                $this->calls++;
                return null;
            }

            /**
             * Count a GD attempt.
             *
             * @param string $content
             * @param string $format
             * @param int $maxwidth
             * @param int $maxheight
             * @param int $quality
             * @return string|null
             */
            protected function optimize_with_gd(
                string $content,
                string $format,
                int $maxwidth,
                int $maxheight,
                int $quality
            ): ?string {
                $this->calls++;
                return null;
            }
        };

        $this->call_protected($task, 'optimize_file', [$file]);
        $this->assertSame(0, $task->calls, 'A decoder was reached for a 0 x 0 header.');
        $row = $DB->get_record('tool_imageoptimizer_files', ['pathnamehash' => $file->get_pathnamehash()]);
        $this->assertNotFalse($row);
        $this->assertEquals($row->originalsize, $row->optimizedsize);
    }

    /**
     * The report learns of a suspension from a flag the task keeps, whether or
     * not the email went out, and the flag clears once optimization can run.
     */
    public function test_suspension_flag_follows_the_imagick_gate(): void {
        set_config('enabled', 1, 'tool_imageoptimizer');
        unset_config('allowmetadataloss', 'tool_imageoptimizer');
        $task = new class extends process_images {
            /**
             * Simulate a cron PHP without Imagick.
             * @return bool
             */
            protected function imagick_available(): bool {
                return false;
            }

            /**
             * Simulate an email that could not be sent.
             * @return bool
             */
            protected function send_imagick_missing_email(): bool {
                return false;
            }
        };
        $this->expectOutputRegex('/optimization suspended/');

        $task->execute();
        $this->assertEquals(1, get_config('tool_imageoptimizer', 'suspended'));

        set_config('allowmetadataloss', 1, 'tool_imageoptimizer');
        $task->execute();
        $this->assertFalse(get_config('tool_imageoptimizer', 'suspended'));
    }
}
