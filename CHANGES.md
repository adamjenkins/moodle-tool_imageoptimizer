# Changes

## Unreleased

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
