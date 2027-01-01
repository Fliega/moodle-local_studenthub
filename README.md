<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="StudentHub. One Dashboard with three views. A student asks for more time on a lab report, the teacher finds the request above the grading queue and approves it, and the student sees the new date. The administrator sees logins, backup and cron."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_studenthub/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/DESIGN.md#where-the-numbers-come-from"><img src="docs/images/button-numbers.svg" width="272" alt="Where the numbers come from"></a>
<a href="docs/reference.md#configuration"><img src="docs/images/button-settings.svg" width="128" alt="All settings"></a>
</p>

StudentHub takes the place of the Moodle Dashboard. What you see on it depends on what you do in your courses, and somebody who
studies in one and teaches in another can switch between both. The names and figures in the drawing are an example.

| You are | You want to know | The hub shows |
|---|---|---|
| Student | Where was I? | the next open activity, deadlines, progress, the next live session |
| Teacher | What waits for me? | submissions of all courses in one queue, and who has not been here for a week |
| Administrator | Is the site well? | logins, course completion, updates, cron and backups, with export |

### "Can I have until Monday?"

Such a question often comes by email, and somebody has to type the answer into Moodle. Here the student asks at the deadline itself and
the teacher answers above the grading queue. An approved date is an ordinary extension of the assignment, so it stays valid if
you ever remove this plugin.

<details>
<summary><b>When a student cannot ask</b>: quizzes, group work, anonymous submissions</summary>

<br>

Requests are possible for assignments with a due date, until 14 days after it, for up to 60 days and three times for each
assignment. After a refusal the student cannot ask again. You can switch requests off for a course or for the site.

</details>

<details>
<summary><b>Who decides how the page looks</b></summary>

<br>

Administrators set a starting layout for each view, and can lock parts of it. Within that, people move and hide what they like;
the layout follows them to every device. There are starting layouts for universities, schools, companies and academies.

</details>

<details>
<summary><b>What to know before you install it</b>: it replaces the Dashboard at once</summary>

<br>

- To offer it next to the Dashboard instead, switch off *Replace the Dashboard*.
- Do not disable the Dashboard of Moodle, because the hub is opened through it.
- Quiz questions that need manual grading are not in the grading queue.
- "Time remaining" is an estimate from the number of open activities.
- The Moodle App is not supported.
- Answers by AI in the search are off by default. If switched on, the question and the titles of the results go to your AI provider.

</details>

**Install:** Moodle 5.0 to 5.3 with cron, not 4.5. Upload the ZIP under *Site administration > Plugins > Install plugins*, then open
*Status and rollout* in the settings of StudentHub to see what is missing on your site.

## Quality

<details>
<summary>Progress and open submissions compared with Moodle for 300 students: no difference. Not tried on Safari.</summary>

<br>

| What | How much (version 1.1.2; the rows marked * were measured with 1.1.0) |
|---|---|
| Unit tests | 62 tests with 452 checks, Moodle 5.3, PostgreSQL and MariaDB |
| Browser tests | 11 scenarios with 161 steps in Chrome on Moodle 5.3, with accessibility checks; in Firefox with version 1.1.1 |
| JavaScript tests | 36 tests, also with a server that refuses, hangs or has ended the login |
| Requests for more time * | 300 students in 24 courses, 135 open requests: list of a teacher in 0.05 seconds |
| Speed * | 0.1 to 0.25 seconds for the page, 0.4 to 0.5 seconds for the timeline of a student with 24 courses |
| Compared with Moodle (1.0.4) | progress and open submissions of 300 students in 22 courses each |
| Slow or broken connection * | server that refuses, answers with an error or not at all; answers seven seconds late (1.0.4) |

Not tested: Safari, notifications by email, search servers such as Solr, commercial AI providers, and live sessions other than
BigBlueButton. The [test plan](docs/TEST_PLAN.md) describes how to repeat the tests.

</details>

---

[Reference](docs/reference.md) | [Design notes](docs/DESIGN.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
