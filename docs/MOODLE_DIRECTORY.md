# Listing for the Moodle Marketplace

## Name

StudentHub: dashboard for students, teachers and admins

## Short summary

Role-based Moodle dashboard and start page: students see deadlines and their next activity, teachers a grading queue, administrators site figures. Students can ask for more time on an assignment. For Moodle 5.0 to 5.3.

## Description

Monday, eight o'clock, three people log in. A student wants to know what is due this week. A lecturer wants to know how many reports are waiting. The administrator wants to know whether the backup ran on Sunday. All three get the same Dashboard, and all three click somewhere else first.

StudentHub replaces the Dashboard of Moodle with a page that fits the person. Students see their next activity and their deadlines. Teachers see the submissions of all their courses in one queue. Administrators see logins, course completion and notices about cron and backups. Somebody who teaches in one course and studies in another can switch.

**A deadline on Friday**

A student has a lab report due on Friday at 14:00 and was ill for three days. Until now that meant an email, and you had to find the course, the assignment and the right button.

With StudentHub the student clicks "Ask for more time" at the deadline itself, chooses Monday and writes a sentence about why. The request appears above your grading queue. You approve it, choose Sunday instead, or decline. If you approve, Moodle stores a normal extension of the assignment, the same one you could have given by hand. The student gets a message, and the timeline shows the new date.

This works for assignments with a due date, up to 14 days after it and for up to 60 days more. It does not work for quizzes, group submissions and anonymous submissions. After a "no" the student cannot ask again for this assignment, so perhaps talk to them first. If you do not want such requests, switch them off for your course, or an administrator can do it for the site.

**It takes over at once**

Try it on a test site before you install it on the real one. Right after the installation, everybody sees the hub in place of the Dashboard. If you would rather offer it as an extra page, switch off "Replace the Dashboard". In both cases leave the Dashboard of Moodle enabled, because the hub is opened through it.

**Who decides what is on the page?**

You both do. The administrator chooses a starting layout, for a university, a school, a company or an academy, and can fix the parts that must stay. Everything else people can move or hide, with the mouse or with buttons, and it looks the same on their next device.

**Small print about the figures**

- Essay questions in quizzes that wait for marking are not in the grading queue, only assignments.
- "Time remaining" is a rough guess: the number of open activities times 12 minutes. You can change the 12.
- Progress needs activity completion in the course.
- Live sessions come from the Moodle calendar, for example from BigBlueButton.
- The Moodle App does not show the hub.

I have compared progress and open submissions with Moodle itself for 300 students, and they were the same. Safari has not been tried, and email notifications have not either.

**What has to be there**

Moodle 5.0 or later and a running cron. StudentHub does not depend on another plugin; if BigBlueButton, global search or an AI provider are there, it uses them. After the installation, open Site administration > Plugins > Local plugins > StudentHub, choose a preset and look at "Status and rollout". It tells you what is missing on your site.

**Requests, reasons and privacy**

A reason such as an illness is sensitive. Only teachers who may grant the extension can read it, it is not in the notification, and it is deleted 90 days after the last change to the request. The Privacy API covers the requests and the personal layouts.

The search in the hub can give answers by AI. This is off. If you turn it on, the question and the titles of the search results go to the AI provider of your Moodle. Apart from that, no data leaves the site.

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
