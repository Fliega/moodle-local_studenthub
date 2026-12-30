# Listing for the Moodle plugins directory

## Name

StudentHub: dashboard for students, teachers and admins

## Short summary

Role-based Moodle dashboard and start page: students see deadlines and their next activity, teachers a grading queue, administrators site figures. Widgets can be moved and hidden. For Moodle 5.0 to 5.3.

## Description

After login, a student wants to know what is due and where they stopped. A teacher wants to know what is waiting to be graded. Both get the same Dashboard with blocks, and many never change it. StudentHub gives each of them a page for their own work. Which view opens follows from the roles a person has in their courses, and people with several roles can switch.

### The student view

- Continue with the next incomplete activity, with progress and an estimate of the time left
- A timeline of deadlines, together with badges and study groups
- Courses as cards, as a list or as a pathway
- Progress by subject and a study streak
- The next live session from BigBlueButton, Zoom, Teams, Google Meet or Jitsi activities

### The teacher view

- Submissions that need grading, collected from all courses
- Average progress and pending grades for each course
- A chart of student engagement and the number of inactive students
- A message to all students who have not opened the course for a set number of days, seven by default

### The admin view

This page shows active users, course completion, compliance rates of tagged courses, daily logins and completion by cohort. It also has notices about updates, cron and backups. The figures can be exported in formats such as CSV, Excel or PDF.

### Layout: personal, within your limits

With Customize hub, users show, hide and move widgets, choose a compact or airy layout and pin shortcuts. Dragging is optional, as there are buttons too. Administrators define a blueprint for each view, lock widgets that must stay, and switch off those nobody should see. Presets exist for universities, schools, corporate training and academies.

### Access rights

- Students get the student view and teachers, with or without editing rights, the teacher view.
- Managers get the admin view and may export its figures.
- Sending messages to inactive students is allowed for teachers and managers, and can be removed per role.
- With separate groups, messages and the number of inactive students cover only the teacher's own groups. The engagement chart covers all students, without names, and says so.

### Privacy

StudentHub has no database tables. It saves the layout of each view and the last opened view as user preferences, which the Moodle Privacy API exports. Calculated figures are cached for minutes to hours. Without AI answers, nothing is sent to another server.

AI answers in the hub search are optional and off by default. They need a provider that an administrator has set up under Site administration > AI. When a user asks the AI and has accepted the AI policy of the site, the question and the titles of the search results are sent. People, cohorts and excerpts of content are left out.

### Switching over

1. Try the plugin on a test site first: it takes the place of the Dashboard immediately after installation.
2. Go to Site administration > Plugins > Local plugins > StudentHub, open General and choose a preset.
3. If you want to keep the Moodle Dashboard as the main page, switch off Replace the Dashboard. The hub is then an additional entry in the navigation.
4. Adapt the blueprints, then open Status and rollout to find missing requirements.

Do not disable the core Dashboard, because the hub is opened through it. The plugin works with themes based on Boost.

### Requirements and limits

- Progress needs activity completion, streaks and logins need the standard log, and the course and site figures need cron.
- The grading queue lists assignments. Essay questions in quizzes that wait for manual grading are not included.
- Moodle stores no durations, so the remaining time is based on a fixed number of minutes per activity.
- Live sessions come from the Moodle calendar. External calendars are not read.
- The Moodle App does not show the hub.

### How it was tested

Version 1.0.4 was checked with 34 unit tests, 7 browser scenarios in Chrome, and a site where 300 students had 22 courses each; the page needed 0.2 to 0.3 seconds for each role. Solr, commercial AI services, live session tools other than BigBlueButton and browsers other than Chrome were not part of these tests.

## Tags

dashboard, start page, student dashboard, teacher dashboard, grading queue, deadlines, widgets, site statistics

## Privacy field

The plugin has no database tables. It stores the layout of each view and the last opened view as user preferences, which the Privacy API exports. Calculated figures are cached for minutes to hours. Without AI answers nothing is sent to another server. AI answers in the search are off by default. If they are enabled and the user has accepted the AI policy of the site, the question and the titles of the search results are sent to the AI provider set up in Moodle. People, cohorts and excerpts of content are left out.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-local_studenthub
- Documentation: https://github.com/Fliega/moodle-local_studenthub#readme
- Issue tracker: https://github.com/Fliega/moodle-local_studenthub/issues
