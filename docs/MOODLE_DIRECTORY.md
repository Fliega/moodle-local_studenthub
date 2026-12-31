# Listing for the Moodle Marketplace

## Name

StudentHub: dashboard for students, teachers and admins

## Short summary

Role-based Moodle dashboard and start page: students see deadlines and their next activity, teachers a grading queue, administrators site figures. Students can ask for more time on an assignment. For Moodle 5.0 to 5.3.

## Description

`Local plugin` `local/studenthub`

Students, teachers and administrators each get a start page that fits them. StudentHub takes the place of the Moodle Dashboard, or you offer it as an extra page. It needs no other plugin.

**Highlights**

- **For students**: the next activity, all deadlines, courses with progress, and badges
- **Ask for more time**: a request at the deadline itself; the teacher approves, picks another day or declines
- **For teachers**: one list of submissions to grade from all courses
- **Quiet students**: who has not been there for a while, with a message to send
- **For administrators**: active users, course completion, and notices about cron and backups
- **Several roles**: switch the view if you teach in one course and study in another
- **Own layout**: move or hide parts; administrators can fix what must stay
- **Works with**: BigBlueButton sessions and an AI provider, if your site has them. Neither is needed

*Limits: Extensions are not possible for quizzes, group work or anonymous submissions. Not shown in the Moodle app. Not yet tried in Safari.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. StudentHub. One Dashboard with three views. A student asks for more time on a lab report, the teacher finds the request above the grading queue and approves it, and the student sees the new date. The administrator sees logins, backup and cron.
2. Start page of a student. The next activity, a lab report, is on top with a button to continue. Below are the courses with their progress, and on the right a timeline of the next deadlines.
3. Timeline of a student with the request form open below a lab report that is due on 4 January. A new date is chosen, a short reason is written, and the button Send is below.
4. Start page of a teacher. Two students ask for more time, each with buttons to approve, choose another date or decline. Below, 26 submissions from three courses wait for grading.
5. Panel with the title Customize hub next to the page of a student. Each part has arrows to move it and a switch to hide it. The first part is locked by the administrator.
6. Start page of an administrator with active users, course completion and compliance, a chart of the last seven days, completion by cohort, and notices about cron and course backups.

## Tags

dashboard, start page, student dashboard, teacher dashboard, grading queue, deadlines, widgets, site statistics

## Privacy field

The plugin stores the layout of each view and the last opened view as user preferences. Requests for more time are stored in a table of the plugin with the dates, the explanation of the student, the answer and the teacher who answered. They are deleted 90 days after the last change (adjustable). The Privacy API exports both and deletes the requests. Calculated figures are cached for minutes to hours. Without AI answers nothing is sent to another server. AI answers in the search are off by default. If they are enabled and the user has accepted the AI policy of the site, the question and the titles of the search results are sent to the AI provider set up in Moodle. People, cohorts and excerpts of content are left out.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-local_studenthub
- Documentation: https://github.com/Fliega/moodle-local_studenthub#readme
- Issue tracker: https://github.com/Fliega/moodle-local_studenthub/issues
