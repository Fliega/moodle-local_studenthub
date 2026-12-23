<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# StudentHub

A role-aware start page for Moodle 5.0 to 5.3: one hub for Students, Teachers and Admins, customizable by every user. It can replace the Dashboard.

![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
[![Moodle Plugin CI](https://github.com/Fliega/moodle-local_studenthub/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-local_studenthub/actions/workflows/ci.yml)
![License GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue)

The Moodle Dashboard is a page of blocks that every user has to arrange themselves. `local_studenthub` adds a hub page that already knows what each person needs: Students see the activity to resume and their deadlines, Teachers see what waits for grading and who went quiet, Admins see the health of the site. It works with any Boost-based theme, follows the theme's colours (and Boost's dark mode on Moodle 5.3), and needs no change to the theme.

It is built for universities, schools, corporate training and academies, and for sites where thousands of people open the start page at the same minute.

## Features

- **One Dashboard.** By default the hub replaces the Moodle Dashboard: the navigation shows a single Dashboard link that opens the hub, and anyone who opens /my/ lands on the hub. Switch it off to offer the hub next to the Dashboard.
- **Three views, strictly gated.** Student, Teacher and Admin views come from capabilities, per course for Students and Teachers. Somebody who only studies never sees a teacher widget or a view switcher; people who both teach and study get a switcher.
- **Student view.** "Continue where you left off" with the next incomplete activity, progress and remaining time, the next live session with a countdown, study streak; courses as cards, a list or a pathway; progress per subject as a radar; timeline, badges and study groups in one tabbed card.
- **Teacher view.** One grading queue across all courses with "Grade now" links; course cards with students, average progress and pending grades; engagement radar (completion, forums, quizzes, attendance, on-time submissions) with the number of inactive students and a "Message students" action, limited to the teacher's own groups in courses with separate groups; running and upcoming live sessions.
- **Admin view.** Active users with weekly change, overall completion, compliance rate of tagged courses and seat utilisation; daily active users and cohort completion; quick administration actions with CSV, Excel or PDF export of the figures; notices for updates, cron, backups, maintenance mode and the hub banner.
- **Customize Hub.** A drawer to show and hide widgets, reorder them by drag and drop or with buttons, move them between the main and side column, switch between airy and compact, pin up to four shortcuts, and reset. Every change is saved to the user's profile at once and follows them to every device.
- **Admin blueprints.** Per view, Admins set the default order, the column, widgets hidden at first, locked widgets nobody can hide, and widgets switched off for everybody. Sector presets (university, school, corporate training, academy) give a starting point. Changing a blueprint keeps personal layouts; a rollout replaces them.
- **Search with Ctrl + K.** Uses Moodle global search when it is set up; otherwise it searches the user's own courses, activities, forum discussions and events directly, with every permission check. Admins also find users, cohorts and settings.
- **Optional AI answers.** When an Admin enables it and a core AI provider is configured, an "Ask AI" switch adds a short answer grounded only in the titles of results the user may see, once the user has accepted the AI usage policy of the site.
- **Fast under load.** No plugin tables. Layouts live in user preferences, which Moodle loads at login. Student data is cached per user and purged by events; course figures are shared by all teachers of a course; site KPIs and engagement figures are calculated by cron, never during a page request. Heavy widgets load after the first paint.

## Use cases

- A university makes the hub the start page: 9,000 students land on their next activity instead of a list of 30 course tiles.
- A teacher with three courses grades everything from one queue and writes to the four students who have not opened the course for a week.
- A corporate academy locks the compliance KPIs and the alerts for its admins and uses the compact density everywhere.
- A school hides the momentum radar for younger learners with the school preset.

## Screenshots

Student view with the Customize Hub drawer:

![Student view with the customize drawer](docs/screenshots/student-customize.png)

Teacher view:

![Teacher view](docs/screenshots/teacher-full.png)

Admin view:

![Admin view](docs/screenshots/admin-full.png)

Dark mode follows the theme:

![Student view in dark mode](docs/screenshots/student-dark.png)

More views and the design notes are in [docs/DESIGN.md](docs/DESIGN.md).

## Requirements

- Moodle 5.0, 5.1, 5.2 or 5.3 (`$plugin->requires = 2025041400`), with the PHP version that Moodle release requires (8.2 or later; 8.3 or later from 5.2).
- PostgreSQL, MariaDB, MySQL or SQL Server, as your Moodle release supports them.
- Completion tracking for progress figures, the standard log for study streaks and daily logins, cron for the Admin and Teacher figures. The status page tells you what is missing.
- Optional: Moodle global search, a core AI provider for AI answers, BigBlueButton or another conferencing activity for live sessions.

## Installation

1. Copy the plugin to `local/studenthub` (Moodle 5.0) or `public/local/studenthub` (Moodle 5.1 and later).
2. Run `php admin/cli/upgrade.php` or visit Site administration > Notifications.
3. Open Site administration > Plugins > Local plugins > StudentHub and go through General, Blueprints and shortcuts, Widget data and Search.
4. With "Replace the Dashboard" on (the default), keep the core Dashboard switched on: the hub takes its place, and a start page of "Dashboard" opens the hub. With it off, you can choose StudentHub itself under Site administration > Appearance > Navigation > Start page for users.
5. Check Site administration > Plugins > Local plugins > StudentHub > Status and rollout.

### Uninstalling

Site administration > Plugins > Plugins overview > Uninstall. Personal layouts, the start page choice pointing at the hub and all settings are removed. The plugin keeps no tables and no files.

## Capabilities

| Capability | Context | Default | Allows |
|---|---|---|---|
| `local/studenthub:view` | System | Authenticated user | Open the hub |
| `local/studenthub:viewstudent` | Course | Student | Student view for this course |
| `local/studenthub:viewteacher` | Course | Teacher, editing teacher | Teacher view for this course |
| `local/studenthub:viewadmin` | System | Manager | Admin view |
| `local/studenthub:messageinactive` | Course | Teacher, editing teacher, manager | Message inactive students |
| `local/studenthub:exportkpis` | System | Manager | Export the KPIs |
| `local/studenthub:useai` | System | Authenticated user | Use AI answers when enabled |

## Web services

AJAX functions for the hub page only; they need a logged-in session, so no external service or token is created.

| Function | Parameters | Returns |
|---|---|---|
| `local_studenthub_save_layout` | `view`; optional `main`, `side`, `hidden`, `density`, `courseview`, `shortcuts` (null keeps the value) | The stored layout |
| `local_studenthub_reset_layout` | `view` | The blueprint layout |
| `local_studenthub_load_widget` | `view`, `name` | Template name and context as JSON |
| `local_studenthub_search` | `view`, `query` | Results with kind, title, detail and URL; the engine used |
| `local_studenthub_ask_ai` | `view`, `query` | `success` and `text` |
| `local_studenthub_message_inactive` | `courseid`, `message` | Number of messages sent; also needs `moodle/site:sendmessage` and `moodle/course:bulkmessaging` |

Example: `local_studenthub_save_layout` with `{"view": "student", "density": "compact"}` returns the full layout with only the density changed. Errors are standard Moodle exceptions, for example `errorview` for a view the user does not have.

## Privacy

- Stored: one layout per view and the last view, as user preferences; both are exported by the privacy provider and removed with the user.
- Cached for minutes to hours: aggregated figures per user, course and site.
- AI answers, when enabled, send the question and the titles of the user's own results to the site's AI provider through core AI, which records the request. Results that are people or cohorts, and excerpts of content, are not sent. Users accept the AI usage policy of the site before their first question.
- Events are logged for hub views, saved and reset layouts, rollouts, searches (the number of results, not the text), AI requests, messages to inactive students, KPI exports and the aggregation task.

## Known limitations

- The grading queue counts assignment submissions. Quiz essays waiting for manual grading are not included yet.
- Remaining time is an estimate: remaining activities times a configurable number of minutes, because Moodle does not store activity durations.
- The course widgets show the 10 most recently used courses by default (setting "Courses shown"), with a link to the full list on My courses.
- The Customize Hub switch sits in the hub header, not in the theme's navbar, so the plugin stays independent of the theme.
- Live sessions are taken from calendar events of the configured activity types; external calendars are not queried.

## Roadmap

- Quiz manual grading in the queue.
- Report builder data source for the Admin KPIs.
- Moodle App support.
- More widgets: learning plans and competencies, certificates, course recommendations.

## Contributing

Issues and pull requests are welcome. Please run `moodle-plugin-ci` (phpcs, phpdoc, PHPUnit, Behat, grunt) before opening a pull request.

## License

GNU GPL v3 or later. © 2026 [Fliega](https://github.com/Fliega).

Use at your own risk.
