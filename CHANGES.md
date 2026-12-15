# Changes

## Unreleased

- Suspend image optimization when Imagick is missing until an administrator explicitly accepts metadata loss with GD. Email the primary administrator once while action is needed, retrying failures.
- AVIF support: AVIF images are optimized, and AVIF can be chosen as the target format when Imagick or GD can write it (the report warns otherwise).
- EXIF, IPTC and XMP metadata, and the ICC profile, are now kept when images are re-optimized (GD keeps the EXIF of JPEGs).

## v1.4.0

- New optimization report for administrators (Reports > Image optimization report): files
  tracked, files reduced and space saved, the five largest savings, the five most recent
  optimizations, the full list of optimized files (sortable, paged) and a CSV download. It also
  says whether Imagick is available, and warns when WebP is chosen but the server cannot write it.
- New course report for teachers, on the course's Image optimization page: the same figures and
  lists for one course, with a CSV download. Administrators can switch course reports off.
  Non-editing teachers can read it too (new capability "View the course image optimization
  report"); only those who can manage the course's opt-out see the opt-out form.
- The course report names only files the viewer can open; other files are listed as "A file you
  cannot open", in the page and the CSV. Images in a question bank need the right to view all
  questions, and images of quiz attempts are never named. The totals count every image.
- Built for large sites: the site totals are kept up to date by the scheduled task instead of
  being recounted on each page view, the file lists load one page at a time, and the clean-up of
  records of deleted files works through the table in steps. Tested with 200,000 records.
  The upgrade adds a column and two indexes to the plugin's table.
  Thanks to Badatos (Olivier Bado-Faustin) for the optimization report (#4).
