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
 * Language strings for tool_imageoptimizer.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['cachedef_sitestats'] = 'Image optimization report totals';
$string['course:customformats'] = 'Choose formats for this course instead of the site defaults';
$string['course:enabled'] = 'Optimize images in this course';
$string['course:inherit'] = 'Use the site default ({$a})';
$string['course:intro'] = 'Large images can be resized and recompressed automatically. Images already optimized are not restored when optimization is disabled. Other site-wide safety settings and exclusions still apply.';
$string['course:notallowed'] = 'The administrator did not allow courses to change image optimization settings.';
$string['course:optout'] = 'Do not optimize the images of this course';
$string['course:optout_help'] = 'Tick this box if the original images must stay untouched, for example in a course about image formats.';
$string['course:report'] = 'Course image optimization report';
$string['course:reportdisabled'] = 'The administrator has disabled the course image optimization report.';
$string['course:reportvisibility'] = 'The totals count every tracked image in this course. In the lists and the CSV, the name and location of a file you cannot open in this course are not shown. Whether you can open a file follows each activity\'s own rules, such as hidden activities and separate groups; images in a question bank need the right to view all questions, and those of quiz attempts are never named.';
$string['event:courseoptoutupdated'] = 'Course image optimization opt-out updated';
$string['format:avif'] = 'AVIF';
$string['format:gif'] = 'GIF';
$string['format:jpeg'] = 'JPEG';
$string['format:keep'] = 'Keep original';
$string['format:png'] = 'PNG';
$string['format:tiff'] = 'TIFF';
$string['format:webp'] = 'WEBP';
$string['imageoptimizer:manageoptout'] = 'Manage course image optimization settings';
$string['imageoptimizer:viewcoursereport'] = 'View the course image optimization report';
$string['nav:course'] = 'Image optimization';
$string['pluginname'] = 'Image optimizer';
$string['privacy:metadata:tool_imageoptimizer_files'] = 'Records of files that have been processed by the image optimizer.';
$string['privacy:metadata:tool_imageoptimizer_files:filename'] = 'The name of the processed file.';
$string['privacy:metadata:tool_imageoptimizer_files:optimizedhash'] = 'The content hash of the optimized file.';
$string['privacy:metadata:tool_imageoptimizer_files:optimizedsize'] = 'The size of the file after optimization.';
$string['privacy:metadata:tool_imageoptimizer_files:originalhash'] = 'The content hash of the original file.';
$string['privacy:metadata:tool_imageoptimizer_files:originalsize'] = 'The size of the file before optimization.';
$string['privacy:metadata:tool_imageoptimizer_files:pathnamehash'] = 'The path hash identifying the processed file within Moodle\'s file storage.';
$string['privacy:metadata:tool_imageoptimizer_files:timeprocessed'] = 'The time the file was processed.';
$string['privacy:metadata:tool_imageoptimizer_files:userid'] = 'The ID of the user who owned the file when it was processed.';
$string['report:allfiles'] = 'Optimized files';
$string['report:averagesaving'] = 'Average saving per optimized file';
$string['report:backuppath'] = 'Moodle file path / original filedir path';
$string['report:batchlimit'] = 'Each run considers up to {$a} files, including reoptimizations. Images not reached yet may be processed in later runs.';
$string['report:context'] = 'Context';
$string['report:contextunavailable'] = 'File or context no longer available';
$string['report:downloadcsv'] = 'Download this list (CSV)';
$string['report:filename'] = 'File name';
$string['report:filesoptimized'] = 'Files reduced in size';
$string['report:filestracked'] = 'Files tracked';
$string['report:hiddenfile'] = 'A file you cannot open';
$string['report:imagickavailable'] = 'Imagick is available in the web server PHP environment.';
$string['report:imagickmissing'] = 'Imagick is not available in the web server PHP environment. If it is also unavailable to the scheduled task, optimization is suspended unless metadata loss has been accepted in the plugin settings. GD may remove metadata when re-encoding images.';
$string['report:imagicktaskphp'] = 'The scheduled task may use a different PHP environment; check that Imagick is available there too.';
$string['report:metric'] = 'Metric';
$string['report:noavif'] = 'The target format is AVIF, but neither Imagick with AVIF support nor GD with AVIF support (PHP 8.1+) is available to the web server. If the scheduled task has neither, it cannot write AVIF and leaves the images unchanged.';
$string['report:nooptimizations'] = 'No files have been reduced in size yet.';
$string['report:nowebp'] = 'The target format is WebP, but neither Imagick nor GD with WebP support is available to the web server. If the scheduled task has neither, it cannot write WebP and leaves the images unchanged.';
$string['report:optimizedbytes'] = 'Size after optimization (bytes)';
$string['report:optimizedsize'] = 'Size after optimization';
$string['report:originalbytes'] = 'Size before optimization (bytes)';
$string['report:originalpathunknown'] = 'Original filedir path unknown';
$string['report:originalsize'] = 'Size before optimization';
$string['report:processed'] = 'Date optimized';
$string['report:processedutc'] = 'Date optimized (UTC)';
$string['report:reoptimizationactive'] = 'A reoptimization is already queued or in progress. It runs only when image optimization is enabled and allowed.';
$string['report:reoptimizationbusy'] = 'The reoptimization is currently being processed. Please try again later.';
$string['report:reoptimizationconfirm'] = 'Re-evaluate previously examined images, using the settings in effect when the scheduled task runs? Images that were not reduced before are tried again. Images that were already reduced are re-encoded only if the current settings would change them: they are wider or taller than the maximum, or not in the target format. The minimum file size does not apply to this pass, but exclusions and safety checks still apply. A file is replaced only if the result is smaller, and the original is not retained.';
$string['report:reoptimizationempty'] = 'There are no previously examined images to re-evaluate.';
$string['report:reoptimizationprogress'] = 'Reoptimization progress: {$a->processed} of {$a->total} files processed ({$a->percent}%). {$a->remaining} files remaining.';
$string['report:reoptimizationstarted'] = 'Reoptimization has been queued. The scheduled task will process the images in batches when optimization is enabled and allowed.';
$string['report:reoptimize'] = 'Re-run image optimization';
$string['report:reoptimizeall'] = 'Also re-encode images that were already reduced, even when the current settings would not change them';
$string['report:reoptimizeall_warning'] = 'Each re-encode of a compressed image lowers its quality again, usually for a small saving, and may remove metadata. Use this after lowering the compression quality.';
$string['report:retention'] = 'Totals include files that are still tracked. The scheduled task removes the records of deleted files, checking part of the table at each run.';
$string['report:savedbytes'] = 'Space saved (bytes)';
$string['report:savedspace'] = 'Space saved';
$string['report:settings'] = 'Image optimizer settings';
$string['report:statsbuilt'] = 'Totals as of {$a}. The scheduled task updates them after each run that changes them.';
$string['report:suspended'] = 'Image optimization is suspended: when the scheduled task last ran, Imagick was not available to it and metadata loss with GD has not been accepted. Install the PHP Imagick extension for cron, or accept metadata loss in the settings.';
$string['report:task'] = 'Scheduled optimization task';
$string['report:taskmissing'] = 'The scheduled optimization task was not found. Check the scheduled tasks configuration.';
$string['report:tasknote'] = 'This task optimizes eligible uploaded images and processes queued reoptimizations. It may run without optimizing images if no files are eligible. Scheduled runs require Moodle cron to be running.';
$string['report:title'] = 'Image optimization report';
$string['report:value'] = 'Value';
$string['report:viewcontext'] = 'View context';
$string['report:viewtask'] = 'View scheduled task';
$string['settings:allowcourseoptout'] = 'Allow course image optimization settings';
$string['settings:allowcourseoptout_desc'] = 'When enabled, users with the capability tool/imageoptimizer:manageoptout can override activation and source formats for their course. To prevent editing teachers from changing these settings, remove this capability from their role; existing course choices remain in effect. When this setting is disabled, all saved course choices, including opt-outs, are ignored. They apply again if it is re-enabled.';
$string['settings:allowcoursereport'] = 'Enable course reports';
$string['settings:allowcoursereport_desc'] = 'Let users with the capability "View the course image optimization report" (teachers and managers by default) view and download the report of their course.';
$string['settings:allowmetadataloss'] = 'Accept metadata loss when using GD';
$string['settings:allowmetadataloss_desc'] = 'Allow optimization with GD when Imagick is unavailable or cannot encode the selected AVIF format. GD may remove metadata such as EXIF, including orientation and location, and colour profiles. Originals are not retained. If unchecked, the scheduled task suspends optimization when Imagick is unavailable.';
$string['settings:allowtiffmetadataloss'] = 'Accept possible TIFF metadata loss';
$string['settings:allowtiffmetadataloss_desc'] = 'Allow TIFF optimization even when the preservation of native TIFF metadata cannot be verified. Without this, a TIFF with metadata such as a description, camera details, artist, copyright, date, location or colour information is only optimized when it stays TIFF and that metadata is kept; technical tags such as the resolution and the software that wrote the file do not count. Imagick may remove that metadata. Originals are not retained. After enabling this, re-run image optimization to reconsider TIFF files previously left unchanged.';
$string['settings:dimensionsselection'] = 'This does not determine whether an image is selected.';
$string['settings:enabled'] = 'Enable image optimization by default';
$string['settings:enabled_desc'] = 'Controls the default for courses and files outside courses. Courses may override this when course settings are allowed. The optimized image replaces the original, and no copy of the original is kept: back up the file storage first if you may need the originals.';
$string['settings:excludedcomponents'] = 'Excluded components';
$string['settings:excludedcomponents_desc'] = 'Images stored by these components are never optimized, wherever they are, for example drag-and-drop questions whose drop zones depend on the dimensions of the background image, or certificate templates that need print resolution. A plugin\'s subplugins are separate components: excluding an activity does not exclude its submission or feedback plugins. Files optimized before a component was chosen are not restored. Removing a component from the list makes its images eligible again on the next run.';
$string['settings:excludedcomponents_notinstalled'] = '{$a} (not installed)';
$string['settings:excludedcomponents_placeholder'] = 'Search components';
$string['settings:excludedcomponents_subsystem'] = 'Moodle core: {$a}';
$string['settings:maxheight'] = 'Maximum height (px)';
$string['settings:maxheight_desc'] = 'Images taller than this will be resized to fit this limit, preserving aspect ratio. {$a}';
$string['settings:maxwidth'] = 'Maximum width (px)';
$string['settings:maxwidth_desc'] = 'Images wider than this will be resized to fit this limit, preserving aspect ratio. {$a}';
$string['settings:minsizekb'] = 'Minimum file size (KB)';
$string['settings:minsizekb_desc'] = 'Only images strictly larger than this size are eligible for optimization, regardless of their dimensions. Images at or below this size are not processed.';
$string['settings:optimizationheading'] = 'Optimization settings';
$string['settings:quality'] = 'Compression quality (1-100)';
$string['settings:quality_desc'] = 'Quality used when re-encoding lossy formats such as JPEG, WEBP or AVIF.';
$string['settings:reoptimizationdesc'] = 'Save any changes to the settings before re-running image optimization.';
$string['settings:selectionheading'] = 'Image selection';
$string['settings:sourceformats'] = 'Default source formats';
$string['settings:sourceformats_desc'] = 'Select the formats to examine, based on the stored image format. TIFF is off by default and requires Imagick with TIFF support in the scheduled task. Enabling it lets ImageMagick read TIFF files uploaded by any user, a complex format with a long history of decoder vulnerabilities: keep ImageMagick up to date. Multi-page TIFF files are left untouched. Oriented TIFF files with EXIF or XMP are not converted to another format, to avoid changing their displayed orientation. With a JPEG target, TIFF files are converted to PNG to preserve possible transparency. These choices also apply when re-running optimization.';
$string['settings:targetformat'] = 'Target format';
$string['settings:targetformat_desc'] = 'Convert optimized images to this format. "Keep original" preserves the existing format, except that non-animated GIF images are converted to PNG to preserve transparency. With "JPEG", images that may have transparent pixels are kept as PNG, since a JPEG cannot be transparent. Animated images and multi-page TIFF files are not optimized. The filename is never changed, so converting format means the file extension and its actual content may no longer match (this does not affect how the image displays).';
$string['task:imagickmissingbody'] = 'Image optimization is suspended because Imagick is not available to the scheduled task. GD can remove image metadata, such as EXIF and colour profiles, when re-encoding images.

Install the Imagick PHP extension in the environment running Moodle cron, or explicitly accept metadata loss in the image optimizer settings:
{$a}

Once one of these actions is taken, optimization can resume on the next scheduled run. The original files are not retained.';
$string['task:imagickmissingsubject'] = 'Image optimization suspended: Imagick is unavailable';
$string['task:processimages'] = 'Optimize uploaded images';
$string['task:reoptimizationbody'] = 'The requested image reoptimization has finished.

Files reduced: {$a->files}
Additional space saved: {$a->size} ({$a->bytes} bytes)

View the image optimization report:
{$a->url}';
$string['task:reoptimizationemailfailed'] = 'Could not email the reoptimization summary to the primary administrator.';
$string['task:reoptimizationqueuefailed'] = 'Could not queue the reoptimization summary email.';
$string['task:reoptimizationsubject'] = 'Image reoptimization completed';
