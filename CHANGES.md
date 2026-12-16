# Changes

## Unreleased

- Administrators can voluntarily re-run optimization on previously examined images, with confirmation and batch processing.
- The primary administrator receives an email summarizing the additional files reduced and space saved by each reoptimization pass.
- The site and course reports now show one sortable list instead of separate top-five lists.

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
