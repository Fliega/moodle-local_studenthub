<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Changelog

## 1.0.3 (2026-12-25)

- Grading queue and course insights: teachers in courses with separate groups see only the numbers of their own groups. Before, the numbers of open submissions covered the whole course. People without an active enrolment are no longer counted.
- The timeline tab of learners loads again. It ended with an error message before.
- Names with characters such as `&` are shown correctly.
- Layout on phones: the search field, the tabs, the grading buttons and the table on the status page fit the screen.

## 1.0.2 (2026-12-23)

Security release.

- AI answers: only the question and the titles of courses, activities, discussions, events, settings and other content are sent to the AI provider. Excerpts of content and results that are people or cohorts are no longer sent. Users have to accept the AI usage policy of the site before their first question.
- Search and live sessions: dates set for one group are shown to its members and to people who can access all groups, grading dates to graders only.
- Search: discussions are found only by people who may view discussions in that forum.
- Messages to inactive students also need `moodle/course:bulkmessaging`, like messages from the participants page. In courses with separate groups they reach only the sender's own groups, and the number of inactive students shown follows the same rule. Students without an active enrolment are left out.

## 1.0.1 (2026-12-12)

- Supports Moodle 5.0 to 5.3 (before: 5.3 only).
- Replace the Dashboard (on by default): one Dashboard link in the navigation that opens the hub, and /my/ redirects to the hub.
- Course widgets show 10 courses by default (new setting "Courses shown"), with a link to all courses.
- Course images come from Moodle's course image cache; the deprecated get_course_pattern() is no longer used.
- Fixed "finally is not a function" when loading widgets: AJAX calls now return native promises.

## 1.0.0 (2026-12-12)

First release for Moodle 5.3 LTS: Student, Teacher and Admin views with twelve widgets, Customize Hub drawer with drag and drop, Admin blueprints with sector presets and rollout, search with Ctrl + K and optional AI answers, cached and cron-calculated figures, status page, events, privacy provider, PHPUnit and Behat tests.
