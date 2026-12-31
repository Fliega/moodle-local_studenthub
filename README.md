# StudentHub for Moodle

A local plugin that adds a start page with separate views for students, teachers and administrators. By default it
replaces the Moodle Dashboard.

[![CI](https://github.com/Fliega/moodle-local_studenthub/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_studenthub/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_studenthub?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_studenthub/releases)
![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Design notes](docs/DESIGN.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Student view with the activity to resume, course cards, learning momentum and timeline](docs/screenshots/student.png)

## Overview

The Moodle Dashboard consists of blocks that users arrange themselves. StudentHub provides a start page whose content
depends on the role: students see the activity to resume and their deadlines, teachers see submissions waiting for
grading and inactive students, and administrators see key figures and notices about the site.

The views follow from Moodle capabilities, for students and teachers in each course. The plugin works with themes based on
Boost, uses their colours and dark mode, and needs no changes to the theme. Personal layouts are stored as user
preferences.

## Features

### Views

- **Student:** next incomplete activity with progress and estimated remaining time, next live session, study streak,
  courses as cards, list or pathway, progress per subject, timeline, badges and study groups
- **Teacher:** grading queue across all courses, course cards with average progress and pending grades, engagement chart,
  messages to inactive students, and live sessions
- **Administrator:** active users, course completion, compliance rate of tagged courses, seat utilisation, daily logins,
  completion by cohort, notices about updates, cron and backups, and export as CSV, Excel or PDF
- A switcher for people with more than one view

### Requests for more time

- Students select *Ask for more time* at the deadline of an assignment in their timeline, choose a day and may add an
  explanation. The deadline then shows that the request is waiting, the new date, or that it was declined
- Teachers find the requests above the grading queue and approve them, choose another date or decline
- An approved date is stored as an extension of the assignment, the same one teachers can grant in Moodle, and stays valid
  when StudentHub is removed
- Both sides get a notification. The explanation is not part of it
- Can be switched off for the site or in the settings of a course

### Personal layout

- Show, hide and reorder widgets by drag and drop or with buttons
- Main and side column, two densities and up to four pinned shortcuts by default
- Changes are saved to the user profile and apply on every device

### Administration

- Blueprints per view with the default order, hidden widgets, locked widgets and widgets that are switched off
- Presets for universities, schools, corporate training and academies
- Rollout that replaces personal layouts with the current blueprint
- Status page that lists missing requirements

### Search

- Search dialog, also opened with Ctrl + K, based on Moodle global search when it is set up; otherwise a direct search in
  the user's courses, activities, forum discussions and events
- Permission checks on all results; administrators also find users, cohorts and settings
- Optional AI answers based on the titles of the results, off by default

## Screenshots

The images are mockups with example data. They show the layout of the views.

**Student view with the drawer for the personal layout**

![Student view with the open Customize hub drawer](docs/screenshots/student-customize.png)

**Teacher view**

![Teacher view with grading queue, course cards and engagement chart](docs/screenshots/teacher-full.png)

**Administrator view**

![Administrator view with key figures, charts and notices](docs/screenshots/admin-full.png)

**Dark mode**

![Student view in dark mode](docs/screenshots/student-dark.png)

## Compatibility

| | |
| --- | --- |
| Component | `local_studenthub` |
| Install path | `local/studenthub` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL |
| Release | 1.1.0 (stable) |
| Dependencies | None. Optional: global search, an AI provider, a conferencing activity |

Progress figures need completion tracking, study streaks and daily logins need the standard log, and the figures for
teachers and administrators need cron.

## Quality

Figures of version 1.1.0 on Moodle 5.0 and 5.3:

| What | How much |
| --- | --- |
| Unit tests | 48 tests with 357 checks, on PostgreSQL 17, MariaDB 11 and MySQL 8.4 |
| Browser tests | 9 scenarios with 118 steps in Chrome and Firefox, with accessibility checks |
| Requests for more time | 300 students in 24 courses, 135 open requests: list of a teacher in 0.05 seconds with 40 queries. Tried with a server that refuses, answers with an error or does not answer, and with two teachers at the same time |
| Trial with realistic data (1.0.4) | 300 students in 22 courses each: progress and open submissions compared with the figures of Moodle, no difference |
| Speed | 0.1 to 0.25 seconds for the page in each role, 0.4 to 0.5 seconds for the timeline of a student with 24 courses |
| Update | From 1.0.4 on the filled site: layouts and settings unchanged |
| Messages (1.0.4) | 102 inactive students reached in 5.6 seconds, each once, also when the button is pressed twice |
| Slow connection (1.0.4) | Answers delayed by up to seven seconds: last change stored, no old search results. One request without an answer: message after 20 seconds, later changes stored |

Global search with Solr or another search server, commercial AI providers, conferencing activities other than
BigBlueButton, Safari and the notifications by email were not tried. The figures do not replace a trial on your own site. The
[test plan](docs/TEST_PLAN.md) describes how to repeat the tests.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_studenthub/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `local/studenthub`
   (`public/local/studenthub` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Check the settings under *Site administration > Plugins > Local plugins > StudentHub*.
4. Open *Status and rollout* in the same place to see whether a requirement is missing.

The hub takes the place of the Dashboard directly after the installation. Keep the core Dashboard enabled, because the hub
is opened through it. To offer the hub in addition to the Dashboard, switch off *Replace the Dashboard*. StudentHub can
then be selected under *Site administration > Appearance > Navigation > Start page for users*.

When the plugin is uninstalled, personal layouts, start page choices that point to the hub and all settings are removed.

## Configuration

*Site administration > Plugins > Local plugins > StudentHub*

| Setting | Default | Purpose |
| --- | --- | --- |
| Replace the Dashboard | On | The hub takes the place of the Moodle Dashboard |
| Sector preset | University | Default blueprints for the type of institution |
| Default density | Airy | Spacing of the layout |
| Shortcuts per user | 4 | Number of shortcuts a user can pin in each view |
| Courses shown | 10 | Courses in the course widgets, most recently used first |
| Minutes per activity | 12 | Basis for the estimated remaining time |
| Live session activities | BigBlueButton, Zoom, Teams, Google Meet, Jitsi | Activity types whose events count as live sessions |
| Inactive after (days) | 7 | Period without access after which a student counts as inactive |
| Compliance course tag, compliance target | `compliance`, 90 % | Courses and target value for the compliance rate |
| Completion target | 75 % | Target value for course completion |
| Requests for more time | On | Students can ask for more time on an assignment |
| Keep requests (days) | 90 | Requests and explanations are deleted this long after their last change |
| Use global search | On | Use global search when it is set up |
| AI answers in search | Off | Short answers through the AI subsystem of Moodle |

Further settings cover the banner, seats, default shortcuts and the blueprint of each view.

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/studenthub:view` | System | Authenticated user | Open the hub |
| `local/studenthub:viewstudent` | Course | Student | Student view for the course |
| `local/studenthub:requestextension` | Activity | Student | Ask for more time on an assignment |
| `local/studenthub:viewteacher` | Course | Teacher, editing teacher | Teacher view for the course |
| `local/studenthub:viewadmin` | System | Manager | Administrator view |
| `local/studenthub:messageinactive` | Course | Teacher, editing teacher, manager | Send messages to inactive students |
| `local/studenthub:exportkpis` | System | Manager | Export the key figures |
| `local/studenthub:useai` | System | Authenticated user | Use AI answers when enabled |

To answer a request for more time, a teacher also needs `mod/assign:grantextension` in the assignment.

## Web services

The functions serve the hub page through AJAX and need a logged-in session. No external service or token is created.

| Function | Parameters | Returns |
| --- | --- | --- |
| `local_studenthub_save_layout` | `view`; optional `main`, `side`, `hidden`, `density`, `courseview`, `shortcuts` | The stored layout |
| `local_studenthub_reset_layout` | `view` | The layout of the blueprint |
| `local_studenthub_load_widget` | `view`, `name` | Template name and context as JSON |
| `local_studenthub_search` | `view`, `query` | Results with kind, title, detail and URL; the engine used |
| `local_studenthub_ask_ai` | `view`, `query` | `success` and `text` |
| `local_studenthub_message_inactive` | `courseid`, `message` | Number of messages sent |
| `local_studenthub_request_extension` | `cmid`, `date`; optional `reason` | A confirmation |
| `local_studenthub_withdraw_request` | `id` | A confirmation |
| `local_studenthub_decide_request` | `id`, `approve`; optional `date` | A confirmation |

In `save_layout`, parameters that are omitted or null keep their value. `message_inactive` also requires
`moodle/site:sendmessage` and `moodle/course:bulkmessaging`. Errors are standard Moodle exceptions, for example
`errorview` for a view the user does not have.

## Performance

Student data is cached per user and course figures per course. Both are updated after relevant events. Site figures and
engagement data are calculated by a scheduled task every 30 minutes, not during a page request. Charts and tabs load
after the page. [Design notes](docs/DESIGN.md) lists the source and the cache of each figure.

## Security and privacy

- The plugin stores one layout per view and the last view of each user as user preferences. The Privacy API exports them.
- Requests for more time are stored with the dates, the explanation, the answer and the teacher who answered. The
  explanation is shown only to teachers who can grant the extension. Requests are deleted 90 days after their last change,
  and with the assignment, the course or the account. The Privacy API exports and deletes them.
- In separate groups, teachers see and answer only requests of their own groups. All rights are checked again at the moment
  of the answer.
- Cached figures per user, course and site are kept for minutes to hours.
- In courses with separate groups, messages and the number of inactive students are limited to the teacher's own groups.
  The engagement chart shows percentages of all students, without names, and says so below the chart.
- When AI answers are enabled, the question and the titles of the user's results are sent to the AI provider configured
  in Moodle. Results that are people or cohorts, and excerpts of content, are not sent. Users have to accept the AI
  policy of the site first.
- Hub views, layout changes, requests for more time and their answers, rollouts, searches, AI requests, messages to inactive students, exports and the calculation
  of figures are logged as events. For searches, the number of results is logged, not the text.

## Known limitations

- The grading queue contains assignment submissions. Quiz questions that need manual grading are not included.
- The remaining time is an estimate based on the number of remaining activities, because Moodle stores no durations.
- Requests for more time are available for assignments with a due date, from the opening until 14 days after the deadline,
  for up to 60 days and three times per assignment. Assignments with anonymous or group submissions are left out, and so are
  quizzes. After a refusal the student cannot ask again, but the teacher can still grant an extension in the assignment.
- Requests are not part of course backups. Approved dates are, as part of the assignment.
- Live sessions come from calendar events of the configured activity types. External calendars are not queried.
- The switch for the personal layout is in the header of the hub, not in the navigation bar of the theme.
- The Moodle App is not supported.

## Roadmap

- Quiz questions with manual grading in the grading queue
- Report builder data source for the key figures of the administrator view
- Moodle App support
- Widgets for learning plans, competencies, certificates and course recommendations

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Tests and test data: [test plan](docs/TEST_PLAN.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
