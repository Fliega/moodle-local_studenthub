<!-- Copyright 2026 Fliega (http://fliega.com). GNU GPL v3 or later. -->
# Design notes

## How a page is built

1. `index.php` checks the login and `local/studenthub:view`, resolves the view (requested, last used, or the first available) and logs `hub_viewed`.
2. `layout::effective()` combines the Admin blueprint of the view with the user's preference. Preferences are already in the session, so this costs no query.
3. Light widgets (hero, course grid, grading queue, course insights, KPIs, actions, notices, live sessions) render with the page from cached data. Charts and tabs load after the first paint through `local_studenthub_load_widget`, which renders the same Mustache template in the browser.
4. Hidden widgets are not rendered at all; showing one again loads it.

## Where the numbers come from

| Figure | Source | Cache |
|---|---|---|
| Course progress, next activity, resume target | Course modinfo and one completion query for all courses | Per user, 15 min, purged on completion, enrolment, course view |
| Study streak | Distinct days in the standard log over 60 days, in the time zone of the user | With the Student data |
| Grading queue | One grouped query over latest submitted attempts without a newer grade | Per course, 5 min, purged on submission and grading |
| Students, average progress, inactive students | Learner roles (`gradebookroles`), completion, `user_lastaccess` | Per course, 5 min |
| Engagement radar | Forum posts, quiz attempts, course access and on-time submissions (with extensions and overrides) of the last 30 days | Per course, written by cron |
| Admin KPIs, daily logins, cohort completion | Users, enrolments, course completions, login events, course tags | Site, written by cron |

## Timeline and requests for more time

`deadlines` reads the entries of the Moodle calendar. For an assignment with an extension the calendar holds the general due date and a second entry, so those assignments are taken from `assign_user_flags` instead and shown once. Overdue work is looked up in steps back to 14 days, because every entry costs about twenty queries of the assignment.

`extension_requests` holds all rules about who may ask and who may answer. There is one row per student and assignment in `local_studenthub_requests`. Locks keep two clicks or two teachers from storing two answers. The approved date is written with `assign::save_user_extension()`, so the assignment stays the only place where a deadline is decided. The grading queue widget reports open requests as urgent, and an urgent widget is shown even if the user has hidden it.

## Replacing the Dashboard

With "Replace the Dashboard" on, two hook callbacks make the hub the only Dashboard. The primary navigation hook removes the core Dashboard node and puts the hub, named "Dashboard", in its place. The `before_http_headers` hook redirects `/my/` to the hub before any output. The core Dashboard itself stays enabled, so existing links, the start page setting and `/my/indexsys.php` keep working.

## Views and capabilities

The Student view needs `viewstudent` in at least one enrolled course, the Teacher view `viewteacher`. Both are course-level capabilities, so a person who studies in one course and teaches in another gets both views and a switcher. Users without any view, for example without courses, get the Student view. The Admin view needs `viewadmin` in the system context.

## Layout storage

```json
{"force": 0, "main": ["student_hero", "course_grid"], "side": ["momentum", "student_tabs"],
 "hidden": ["student_tabs"], "density": "compact", "courseview": "pathway",
 "shortcuts": [{"label": "Bibliothek", "url": "/mod/url/view.php?id=12"}]}
```

`force` is the rollout counter of the view at the time of saving. When an Admin rolls out a blueprint the counter goes up, and older personal layouts are ignored from the next visit on.

## Mockups

The images show the layout with example data. They are not captures of a running site.

| | |
|---|---|
| Student view | ![Student](screenshots/student.png) |
| Teacher view with the drawer | ![Teacher](screenshots/teacher.png) |
| Admin view with the drawer | ![Admin](screenshots/admin.png) |
