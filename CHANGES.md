# Changes

## v1.8.0

- **Check after upgrading: courses can now switch optimization on.** The site's "Enable image
  optimization" becomes "Enable image optimization by default", and "Source formats" becomes "Default
  source formats". While "Allow course image optimization settings" (formerly "Allow courses to opt
  out", on by default) stays on, editing teachers and managers can switch optimization on for their
  course even when the site default is off. To keep every course off, turn that setting off or remove
  `tool/imageoptimizer:manageoptout` from the roles that should not have it.
- **Course settings.** Course > Image optimization now chooses whether the course's images are
  optimized (site default, yes or no) and, optionally, which source formats. A course can choose TIFF
  only when the site's default formats include it. Existing opt-outs stay in effect. Every change is
  logged in the course log, and the settings travel with course backups and restores. Thanks to
  Badatos (Olivier Bado-Faustin) for the feature (#8).
- **Report:** the site report shows each optimized file's Moodle path and, for files optimized from
  now on, where the original content was in the default file store, to help find it in a backup.
  Thanks to Badatos (Olivier Bado-Faustin) (#8).
