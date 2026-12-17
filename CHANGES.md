# Changes

## v1.7.0

- **Choose the source formats.** A new "Source formats" setting chooses which image formats are
  optimized. JPEG, PNG, GIF, WebP and AVIF stay on by default. Thanks to Badatos (Olivier
  Bado-Faustin) for this and the TIFF support (#7).
- **Optional TIFF support** (off by default; needs Imagick with TIFF support). Multi-page TIFFs are
  never touched. A TIFF is only replaced when its metadata (description, artist, copyright, date,
  camera and colour information) is kept, unless "Accept possible TIFF metadata loss" is ticked.
  Technical tags such as the resolution do not count, so plain scans can be converted to another
  format. Enabling TIFF lets ImageMagick read TIFF files that any user can upload: keep it up to date.
- **Report:** the average saving per optimized file, and how many files each task run handles.
- **Task log:** a summary of each run. A re-run that shrinks files again now counts them correctly.

## v1.6.1

- **Fixed: transparent images turned black.** When images were processed with GD (the fallback
  used when the PHP Imagick extension is missing), the transparent parts of PNG images became
  opaque black, with the default "Keep original" target and with the JPEG target. Transparency
  is now kept in PNG, WebP and AVIF output, and with the JPEG target an image that may be
  transparent is optimized as PNG instead (a JPEG cannot be transparent). Any JPEG written is
  flattened onto white, with GD or Imagick.
- **Check your site if it ran without Imagick.** Before 1.5.0, GD was used automatically on
  servers without Imagick; since 1.5.0, only when "Accept metadata loss when using GD" is ticked.
  On such sites, transparent PNG images (logos, diagrams, cut-out photos) optimized earlier may
  show a black background. The originals are not kept, so restore those images from a backup or
  upload them again. The optimization report lists every file that was changed.

## v1.6.0

- **Re-run image optimization**, on the report and settings pages: after a settings change,
  the scheduled task re-examines the images it has already seen, in batches alongside new
  uploads. Images already reduced are re-encoded only when the new settings would change them
  (size or format), since every re-encode lowers quality; a checkbox on the confirmation page
  re-encodes them anyway. The primary administrator is emailed a summary when the pass finishes.
  Thanks to Badatos (Olivier Bado-Faustin) for the feature (#6).
- The site and course reports no longer show the "top five" and "recent" lists: every optimized
  file is in the sortable list below them. Thanks to Badatos (Olivier Bado-Faustin) (#6).

## v1.5.0

- **Check this before upgrading if your server has no PHP Imagick extension.** GD, the fallback,
  can lose image metadata, so optimization now stops when the scheduled task finds no Imagick,
  until an administrator installs Imagick or ticks "Accept metadata loss when using GD" (Site
  administration > Plugins > Admin tools > Image optimizer). The primary administrator is emailed
  once, and the optimization report shows a warning while optimization is suspended.
- AVIF support: AVIF images are optimized (animated ones are left alone), and AVIF can be chosen
  as the target format when Imagick or GD can write it. The report warns when neither can.
- The EXIF, IPTC and XMP metadata and the colour profile are now kept when an image is
  re-optimized; GD keeps the EXIF of JPEGs. This fixes photos that could be shown sideways after
  optimization, because the orientation was removed with the metadata. GPS locations in photos are
  kept too, as uploaded.
- When GD converts a JPEG to another format, it turns the pixels by the photo's EXIF orientation.
- An image whose header gives no width or height is no longer decoded.
- Thanks to Badatos (Olivier Bado-Faustin) for the AVIF support, the metadata preservation and
  the Imagick safeguard (#5).
