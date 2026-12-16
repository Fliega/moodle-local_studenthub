<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Changes

## 1.0.1 (2026-12-12)

- Supports Moodle 5.0 to 5.3 (before: 5.3 only).
- Replace the Dashboard (on by default): one Dashboard link in the navigation that opens the hub, and /my/ redirects to the hub.
- Course widgets show 10 courses by default (new setting "Courses shown"), with a link to all courses.
- Course images come from Moodle's course image cache; the deprecated get_course_pattern() is no longer used.
- Fixed "finally is not a function" when loading widgets: AJAX calls now return native promises.

## 1.0.0 (2026-12-12)

First release for Moodle 5.3 LTS: Student, Teacher and Admin views with twelve widgets, Customize Hub drawer with drag and drop, Admin blueprints with sector presets and rollout, search with Ctrl + K and optional AI answers, cached and cron-calculated figures, status page, events, privacy provider, PHPUnit and Behat tests.
