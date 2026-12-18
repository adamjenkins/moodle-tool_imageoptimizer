# tool_imageoptimizer

An admin tool plugin for Moodle that automatically resizes and recompresses
oversized images stored anywhere in Moodle's file storage, to reduce disk
usage and improve page load times.

## How it works

Moodle's file API has no single, universal "file uploaded" event fired for
every component, so this plugin works by polling instead of hooking upload
events directly: a scheduled task (`tool_imageoptimizer\task\process_images`,
runs every 15 minutes by default) scans the `files` table for image files
above a configurable file size threshold that haven't been processed yet, and:

1. Resizes the image down to fit within the configured maximum
   width/height (if it's larger), preserving aspect ratio.
2. Recompresses it at the configured quality, optionally converting to a
   different format (JPEG, WEBP or AVIF), or keeping the original format.
3. Replaces the stored file's content in place — **the filename is never
   changed**, only the bytes and the mimetype. The file keeps its owner,
   author, licence and source.
4. Records the result in the `tool_imageoptimizer_files` tracking table so
   the same file isn't reprocessed on the next run.

Each run considers up to 200 files, including reoptimizations; images not
reached yet may be processed in later runs. The administrator report shows
the current per-run limit.

The file size must be strictly greater than the minimum, regardless of image
dimensions. The maximum width and height control resizing, not selection:
eligible images already within both limits are still recompressed, while images
exceeding those dimensions at or below the minimum file size are not processed.
The original is only replaced when the resulting file is smaller.

The administrator report shows each optimized file's Moodle identity and, for
new optimizations, the original content's default `filedir` path. The path
identifies content in a backup; it does not mean the original is still present.
Older records may not have an original content hash. Alternative Moodle file
systems may store content elsewhere.

Images in labels and course section descriptions are eligible after the form
is saved. While editing, Moodle uses temporary `draftfile.php` URLs; draft
files are deliberately excluded to avoid altering an open form or bypassing
course exclusions. Once saved, the permanent files are processed by a later
scheduled task run, subject to the same size, exclusion and safety checks.

The default source formats can be selected in the site settings; individual
courses can override them when course settings are allowed. JPEG, PNG, GIF,
WebP and AVIF are enabled by default; TIFF is disabled by default and requires
Imagick in the scheduled task. The selection applies to both new files and manual
reoptimization, based on each file's current stored format. With no source
format selected, no images are examined.

With "Keep original", non-animated GIF images are converted to PNG to preserve
transparency. Animated images are not optimized. Transparency is kept in PNG,
WebP and AVIF output. A JPEG cannot be transparent, so with the JPEG target an
image that may have transparent pixels is optimized as PNG instead. TIFF can
have transparency, so TIFF sources use PNG with the JPEG target. With "Keep
original", TIFF stays TIFF. Multi-page TIFF files are left untouched. Oriented
TIFF files containing EXIF or XMP are left unchanged when conversion to another
format is requested, to avoid a second rotation from the preserved metadata.

Imagick can drop native TIFF metadata, even when it preserves image profiles.
By default, TIFF files are replaced only when their metadata can be verified as
preserved:

- Technical tags do not count: the resolution, the page number and position,
  the software that wrote the file, the palette and halftone tables, and a
  white point and primaries that are exactly sRGB's (ImageMagick writes these
  on every RGB TIFF). A plain scan carrying only these is converted to another
  format freely.
- A description, page name, camera make and model, artist,
  copyright, date, host computer, colour information, XMP, IPTC or ICC
  profile is metadata. A TIFF carrying any of it is optimized only when it
  stays TIFF ("Keep original") and every such tag survives unchanged.
- Anything else, such as an EXIF or GPS directory or an unknown tag, cannot be
  compared, so the file is left untouched.

This is decided from the original's header before the image is decoded.
Administrators may explicitly accept possible TIFF metadata loss in the
settings. After granting consent, use **Re-run image optimization** to
reconsider TIFF files already examined.

Changing the target format does not automatically revisit images. To
re-evaluate previously examined images, save the settings and use **Re-run
image optimization** on the settings page or administrator report. After
confirmation, the scheduled task works through the files tracked at that time
in batches, alongside new uploads. This includes images not previously reduced
and ignores the minimum size threshold, but still respects course and component
exclusions and the safety checks. It uses the settings in effect during each
run, and only replaces a file when the result is smaller. A new pass cannot be
started while one is already queued or running.

By default the pass leaves alone an image that was already reduced, unless the
current settings would change it: it is wider or taller than the maximum, or not
in the target format. Re-encoding a compressed image lowers its quality again
each time, usually for a small saving. To re-encode those images anyway, for
example after lowering the compression quality, tick **Also re-encode images
that were already reduced** on the confirmation page. When the pass finishes,
the primary administrator is emailed the number of files reduced and the space
saved; nothing is sent, and nothing is retried, when the site sends no email.

Re-encoding can further reduce image quality or remove metadata, even if the
file format is unchanged. No original backup is retained. The pass waits while
no optimization is enabled or optimization is suspended; progress resumes with
the scheduled task. The report retains cumulative savings for files that have not been
replaced independently since their previous pass.

When a pass finishes, the primary site administrator receives an email with
the number of files reduced in that pass and the additional space saved. Moodle
queues the email as an ad hoc task and retries failures according to its task
retry schedule. Newly uploaded files processed alongside the pass are not
included in these totals.

Imagick is used when available. If it is unavailable in the cron PHP
environment, optimization is suspended and the primary site administrator is
emailed once, until Imagick becomes available or metadata loss is explicitly
accepted in the settings. A failed email is retried on the next run. Other
scheduled housekeeping continues while optimization is suspended, and the
optimization report shows a warning for as long as it lasts.

GD can remove metadata, including EXIF location and colour profiles. With the
administrator's consent, GD is used when Imagick is unavailable, or when
Imagick cannot encode AVIF but GD can. Without consent, the latter files are
left untouched. GD copies a JPEG's EXIF into a JPEG it writes; when it writes a
JPEG as another format, it turns the pixels the way the EXIF orientation says,
so photos are not shown sideways. Imagick's ability to preserve profiles also
depends on the output format and installed libraries.

For formats other than TIFF, the EXIF, IPTC and XMP metadata of an image are kept as they were uploaded
(Moodle itself does not remove them either), and that includes any GPS
location a camera or phone wrote into a photo. Versions before 1.5.0 removed
this metadata as a side effect, and with it the EXIF orientation, so some
photos could be shown sideways after optimization.

Only enabled JPEG, PNG, GIF, WebP, AVIF and TIFF files are processed, checked both on the stored
mimetype and on the file's actual bytes. Animated images (animated GIF, APNG,
animated WebP, animated AVIF) are left untouched, because re-encoding would keep only the
first frame, as are multi-page TIFF files. Aliases, and files that aliases point at, are also left
untouched, so those links are never turned into stale copies. Skipped files
are still recorded, so they are not re-examined on every run. Files over
100 MB are never selected: a file is read whole before its header is checked,
and a file that large is not an image under the 40-megapixel limit.

> **Warning:** optimization replaces the original file in every component
> (course files, forum posts, submissions, user files) and **keeps no
> backup**. Optimization is disabled by default, but authorized course managers
> can enable it for their courses. Allow this only once you accept that.
> Uninstalling the plugin does not restore the originals.

## Why the filename never changes

Many Moodle components (labels, pages, course summaries, forum posts, etc.)
embed images in rich-text HTML using a literal placeholder:

```html
<img src="@@PLUGINFILE@@/photo.png">
```

This is resolved to a real `pluginfile.php` URL **by exact filename** at
render time. If this plugin renamed `photo.png` to `photo.jpg` when
converting formats, that embedded reference would point at a file that no
longer exists, breaking the image everywhere it's displayed. So the
filename is always preserved, even when the format changes — the mimetype
is set explicitly to match the actual re-encoded content instead of being
inferred from the (now possibly mismatched) file extension. This means a
file might end up named `photo.png` while actually containing JPEG bytes;
browsers render `<img>` tags by sniffing content, not by trusting the
extension, so this has no visible effect, but it is worth knowing if you
inspect file storage directly or rely on the extension elsewhere.

## Settings

Site administration → Plugins → Admin tools → Image optimizer:

| Setting | Description | Default |
|---|---|---|
| Enable image optimization by default | Default activation for courses and files outside courses | Off |
| Enable course reports | Lets teachers view and download their course report | On |
| Allow course image optimization settings | Lets authorized users override activation and formats for their course | On |
| Minimum file size (KB) | Only images larger than this are processed | 500 |
| Default source formats | Default formats to examine; TIFF requires Imagick | JPEG, PNG, GIF, WebP, AVIF |
| Accept possible TIFF metadata loss | Allow TIFF optimization when metadata preservation cannot be verified | Off |
| Excluded components | Components whose images are never optimized, chosen from a searchable list | (none) |
| Accept metadata loss when using GD | Allow GD even though metadata may be lost | Off |
| Maximum width / height (px) | Images exceeding either dimension are resized down, preserving aspect ratio | 1920 / 1080 |
| Compression quality (1-100) | Used when re-encoding lossy formats (JPEG/WEBP/AVIF) | 80 |
| Target format | Keep original, or convert everything to JPEG, WEBP or AVIF (needs Imagick or GD with AVIF support) | Keep original |

## Course settings

Users with the `tool/imageoptimizer:manageoptout` capability (editing teachers
and managers by default) get an *Image optimization* entry in the course
menu. They can inherit the site activation default (shown in the form), enable or disable their
course independently, and either inherit the default source formats or choose
their own, including formats not enabled by default on the site, except TIFF:
a course can choose TIFF only when the site's default source formats include it,
because reading TIFF widens what ImageMagick parses on the server. Choosing no
formats prevents any image in that course from being selected. These choices
apply to the course and its activities; the site-wide safety checks and component
exclusions still apply. In particular, TIFF still requires Imagick, and possible
metadata loss requires administrator consent. Every change is logged in the
course log ("Course image optimization settings updated"), with the new
activation and formats.

Existing opt-outs remain in effect. Files already optimized are **not**
restored when a course is disabled. If the administrator disables "Allow course
image optimization settings", all course overrides are ignored and the site
defaults apply. This setting is enabled by default, so authorized course
managers can enable optimization even when the site default is off. Disable it
if that is not desired. To stop all image optimization, disable the scheduled
task or disable course overrides and set the site default to off.

To prevent editing teachers from changing course settings while retaining access
for managers, remove `tool/imageoptimizer:manageoptout` from the editing teacher
role. Check other assigned roles too: an allowed role may still grant the
capability. Removing the capability prevents further changes but does not clear
existing course choices. Disabling the site setting instead ignores all existing
choices, including opt-outs; they take effect again if it is re-enabled.

Course settings are included in course backups and restored by users with
`tool/imageoptimizer:manageoptout`. Importing activities does not copy format or
activation overrides, but continues to apply a source course's opt-out to the
target. A restore or import never enables an already opted-out target course.
Older backups and sites without this plugin remain compatible.

## Excluded components

Course settings only reach files that live in a course or its activities.
Some components keep images elsewhere, or need their originals untouched on
the whole site, for example:

- drag-and-drop questions (`qtype_ddmarker`, `qtype_ddimageortext`), whose drop
  zones are positioned in pixels of the background image, and whose question
  banks are shared beyond the course that holds them (on Moodle 5.0 and later
  every bank is a Question bank activity, some of them on the site's front page);
- certificate templates (`mod_customcert`, `tool_certificate`), whose
  backgrounds need print resolution;
- portfolios and other plugins keeping images in user contexts, where no
  course opt-out applies and the originals must stay as they were submitted.

"Excluded components" lists such components for the whole site. Their images
are never selected, in whatever context they are stored. The setting is a
searchable list of the site's components, so a component cannot be mistyped;
core subsystems are listed as "Moodle core" (for example `core_user` for
users' private files, which the file storage records as `user`;
`core_grades` also covers grade feedback files, stored as `grade`; and
`core_coursecat` covers category descriptions). A plugin's subplugins are
separate components: excluding `mod_assign` does not exclude
`assignsubmission_file`. A component that is chosen but whose code is missing
stays on the list, marked "not installed", so saving the settings page does
not drop it. Files optimized before a component was chosen are not restored;
removing a component from the list makes its images eligible again on the
next run.

## Optimization report

Administrators can view the **Image optimization report** under
Site administration → Reports or follow the link on the plugin settings page.
The report also links back to the settings page. It shows the number of tracked
files, how many were reduced in size, the total bytes saved, and a paged list
of every optimized file, sortable by space saved or date optimized (the indexed
columns: sorting a site-wide list on any other column would sort the whole table
at every page view). The course report's list sorts on every column.
Administrators can also see the last and next scheduled task runs and follow a
link to the task in Moodle's scheduled tasks list. The task can run without
optimizing images when optimization is disabled, and scheduled runs require
Moodle cron. The list can be downloaded as a CSV, with sizes in bytes and
processing dates in UTC. For each file, the report links to its Moodle context
when available, such as a course or activity; this is not necessarily the exact
location where the image appears. These figures cover files that are still
tracked: the scheduled task removes the records of deleted files, checking up to
20,000 records at each run, so on a very large site a record can outlive its
file for a few runs. Files examined but not reduced are excluded from the lists
and CSV; technical errors are logged by the scheduled task, not recorded in the
report.

The report is built to stay cheap on sites with hundreds of thousands of images.
The totals are cached; the scheduled task adjusts them
by what each run added or removed, and recounts the whole table only when
the cache is empty or a day old, so neither viewing the report nor a normal run
reads the whole tracking table. The page shows when the totals were last
updated. The totals include the average saving per optimized file, in bytes and
as a percentage of the original size; the percentage is not adjusted by
runs and is refreshed with each recount. The full list picks each page on the tracking table's indexes alone and
joins only that page's rows, and its links are built without a query per row.
The course report reads the course's contexts first and then only the tracking
rows in them.

Users with `tool/imageoptimizer:viewcoursereport` (editing and non-editing
teachers and managers by default) can view a report and download a CSV from the
course's **Image optimization** page, even when course opt-outs are disabled.
This capability only reads; changing the opt-out needs
`tool/imageoptimizer:manageoptout`. Administrators can disable the course report
and its CSV using **Enable course reports** in the plugin settings; it is
enabled by default.

The course report's totals count every tracked image of the course and its
activities. In its lists and its CSV, the name and location of a file are shown
only if the viewer can open that file in the course: activity files follow each
activity's own file-access rules (hidden activities, restrictions, the
activity's group checks), assignment submissions also respect separate groups,
and question images in a question bank need `moodle/question:viewall`
(question files of quiz attempts, such as essay attachments, are always
withheld). Other files are listed as
"A file you cannot open", with their sizes and date only. Access is checked
only for the rows shown on the page or written to the CSV. An activity plugin
whose file-access rules are looser than its own pages would let its file names
through, as it would in Moodle's own file pickers.

The report also indicates whether Imagick is available to the web server's PHP
process. The scheduled task may use a different PHP environment, so check that
environment separately. Imagick uses Lanczos resizing, which can improve image
quality, and may support WebP encoding when GD does not; results depend on the
installed libraries. When the target format is WebP and neither Imagick nor GD
with WebP is available to the web server, the report warns that the task may
not be able to write WebP.

## Requirements

- Moodle 5.0+ (`$plugin->requires = 2025041400`), supported up to 5.3
- PHP's GD extension (always available in a standard Moodle install)
- Imagick extension (optional, used automatically when present for better
  quality and broader format support; required for TIFF)

## Privacy

This plugin stores metadata about which files it has processed (file owner,
filename, path hash, original/optimized size, timestamp) in
`tool_imageoptimizer_files`. Each record stores the `userid` of the file's
owner, so GDPR export and delete requests reach it directly, even after the
file itself has been deleted. The scheduled task also removes records whose
file no longer exists. See `classes/privacy/provider.php`.

## Security notes

- All database queries use parameterised placeholders; none concatenate
  user-controlled input into SQL.
- Before decoding any image, the plugin checks the file's *declared*
  dimensions (via `getimagesizefromstring()`, which only parses the header)
  and skips anything over 40 megapixels. GD and Imagick both allocate
  memory proportional to declared pixel dimensions rather than file size on
  disk, so without this check a small, maliciously crafted file could
  trigger a decompression-bomb-style memory exhaustion on the cron process.
- TIFF is off by default. Enabling it lets ImageMagick's TIFF decoder read files that any user
  can upload, a complex format with a long history of decoder vulnerabilities, so keep
  ImageMagick up to date on a site that enables it. The same pixel, frame and resource limits
  apply before and while decoding.
- Only the enabled JPEG, PNG, GIF, WebP, AVIF and TIFF decoders are reached: the file's
  sniffed type must be on that allowlist, and with Imagick the decoder is
  pinned to that type before reading, so ImageMagick never picks a coder
  from the bytes alone. The plugin also sets Imagick resource limits (area,
  memory, disk, time) itself rather than relying on the server's
  `policy.xml`.

## Tests

```bash
php admin/tool/phpunit/cli/init.php   # first time only
vendor/bin/phpunit admin/tool/imageoptimizer/tests/
```

See `CHANGES.md` for version history.
