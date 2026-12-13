# Changes

## Unreleased

- New setting "Excluded components": the administrator can keep the images of whole components
  out of optimization, wherever they are stored, for example drag-and-drop questions whose drop
  zones depend on the background image's size and which often live in question banks outside any
  course, or certificate templates that need print resolution.
  The components are chosen from a searchable list, so none can be mistyped. The list is empty
  by default, so nothing changes until components are chosen.

## v1.2.0

- Teachers can now opt their course out of image optimization (Course > Image optimization),
  for example a course about image formats whose original images must stay untouched. The
  files of an opted-out course and of its activities are left alone. The new capability
  `tool/imageoptimizer:manageoptout` (editing teachers and managers by default) controls who
  can do it, and the new setting "Allow courses to opt out" lets the administrator turn the
  feature off. The setting is on by default, so after upgrading any editing teacher can opt
  their course out. Nothing changes until one does.
  Thanks to Badatos (Olivier Bado-Faustin) for the feature, its tests and the CI updates (#2).
- The opt-out travels with the course: restoring a backup of an opted-out course, copying it,
  or importing its activities into another course opts the new or receiving course out too.
  A restore only ever turns the opt-out on. A backup made before this release, or on a site
  without this plugin, restores as before, and a site without this plugin ignores the opt-out
  in a backup. The opt-out is brought in only when the user running the restore or import
  may manage it in that course.
- The opt-out page is offered while optimization is still switched off, so a course can opt
  out before the first run. Changes of a course's opt-out are logged in the course log, and
  the new capability carries the data-loss risk flag.
- Fixed: images in a teacher's draft area (the temporary copies made while an edit form is
  open) are no longer optimized. Saving the form wrote the optimized copy back over the real
  file, which undid a course's opt-out and could leave a file labelled with its old type
  (for example a PNG name and type holding JPEG data). This also affected 1.1.5.
- Fixed: on a site without Imagick, whose GD cannot write WebP, the WebP target format left
  JPEG data labelled as WebP. Such files are now left unchanged.
- ImageMagick no longer gets a time limit, which older ImageMagick releases applied to the
  whole cron process, and the resource limits are put back after each image.
- The "Enable image optimization" setting now says that originals are replaced and no copy
  is kept.

## v1.1.5

- Animated images (animated GIF, animated PNG and animated WebP) are now left untouched.
  Before, optimizing them kept only the first frame, so the animation was lost.
- Only JPEG, PNG, GIF and WebP images are processed now, checked both on the file's recorded
  type and on its actual content. Other image formats (such as TIFF, BMP or SVG) are no longer
  touched.
- Aliases (files that link to another file), and files that aliases point at, are now left
  untouched, so those links keep working instead of becoming separate, stale copies.
- Safer image processing: when the Imagick extension is used, it reads each file only as the
  expected image format and works within memory, disk and time limits set by the plugin.
- Skipped files are still recorded, so they are not examined again on every run.
- The plugin now has an icon on the plugins overview page.
- README: the default for "Enable image optimization" is Off (it said On), the requirement is
  Moodle 5.0 or later (it said 4.5), and a warning now explains that optimized images replace
  the originals with no backup kept.
