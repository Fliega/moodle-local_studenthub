# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Browser: ______  Site: ______

Copy this file, fill in the line above and tick the boxes in the copy. The numbers of the cases never change.

## Setup

- Moodle 5.0 to 5.3 with developer debugging, PHP 8.2 or later, PostgreSQL or MariaDB
- The plugin in `local/studenthub` (`public/local/studenthub` from Moodle 5.1 on)
- Completion tracking and the standard log switched on
- Cron. By hand: `php admin/cli/scheduled_task.php --execute='\local_studenthub\task\aggregate_analytics'` and
  `php admin/cli/adhoc_task.php --execute`
- Settings of the plugin as after the installation. For TP-55 to TP-57 an AI provider that can generate text, and
  *AI answers in search* switched on

Never use a site with real people. The script below creates accounts, submissions and log entries.

## Test data

```bash
php public/local/studenthub/tests/real/seed.php --password='<a password for the test accounts>'
```

It takes about ten minutes and refuses to run without developer debugging. `--students=30 --courses=6` makes a small
site for the short round.

| What | Names and sizes |
| --- | --- |
| Courses | `HUB01` to `HUB24` in four categories, named "Is p<0.05 enough? 1", "Biology & Chemistry 6", "统计学 3" and so on |
| Students | `hub_s1` to `hub_s300`, each in 22 courses. `hub_s1` is called `<b>Ann</b> A & B`, `hub_s2` has an Arabic, `hub_s3` a Chinese name |
| Time zones | Student 1, 5, 9 ... in Auckland, student 3, 7, 11 ... in Los Angeles, the others in the zone of the site |
| Teachers | `hub_teacher` (editing), `hub_tutor` (non-editing, group A), `hub_nogroup` (non-editing, no group), in all courses |
| Others | `hub_manager` (manager of the site), `hub_outsider` (in no course) |
| Groups | A for even, B for odd students. `HUB02` has separate groups |
| Activities per course | Ten readings with manual completion (5 is a text area, 9 for group A only, 10 hidden), two reports, a quiz, a forum |
| Report 1 | Was due three days ago. Group B: twelve hours ago. Every tenth student: extension until tomorrow. Every eleventh: five days ago |
| Report 2 | Due six hours later in each course, so `HUB04` is due in one day |
| Compliance | `HUB01` and `HUB02` carry the tag `compliance` |
| Log | Student 4 was on the site on each of the last 12 days, the others on three of four days |

To start again, delete the four categories "Hub: ...", the two cohorts and the users `hub_*`.

## Automatic tests

| What | Command, from the Moodle root | Passed when |
| --- | --- | --- |
| Unit tests | `vendor/bin/phpunit --testsuite local_studenthub_testsuite` | no failure, nothing skipped |
| One test | `vendor/bin/phpunit --filter test_ontime_with_exceptions` | no failure |
| Browser | `php admin/tool/behat/cli/run.php --tags=@local_studenthub` | all scenarios pass |
| Code style | `moodle-plugin-ci phpcs --max-warnings 0` | no output |
| JavaScript, styles | `moodle-plugin-ci grunt --max-lint-warnings 0` | `amd/build` unchanged |

## Short round

About 15 minutes.

- [ ] TP-01 `hub_s4` logs in and selects *Dashboard*: the hub opens with the activity to resume, ten courses and the streak.
- [ ] TP-02 *Resume activity* opens the reading named above the button.
- [ ] TP-03 *List* and *Pathway* show the same ten courses as *Cards*. After a reload the last choice is still selected.
- [ ] TP-04 *Customize hub*: hide the timeline, move a widget with the arrow buttons, reload. Both changes are still there.
- [ ] TP-05 Pin the shortcut "My courses" with `/my/courses.php`. It opens the page. Remove it again.
- [ ] TP-06 Ctrl + K, search for "Biology": courses and activities of the student are found.
- [ ] TP-07 `hub_teacher`: the grading queue lists reports, the oldest date first. *Grade* opens the grader of that report.
- [ ] TP-08 `hub_teacher` opens *Message inactive students*, picks a course and sends a text. The number sent is shown.
- [ ] TP-09 `hub_manager`: key figures, daily logins and cohorts are shown after the task has run. The export opens in a spreadsheet.
- [ ] TP-10 `hub_s4` opens the hub with `?view=teacher`: the student view opens.
- [ ] TP-11 All three views at 390 pixels: nothing is wider than the page.
- [ ] TP-12 All three views in dark mode with *Pathway* selected: every text is readable, also the numbers in the circles.

## Students

- [ ] TP-15 **Progress.** The percentage of `HUB01` equals the one on *My courses*. (`test_student_data`)
- [ ] TP-16 **Hidden and restricted.** "Reading 10" is never offered, "Reading 9" to group A only. Hide the activity that the
  hub of `hub_s8` offers next, as a teacher: after a reload it is gone at once. (`test_hidden_activity_is_not_shown_from_cache`)
- [ ] TP-17 **After an activity.** Mark the reading as done and go back to the hub: the next one is offered.
- [ ] TP-18 **Order.** Open `HUB07`, then the hub: the course comes first.
- [ ] TP-19 **More courses.** The link below the cards says that there are 22 courses.
- [ ] TP-20 **Text area as next activity.** `Reading 5` has no page of its own; the button opens the course.
- [ ] TP-21 **Timeline.** `hub_s7` (group B) sees Report 1 as overdue since twelve hours, `hub_s2` (group A, three
  days) no longer. Report 2 of `HUB01` comes with the time in the zone of the student: compare `hub_s5` and `hub_s7`.
- [ ] TP-22 **Submitted.** Hand in Report 2 of `HUB01`: it leaves the timeline.
- [ ] TP-23 **Streak.** `hub_s4` has 12 days. The days follow the zone in the profile, also across the change to summer
  time. (`test_streak_and_clock_change`)
- [ ] TP-24 **Badges and groups.** An awarded badge and the groups of the student are listed with their courses.
- [ ] TP-25 **Hidden grade.** The hub never shows marks: grade a report, hide the grade, and look at all widgets.
- [ ] TP-26 **No course.** `hub_outsider` gets a page with a hint instead of courses, and no error.
- [ ] TP-27 **Suspended.** `hub_s300` is suspended in `HUB01`: the course is not offered.

## Teachers

- [ ] TP-30 **Numbers.** The number for Report 1 of `HUB01` equals "Needs grading" on the page of the assignment.
- [ ] TP-31 **After grading.** Grade one: the number goes down by one. (`test_grading_queue`)
- [ ] TP-32 **New version.** A student changes a graded report: it waits again.
- [ ] TP-33 **Separate groups.** `hub_tutor` sees only group A in `HUB02`, `hub_nogroup` nothing.
  (`test_grading_queue_separate_groups`)
- [ ] TP-54 **Chart and groups.** Below the chart, `hub_tutor` reads that it covers all students. `hub_teacher` has no such
  sentence. (`test_message_inactive_separate_groups`)
- [ ] TP-34 **In time.** Change the date of Report 1 for one group and run the task: "On time" in the chart follows. A
  report handed in within an extension is in time. (`test_ontime_with_exceptions`)
- [ ] TP-35 **Message.** A text with "p<0.05" & an umlaut arrives as typed. (`test_less_than_sign`)
- [ ] TP-36 **Who gets it.** Only students without a visit for seven days, not the suspended ones, and for `hub_tutor` in
  `HUB02` only group A. (`test_message_inactive_separate_groups`)
- [ ] TP-37 **Two roles.** Enrol `hub_tutor` as a student in another course: the switch between the views appears.
  (Behat: *a hybrid user can switch views*)
- [ ] TP-38 **Live sessions.** A BigBlueButton room that opens in two hours is listed for the teacher and for its students.
- [ ] TP-39 **Inactive students.** The number above *Message students* counts each person once, also with several courses.
  (`test_inactive_students_counted_once`)

## Administrators

- [ ] TP-40 **Completion.** Suspend a student who has finished a course: the rate counts neither the person nor the
  completion. (`test_completion_rate_without_former_students`)
- [ ] TP-41 **Compliance.** The rate covers `HUB01` and `HUB02` only.
- [ ] TP-42 **Daily logins.** Set the site to Sydney, log in at eight in the morning and run the task: the login counts for
  today. (`test_daily_logins_time_zone`)
- [ ] TP-43 **Export.** CSV, Excel and PDF hold the figures of the page. A cohort named `=1+1` stays a text.
- [ ] TP-44 **Blueprint.** Lock the timeline, hide the momentum widget, save, roll out: the next visit of `hub_s4` shows it.
  The locked widget has no switch. (`layout_test`)
- [ ] TP-45 **Preset.** Change the preset to *School*: labels and order follow for people without a personal layout.
- [ ] TP-46 **Broadcast.** A banner with "A & B" is shown once and correctly to everybody.
- [ ] TP-47 **Dashboard.** Switch off *Replace the Dashboard*: both links are there, and `/my/` stays the Dashboard.
- [ ] TP-48 **Switched off.** *Enable* off: no link in the navigation, `/my/` works, the task ends with a note.
- [ ] TP-49 **Uninstall.** It ends without an error, also when somebody has chosen the hub as start page. The site works
  afterwards, and `/my/` is the Dashboard again. (`test_uninstall`)

## Search

- [ ] TP-50 **Special characters.** "n<30" finds readings, "&" gives no error, 300 characters give no error.
- [ ] TP-51 **Only own courses.** `hub_outsider` finds nothing. Nobody finds "Reading 10" except teachers.
- [ ] TP-52 **People.** `hub_manager` finds "Student No 7" in the administrator view; `hub_teacher` never finds people.
- [ ] TP-53 **Global search.** The same with global search switched on.
- [ ] TP-55 **AI.** The policy of the site is asked for once, then an answer with [1], [2] stands above the results.
- [ ] TP-56 **Declined.** Results without an answer.
- [ ] TP-57 **Provider off.** The results are there, with a message instead of the answer. Only an administrator also sees
  the reason. (`test_ask_ai_needs_policy`)

## Refused access

- [ ] TP-60 A guest and somebody who is not logged in: the login page.
- [ ] TP-61 `export.php` and `status.php` as `hub_teacher`: refused.
- [ ] TP-62 The services `load_widget`, `search`, `save_layout` with a view the person does not have, an invented widget or
  course number: a message, nothing is changed.
- [ ] TP-63 `message_inactive` as a student: refused.
- [ ] TP-64 A shortcut to another site, `//example.com` or `javascript:`: refused. (`layout_test`)

## Failures

- [ ] TP-70 **Slow server.** Delay all answers by six seconds and press the button to pin twice: one
  shortcut and one request. Remove two shortcuts one after the other: the first does not come back.
- [ ] TP-71 **Two searches.** Search "Biology" with a delay of seven seconds, then "n<30" with one second: the second
  result stays.
- [ ] TP-76 **Quick moves.** With slow answers press an arrow in the drawer three times. After a reload the widget is where it
  was last.
- [ ] TP-72 **Ended session.** Log out in a second tab, then move a widget: the login page or a message, no endless wait.
- [ ] TP-77 **No answer.** Let the first request that saves the layout hang and pin a shortcut meanwhile. The button is
  locked, after 20 seconds a message appears, and the shortcut is stored. The same on the oldest supported Moodle after
  staying on the page in TP-78.
- [ ] TP-78 **Typed message.** Type into the message to inactive students, log out in a second tab and select *Send*: the
  browser asks before it opens the login page. Without typing, or after sending, it does not ask.
- [ ] TP-73 **Two tabs.** Change the order in both: the last change counts, and no widget is lost or doubled.
- [ ] TP-74 **Deleted course.** Delete `HUB24` while its figures wait for the task: the task ends without an error.
- [ ] TP-75 **Tasks alone.** Run both tasks from the command line, each in its own process.

## Real test

A trial with the full test data, about two hours.

1. Create the test data and run the scheduled task. Note the time.
2. Compare for all students the percentage of each course with the one Moodle calculates
   (`\core_completion\progress::get_course_progress_percentage()`), and for all reports the number in the queue with
   `assign::count_submissions_need_grading()`. No difference is allowed. Courses that Moodle counts as completed show 100%
   there, while the hub shows the share of the activities.
3. Open the three views as `hub_s4`, `hub_teacher`, `hub_tutor`, `hub_nogroup` and `hub_manager`. Note time and queries.
4. Work through the cases of students and teachers in Chrome and Firefox.
5. Repeat TP-11 and TP-12 at 768, 1366 and 1920 pixels.
6. Update a site from the version before: layouts, shortcuts and settings are unchanged.

Figures of version 1.0.4 on Moodle 5.3 with PostgreSQL, one laptop, December 2026:

| What | Measured | Limit |
| --- | --- | --- |
| Test data for 300 students and 24 courses | 10 minutes | 20 minutes |
| Progress of 300 students in 6,480 courses against Moodle | no difference | no difference |
| 48 reports against `count_submissions_need_grading()`, 2,680 submissions waiting | no difference | no difference |
| Data of one student without cache | 0.06 seconds on average, 0.5 at most, 133 queries | 1 second |
| Cached data of one student, 24 courses with a group restriction each, asked by three widgets | 77 queries, 22 ms | 100 queries |
| Grading queue of 24 courses without cache | 1.2 seconds, 242 queries | 3 seconds |
| Hub page, all roles | 0.2 to 0.3 seconds | 1 second |
| Scheduled task, 51 courses | 0.7 seconds | 60 seconds |
| Message to 102 inactive students | 5.6 seconds, 102 messages | 30 seconds |
| AI answer with a local model (7B) | 6.6 seconds | 60 seconds |

## Tracing a bug

- Old figures: student data is kept for up to 15 minutes unless something in one of the courses changes, course figures for five, the chart and the key figures until the
  next run of the task. *Purge all caches* shows whether the cache is the cause.
- Missing figures for administrators or an empty chart: *Site administration > Plugins > Local plugins > StudentHub >
  Status and rollout* names what is missing; then look at *Tasks > Task logs* for `aggregate_analytics`.
- A widget with an error message: the browser console shows the message of the server, `load_widget` in the network tab its
  answer.
- No streak: the standard log is off or keeps less than 60 days.
- Somebody lacks a view: check `local/studenthub:viewstudent` or `viewteacher` in one of the courses of the person.
- Personal layouts are in `user_preferences` with names starting with `local_studenthub_layout_`.

A bug report needs the version of plugin, Moodle, database and browser, the role, the view, the steps, the message with
debugging switched on and, for layouts, a screenshot.
