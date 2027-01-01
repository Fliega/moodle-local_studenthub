<!-- Copyright 2026 Fliega (http://fliega.com). GNU GPL v3 or later. -->
# Changelog

## 1.1.3 (2027-01-01)

- When two requests failed at the same moment because the login had ended, one of them still reported an ended login after somebody
  had logged in again.

## 1.1.2 (2027-01-01)

- Separate groups: a group that is only used for messages counted as a group of the course, and teachers saw people of other
  groups through it.
- Requests for more time: the date shown and checked is now the one of the student when a group or the student has an own
  deadline. A request whose deadline was removed meanwhile no longer shows a day in 1970.
- When the login ends, the page stays with everything typed and says what to do. After a new login in another tab, *Send*
  works again. Before, the login page opened and a message to students was lost.
- A server that does not answer no longer blocks the search, the widgets, messages and the reset.
- The search shows its results at once and no longer waits for the answer of the AI. The policy is asked only once.
- People who use two languages no longer get names of courses in the language of their last visit. Weekdays and cohorts in the
  site figures are in the language of the reader.
- Groups of courses a student has left are no longer listed.
- Results of the global search show texts such as "p<0.05" in full, without the marks of the search server.
- Names of cohorts are escaped in the HTML and PDF download of the site figures.
- Two quick clicks on *Decline* ask once.

## 1.1.1 (2026-12-31)

- The card *Continue where you left off* had its heading twice.

## 1.1.0 (2026-12-31)

- Requests for more time: students ask for a later date at the deadline of an assignment in the timeline, and teachers
  approve, change or decline it above the grading queue. An approved date is stored as an extension of the assignment.
  On by default, can be switched off for the site or for a course.
- Timeline: an assignment with an extension is shown once, with the extended date. Before, the original date was listed as
  overdue as well.
- Timeline: overdue work that can still be handed in stays for 14 days, up to three items. Before, it disappeared after
  one day.
- New capability `local/studenthub:requestextension` for students, two notifications, and a daily task that deletes old
  requests.
- New address of the author in all files: fliega.com.

## 1.0.4 (2026-12-26)

- Uninstalling works again. On current Moodle versions it stopped with a database error after the personal layouts had
  been removed, and the plugin stayed installed.
- Study streak: the days follow the time zone of the learner. Before, the zone of the site was used for everybody, and a
  streak could break in the weeks after the change to summer or winter time.
- Engagement chart: reports handed in within an extension, or before a later date for the student or the group, count as
  on time. Before, only the general due date was used.
- Course completion of the site: completions of people who have left a course are no longer counted. They could raise the
  rate up to 100 %.
- Daily logins: days follow the time zone of the site instead of UTC. On sites in Australia, for example, logins in the
  morning were shown for the day before.
- Search, messages to inactive students and shortcuts accept texts such as "p<0.05". Before, they ended with "Invalid
  parameter value detected".
- Inactive students: the total counts each student once. Before, somebody without a visit in three courses counted three
  times. The total and the numbers of the courses are counted at the same moment.
- Students no longer see an activity or a course that was hidden or restricted a moment ago. Before, its name and link
  could stay on the hub for up to 15 minutes.
- Messages to inactive students: when the session has ended, the browser asks before the typed text is lost.
- Slow connections: when widgets are moved or shortcuts removed in quick succession, the last change is stored. Before, an
  earlier one could win. A late answer to an earlier search no longer replaces the results of a later one. When the AI answer
  fails, the search results are still shown, with a plain message. Administrators also see the reason given by the provider.
- When the server does not answer within 20 seconds, a message says that a change to the layout may not have been saved, and
  later changes go on.
- The list of courses with inactive students has a fixed order, the course used last first.
- Engagement chart: teachers who are limited to their groups read below the chart that it covers all students of the course.
  Nothing said so before.
- Dark mode: the numbers of finished courses in the pathway are readable. In narrow windows the drawer is no longer cut off
  by the scrollbar.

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
