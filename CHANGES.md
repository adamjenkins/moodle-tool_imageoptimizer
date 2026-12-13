# Changes

## v1.3.0

- New setting "Excluded components": the administrator can keep the images of whole components
  out of optimization, wherever they are stored, for example drag-and-drop questions whose drop
  zones depend on the background image's size and whose question banks are shared beyond one
  course, or certificate templates that need print resolution.
  The components are chosen from a searchable list, so none can be mistyped. The list is empty
  by default, so nothing changes until components are chosen. Images optimized before a component
  was chosen are not restored.
  Thanks to jsAce7 for the feature and its tests (#3).
- Files over 100 MB are no longer selected. A huge file with an image name could exhaust the
  memory of every cron run and stop all optimization.
- Excluded components: grade feedback files and category descriptions can be excluded too
  ("Moodle core: grades" and "Moodle core: coursecat"); a chosen component whose code is
  missing stays chosen when the settings page is saved; component names are shown as text.
