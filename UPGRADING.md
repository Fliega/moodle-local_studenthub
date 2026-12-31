# Upgrading

Notes for administrators and developers who move between versions of StudentHub.

## General procedure

1. Read the entries in [CHANGELOG.md](CHANGELOG.md) between the installed and the new version.
2. Back up the database and the Moodle data directory.
3. Replace the plugin folder with the new version. Do not copy it over the old folder, because removed files would stay.
4. Run *Site administration > Notifications*, or `php admin/cli/upgrade.php`.

Changes that need action, and changes to an API or the database, are listed here by version from now on. Earlier ones are
described in the changelog.

## 1.1.0

- The update creates the tables `local_studenthub_requests` and `local_studenthub_course` and the capability
  `local/studenthub:requestextension`, which roles based on the student archetype get.
- Requests for more time are on after the update. To start without them, switch off *Requests for more time* under
  *Site administration > Plugins > Local plugins > StudentHub*, or in the settings of single courses.
- The grading queue is shown to a teacher with an open request even if it is hidden in the personal layout.
