# Changelog

All notable changes to `tool_imageoptimizer` are documented here.

## [1.8.0] - 2026-12-18

### Added

- **Course settings** (Course > Image optimization): a course can use the site default, switch
  optimization on, or switch it off, and can choose its own source formats. It replaces the opt-out
  checkbox; existing opt-outs stay in effect. Thanks to Badatos (Olivier Bado-Faustin) for the
  feature (#8).
- Course backups carry the course's settings; a restore never switches an opted-out course back on
  (#8, Badatos).
- The site report shows each optimized file's Moodle path and, for files optimized from 1.8.0 on, the
  original content's path in the default `filedir`, to locate it in a backup. Two new tracking columns
  hold the original and optimized content hashes (#8, Badatos).

### Changed

- **The site settings are defaults, not limits.** "Enable image optimization by default" and "Default
  source formats" apply to files outside courses and to courses that keep the site default. While
  "Allow course image optimization settings" (formerly "Allow courses to opt out", on by default) is
  on, anyone with `tool/imageoptimizer:manageoptout` (editing teachers and managers by default) can
  switch optimization on for their course even when the site default is off (#8, Badatos).
- A course can choose TIFF only when the site's default source formats include it: reading TIFF
  widens what ImageMagick parses on the server, so it stays the administrator's choice.
- The course log event is now "Course image optimization settings updated" and records every change
  of a course's settings, including switching optimization on and changing formats, not only opt-outs.

### Fixed

- Course backups failed ("baseelementexisting") on sites where another plugin also stores a course
  element named `settings` (for example `local_gradeheatmap`): the new element is
  `imageoptimizer_settings`.
- A course restore no longer fails on a backup that holds a source format or activation value this
  version does not know; those values are dropped.
- With TIFF off, the scheduled task no longer asks Imagick for TIFF support on every run.

## [1.7.0] - 2026-12-17

### Added

- **Source formats** setting (checkbox list) chooses the formats the scheduled task processes. JPEG,
  PNG, GIF, WebP and AVIF stay enabled by default, so existing sites keep their behaviour. It applies to
  new files and to "Re-run image optimization". Thanks to Badatos (Olivier Bado-Faustin) for the
  feature (#7).
- **Optional TIFF support**, off by default (#7, Badatos). It needs Imagick with TIFF support; GD is
  never used for TIFF.
  - "Keep original" keeps TIFF as TIFF; with the JPEG target a TIFF becomes PNG (it may be transparent);
    TIFF to AVIF needs Imagick's AVIF encoder.
  - Multi-page TIFFs are never processed. A rotated TIFF is turned upright when converted, and left alone
    if it carries EXIF or XMP, which would rotate it a second time.
  - Metadata safeguard: a TIFF is replaced only when its metadata can be verified as kept, unless the new
    **Accept possible TIFF metadata loss** setting is ticked.
- The report says how many files each scheduled task run handles (200), so a large backlog is known to
  take several runs (#7, Badatos).
- The report shows the average saving per optimized file, in bytes and as a percentage of the original
  size. The percentage is refreshed when the cached totals are recounted (#7, Badatos).
- The scheduled task log summarizes each run: new and reoptimized files processed, files reduced and
  space saved (#7, Badatos).

### Changed

- Technical TIFF tags no longer count as metadata in the TIFF safeguard: the resolution, page number and
  position, the software that wrote the file, the palette and halftone tables, and sRGB's white point and
  primaries (which ImageMagick writes on every RGB TIFF). A plain scan can now
  be converted without accepting metadata loss; a description, artist, copyright, date, camera, colour,
  XMP, IPTC or ICC tag still needs that consent, and unknown tags or EXIF/GPS directories still leave the
  file untouched.
- The TIFF safeguard decides from the original's header before the image is decoded, instead of after
  decoding and encoding it, when the answer is already "leave it".
- The TIFF setting and the README's security notes say that enabling TIFF lets ImageMagick read TIFF
  files any user can upload.
- CI: two jobs (PHP 8.4, Moodle 5.2) run without Imagick, so the GD fallback is tested on every push; the
  GitHub runners' PHP has Imagick, so until now every job tested only the Imagick path.
- Tests: the Imagick side of 1.6.1's fix (transparency kept, JPEG flattened onto white) now has its own
  test; the 1.6.1 notes called it untested.

### Fixed

- The run summary counted only files that had no saving before, so a reoptimization pass that reduced
  files again reported "0 file(s) reduced". It now counts every file replaced in the run.
- The unit test for GIF transparency built its opaque GIF in a way that some GD builds flag as
  transparent, so it failed there; the GIF is now built without any transparent colour. Thanks to
  Badatos (#7).

## [1.6.1] - 2026-12-16

### Fixed

- GD wrote PNG output without its alpha channel (`imagesavealpha()` was never set), so the
  transparent pixels of a PNG became opaque black, with the default "Keep original" target as well
  as with JPEG. The result was usually smaller, so it was kept and the original was lost. PNG, WebP
  and AVIF output now keep the alpha channel.
- With the JPEG target, an image that may have transparent pixels (PNG with an alpha channel or a
  tRNS chunk, GIF with a transparent colour, WebP or AVIF with alpha, read from the header) is
  optimized as PNG instead.
- A JPEG written by GD or Imagick is flattened onto white instead of the colour under transparent
  pixels (black). The Imagick path is not tested here or in CI (no Imagick).

### Upgrade note

- Sites that optimized with GD (any site without Imagick before 1.5.0; since 1.5.0, only with
  "Accept metadata loss when using GD") may have transparent PNGs with a black background. The
  originals are not kept: restore them from a backup or upload them again.

## [1.6.0] - 2026-12-16

### Added

- A confirmation-protected manual reoptimization pass over previously examined files, processed in
  bounded batches alongside new uploads. Thanks to Badatos (Olivier Bado-Faustin) for the pull
  request (#6).
- By default the pass skips images that were already reduced and that the current settings would
  not change (within the maximum dimensions and in the target format), because each lossy
  re-encode lowers quality. A checkbox on the confirmation page re-encodes them as well.
- An administrator email summarizing each completed pass, sent by a Moodle ad hoc task that is
  retried when sending fails, and skipped without retries when the site sends no email or the
  primary administrator cannot receive it. Thanks to Badatos (Olivier Bado-Faustin) (#6).
- An unreadable pass state is treated as no pass: the scheduled task clears it and a new pass can
  be started.

### Changed

- Removed the duplicate top-five and recent lists from the site and course reports; the paged
  list remains sortable. Thanks to Badatos (Olivier Bado-Faustin) (#6).

## [1.5.0] - 2026-12-15

### Added

- Setting `allowmetadataloss` ("Accept metadata loss when using GD", default off). Without it and
  without Imagick in the cron PHP, `process_images` selects no files, sets `suspended`, and emails
  the primary administrator once (`imagickmissingnotified`; a failed send is retried next run).
  Thanks to Badatos (Olivier Bado-Faustin) for the AVIF support, the metadata preservation and the
  Imagick safeguard (#5).
- AVIF input and output (`image/avif`, `IMAGETYPE_AVIF`); animated AVIF (`avis` brand) is skipped;
  the AVIF target needs Imagick or GD's `imageavif()`, and GD is used for it only with consent.
  Site report warning `report:noavif`.
- Site report warning `report:suspended` while the task has suspended optimization.

### Changed

- Imagick keeps the EXIF, IPTC, XMP and ICC profiles across `stripImage()`; GD copies a JPEG's
  EXIF segment into the JPEG it writes. GPS tags are kept with the EXIF.
- Upgrade: sites without Imagick stop optimizing until Imagick is installed or
  `allowmetadataloss` is ticked.
- Settings page: "Enable course reports" sits under the master switch, "Allow courses to opt out"
  under Image selection.

### Fixed

- Photos could be shown sideways after optimization: the EXIF orientation was stripped and the
  pixels were not turned. Kept now with the EXIF, and when GD writes a JPEG as another format it
  applies the orientation to the pixels (`jpeg_orientation()`, `apply_orientation()`).
- The decompression-bomb guard let through headers that read as 0 x 0 (pixel product 0); they
  are now recorded and skipped before any decoder.

## [1.4.0] - 2026-12-15

### Added

- Site report `report.php` (Reports > Image optimization report) and course report on `course.php`:
  totals, the five largest savings, the five most recent optimizations, a CSV download, and the
  Imagick notice. Thanks to Badatos (Olivier Bado-Faustin) for the optimization report (#4).
- `\tool_imageoptimizer\output\files_table` (`table_sql`): the full list of optimized files, paged
  25 rows at a time. The site list sorts on space saved and date (the indexed columns); the course
  list sorts on every data column except the location.
- Capability `tool/imageoptimizer:viewcoursereport` (editing teacher, teacher, manager). The course
  page needs it or `tool/imageoptimizer:manageoptout`; the opt-out form needs the latter, the report
  the former.
- Column `savedbytes` on `tool_imageoptimizer_files`, backfilled by the upgrade, with indexes on
  `savedbytes` and `timeprocessed`.
- Cache `sitestats` (application): the site totals and short lists. `process_images` adjusts it
  after a run that added or purged records (`report::apply_delta()`), recounting at most once a
  day; the privacy provider invalidates it (`report::invalidate_site_stats()`, with a generation
  number so a rebuild that raced a deletion is not stored).
- Site report warning (`report:nowebp`) when the target format is WebP but the web server has
  neither Imagick nor GD's `imagewebp()`.

### Changed

- The orphaned-record purge checks 20,000 records per run from a saved position instead of
  anti-joining the whole table.
- The full list fetches one page of ids from the tracking table, then joins files, contexts and
  modules for those rows only. The course report selects the course's contexts by `path` once and
  filters by `contextid`.

### Fixed

- Course report: a file whose activity no longer exists made the page throw "Invalid course module
  ID". Test: `test_course_report_survives_a_file_of_a_missing_activity` (failed before the fix with
  that exception, run on 5.3.2).
- Course report: a file the viewer cannot open is shown as "A file you cannot open" in the page
  and the CSV, after a check of the file's own area (`file_browser`, the activity's
  visibility and separate groups for assignment submissions). Question-bank files need
  `moodle/question:viewall` in their bank; quiz attempt files are never named.

## [1.3.0] - 2026-12-14

### Added

- Setting `excludedcomponents` with `\tool_imageoptimizer\component_exclusion`: the scheduled task skips
  the files of the chosen components in every context. Core subsystems match with and without the
  `core_` prefix. The admin setting `\tool_imageoptimizer\admin\setting_excludedcomponents` is a
  searchable multi-select of the site's components (`core_admin\local\settings\autocomplete`),
  built when the setting is shown, saved or searched. Thanks to jsAce7 for the feature and its
  tests (#3).
- `component_exclusion::CORE_ALIASES` and the choice `core_coursecat`: `core_grades` also excludes
  files stored as `grade`, and category descriptions (`coursecat`) can be excluded.
- Tests: `tests/component_exclusion_test.php`, and in `tests/task/process_images_test.php` the task
  skipping excluded components in a user context.

### Fixed

- The task no longer selects files over `process_images::max_filesize()` (100 MB). A file is read
  whole before its header is checked and its stored mimetype comes from its name, so a huge file
  named `*.png` exhausted the cron process's memory on every run and stopped all optimization.
  Test: `test_execute_skips_files_over_the_size_limit` (failed before the fix: the file was
  processed).
- Component labels in the Excluded components setting are escaped (core prints the options as
  HTML). Test: `test_component_choice_labels_are_escaped` (failed before: raw markup).
- A chosen component whose code is missing stays a choice, marked "not installed", so saving
  the settings page no longer drops it silently. Test:
  `test_setting_keeps_saved_components_that_are_not_installed` (failed before: dropped).
  Grade and category files: `test_grade_and_category_files_can_be_excluded` (failed before: no
  `core_coursecat` choice).
- The setting's description names the subplugin caveat and that removing a component makes its
  images eligible again.

## [1.2.0] - 2026-12-12

### Added

- Per-course opt-out: `course.php` (Course > Image optimization), `\tool_imageoptimizer\course_optout`,
  the form `\tool_imageoptimizer\form\course_optout`, the course navigation entry in `lib.php`, the
  capability `tool/imageoptimizer:manageoptout` (editing teachers and managers), the setting
  `allowcourseoptout` (on by default), the table `tool_imageoptimizer_course`, and an observer that
  removes a deleted course's opt-out. The scheduled task skips the files of opted-out courses and
  their activities. Thanks to Badatos (Olivier Bado-Faustin) for the feature, its tests and the
  CI updates (#2).
- Backup and restore of the opt-out (`backup/moodle2/`): the flag is written to the course and
  to each activity of an opted-out course. Restoring, copying or importing opts the target course
  out, and never opts a course back in. Backups without the flag restore unchanged.
- Event `\tool_imageoptimizer\event\course_optout_updated`, triggered by
  `course_optout::set_opted_out()` when a course's opt-out actually changes.
- Tests: `tests/backup/course_optout_backup_test.php` (a restore into a new course, an import into
  an existing course, an import by a user without the capability, a course that is not opted out,
  a backup without the flag); in `tests/task/process_images_test.php` draft copies, GD without
  WebP, Imagick limits restored, the navigation link and the event; Behat
  `tests/behat/course_optout.feature` for the opt-out page.

### Changed

- GitHub Actions: `actions/checkout` and `actions/upload-artifact` v4 to v7 (#2, Badatos).
- Restore and import bring the opt-out in only when the restoring user holds
  `tool/imageoptimizer:manageoptout` in the target course.
- `course.php` never handles the form while opt-outs are disallowed (it showed "Changes saved"
  without saving), and the page and its navigation link are available while optimization is
  switched off.
- `tool/imageoptimizer:manageoptout` carries `RISK_DATALOSS`; `$plugin->version` 2026121201 so the
  capability definition is updated.
- `set_imagick_limits()` no longer sets `RESOURCETYPE_TIME` (older ImageMagick releases measured it
  across the process and ended it with a fatal error) and returns the previous limits, which
  `restore_imagick_limits()` puts back after each image.
- `settings:enabled_desc` warns that originals are replaced and no copy is kept.
- `.camp/listing.yml` describes the course opt-out.

### Fixed

- The task skips `user`/`draft` files. An optimized draft copy was saved back over the real file
  by `file_save_draft_area_files()`, which bypassed a course's opt-out and, because
  `stored_file::replace_file_with()` keeps the old mimetype, could store JPEG or WebP data under
  the old type. Present since before 1.2.0.
- `optimize_with_gd()` returns null when the WebP target is chosen and GD cannot write WebP,
  instead of writing JPEG bytes stored as `image/webp`.

## [1.1.5] - 2026-11-10

### Added

- `pix/icon.svg`, shown on the admin plugins overview.
- `process_images::is_multi_frame()`: detects animated GIF (more than one graphic control
  extension or image descriptor), APNG (`acTL` chunk) and animated WebP (`ANIM` chunk) from
  the raw bytes, with or without Imagick.
- `process_images::set_imagick_limits()`: sets Imagick area, width, height, memory, map, disk
  and time resource limits before decoding, skipping constants or limits the installed build
  lacks.
- Camp listing screenshot and caption (`.camp/screenshots/01-settings.png`).
- New tests in `tests/task/process_images_test.php` for each skip case.

### Changed

- The task selects only `image/jpeg`, `image/png`, `image/gif` and `image/webp`
  (`ALLOWED_MIMETYPES`, via `get_in_or_equal()`) instead of `image/%`, and the sniffed type
  from `getimagesizefromstring()` must be in `ALLOWED_IMAGETYPES` before anything is decoded.
- With Imagick, the decoder is pinned with `setFormat()` to the sniffed type, and the image is
  pinged first so multi-frame input is refused before a full decode.
- README: correct default (Off) for the enable setting, requirement Moodle 5.0+ (supported up
  to 5.3), a warning that originals are replaced without a backup, and the new format and
  decoder restrictions.

### Fixed

- Animated GIF/APNG/WebP files are recorded and left as they are, instead of being flattened to
  their first frame.
- Aliases (`referencefileid` set) are no longer selected, and files that aliases reference
  (`get_references_by_storedfile()`) are recorded and skipped, so replacement never detaches
  aliases into standalone copies.

### Security

- Only the JPEG, PNG, GIF and WebP decoders can be reached, whatever a file's stored mimetype
  claims, and ImageMagick's resource use is bounded by the plugin rather than by the server's
  `policy.xml`.

## [1.1.4] - 2026-10-04

### Added

- `.github/workflows/camp-release.yml`: tagged releases are published to the
  camp plugin registry.

### Changed

- CI tests `MOODLE_503_STABLE` (blocking rows: PHP 8.3-8.4, PostgreSQL 17,
  MariaDB 11.4) instead of the experimental moodle.git `main` rows, now that
  Moodle 5.3 is released.
- `composer.json`: `moodle/moodle` constraint is now `^5.0` (was `>=5.0 <5.4`),
  so later 5.x releases are not excluded.

### Fixed

- Privacy: the processed-file tracking table now stores the owner of
  each file (new `userid` column, filled in for existing rows on upgrade). The
  privacy provider finds a user's records through that column instead of a join
  to the core `files` table, so export and deletion requests still reach a
  record after its image has been deleted.
- Privacy: the data export now includes `pathnamehash`, which the
  privacy metadata declares.
- The scheduled task now removes tracking records whose file no longer
  exists (also on upgrade). Such a record kept the file name indefinitely and
  stopped a new file at the same path from being optimized.
- An optimized image no longer loses its owner, author, licence, source
  and creation time when its content is replaced.

## v1.1.3 (2026-10-03)

- Declare Moodle 5.3 support.

## v1.1.2 (2026-08-04)

- The full GPL-3.0 licence text is now included as `LICENSE` in the repository
  root. The plugin's licence is unchanged (GPL-3.0-or-later, as declared in
  `composer.json`); the file was simply missing.

## v1.1.1 (2026-07-13)

- Renamed: the plugin's frankenstyle component changed from `tool_imageoptimize`
  to **`tool_imageoptimizer`** (display name "Image optimizer"). The original
  name clashed with an unrelated plugin already published on moodle.org. No
  behavioural changes; the tracking table is now `tool_imageoptimizer_files`.

## v1.1.0 (2026-07-13)

Robustness and safety hardening following an external code review.

- Changed: image optimization is now **disabled by default**. The task
  rewrites images in place irreversibly, so a fresh install no longer starts
  altering site-wide content until an administrator consciously enables it.
  (Existing installs keep their current setting.)
- Fixed: a file whose optimization did not reduce its size — and a file that
  cannot be decoded (e.g. a decompression-bomb reject) — is now recorded in
  the tracking table. Previously such files had no tracking row and were
  re-selected, re-decoded and re-encoded on **every** run; because the batch
  is ordered by id and capped, a cluster of them could starve all other
  files from ever being processed.
- Fixed: potential data-loss window in the in-place swap. The original file
  is now restored from the in-memory bytes if creating the optimized
  replacement fails after the original was deleted, and a single file
  failing no longer aborts the rest of the batch.
- Fixed: under "keep original", GIF images are now re-encoded to PNG rather
  than JPEG, preserving transparency (a transparent GIF previously became a
  black-background JPEG).
- Changed: the ICC colour profile is now preserved when stripping metadata
  (Imagick path), so wide-gamut images no longer shift colour.
- Changed: administrator-configured quality and dimensions are clamped to
  sane ranges (quality 1–100, dimensions ≥ 1) before use.
- Changed: the selection query uses `$DB->sql_like()` for portability.
- Fixed: the `pathnamehash` column comment and its privacy-export
  description no longer mislabel it as a "content hash".
- Changed: `$plugin->requires` raised to Moodle 5.0 (matching the supported
  range) and maturity set to stable for the 1.x line.

## v1.0.0 (2026-06-24)

- Initial release.
- Scheduled task (`tool_imageoptimizer\task\process_images`, runs every 15
  minutes) finds image files in Moodle file storage above a configurable
  size threshold and resizes/recompresses them using Imagick (preferred,
  when installed) or GD (fallback).
- Admin settings: enable toggle, minimum size threshold (KB), max
  width/height, compression quality, and target format (keep original,
  convert to JPEG, or convert to WEBP).
- Tracking table (`tool_imageoptimizer_files`) records which files have been
  processed, to avoid reprocessing on subsequent task runs.
- Privacy provider with full export/delete/userlist support. The tracking
  table has no `userid` column of its own; ownership is resolved by joining
  against the core `{files}` table.
- Security hardening: a declared-dimension check (via `getimagesizefromstring()`)
  rejects images whose width × height exceeds 40 megapixels *before* any
  decode is attempted, to prevent a small file from triggering a
  decompression-bomb-style memory exhaustion in GD/Imagick.
- Fixed: optimized files always keep their original filename. Rich-text
  content (labels, pages, and other components with HTML fields) embeds
  `@@PLUGINFILE@@/<filename>` literally, resolved by exact filename at
  render time — renaming the underlying stored file orphans that reference
  and breaks the embedded image. The mimetype is set explicitly from the
  re-encoded content instead of being inferred from the (unchanged) file
  extension.
- Removed the `tool/imageoptimizer:manage` capability: it was declared but
  never enforced anywhere (admin settings are already gated by core's
  `moodle/site:config`), so keeping it implied access control that didn't
  actually exist.
