<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Creates the courses and the people of the test plan (docs/TEST_PLAN.md). For test sites only.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

[$options] = cli_get_params(['help' => false, 'password' => '', 'students' => 300, 'courses' => 24], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Usage: php seed.php --password=<password of the test accounts> [--students=300] [--courses=24]');
    exit(0);
}
if (empty($CFG->debugdeveloper)) {
    cli_error('Only for test sites: switch on developer debugging first.');
}
if ($DB->record_exists('course', ['shortname' => 'HUB01'])) {
    cli_error('The course HUB01 exists already. Delete the categories "Hub: ..." and the users hub_* first.');
}

\core\session\manager::set_user(get_admin());
set_config('enablecompletion', 1);
$generator = new testing_data_generator();
$now = time();

// People. Every fourth student lives in another time zone, three have special names.
$hash = hash_internal_user_password($options['password']);
$adduser = static function (string $username, string $first, string $last, string $zone = '99') use ($generator, $hash, $DB): int {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com', 'timezone' => $zone]);
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $first, 'lastname' => $last, 'password' => $hash,
    ]);
    return (int)$user->id;
};
$teacher = $adduser('hub_teacher', 'Erika', 'Editing');
$tutor = $adduser('hub_tutor', 'Tom', 'Tutor');
$nogroup = $adduser('hub_nogroup', 'Nora', 'Nogroup');
$manager = $adduser('hub_manager', 'Mia', 'Manager');
$adduser('hub_outsider', 'Otto', 'Outsider');
role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager, context_system::instance());
$special = [1 => ['<b>Ann</b>', 'A & B'], 2 => ['محمد', 'العربي'], 3 => ['小明', '王']];
$zones = ['99', 'Pacific/Auckland', '99', 'America/Los_Angeles'];
$students = [];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    [$first, $last] = $special[$i] ?? ['Student', 'No ' . $i];
    $students[$i] = $adduser('hub_s' . $i, $first, $last, $zones[$i % 4]);
}
$cohorts = [];
foreach (['Year 1 & 2', 'Year 3'] as $n => $name) {
    $cohorts[$n] = $generator->create_cohort(['name' => 'Hub: ' . $name])->id;
}
foreach ($students as $i => $userid) {
    cohort_add_member($cohorts[$i % 3 === 0 ? 1 : 0], $userid);
}

// Courses: every student is in the first 20 and in half of the others.
$names = ['Biology & Chemistry', 'Is p<0.05 enough?', 'Grundlagen der Statistik', '统计学', 'Σ and √', 'A "quoted" title'];
$categories = [];
foreach (['Hub: Science & Technology', 'Hub: Languages', 'Hub: Law', 'Hub: Training'] as $name) {
    $categories[] = $generator->create_category(['name' => $name])->id;
}
$submission = static fn(int $assign, int $user, int $time): int => (int)$DB->insert_record('assign_submission', (object)[
    'assignment' => $assign, 'userid' => $user, 'timecreated' => $time, 'timemodified' => $time, 'timestarted' => null,
    'status' => 'submitted', 'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1,
]);
for ($c = 1; $c <= (int)$options['courses']; $c++) {
    $separate = $c === 2;
    $course = $generator->create_course([
        'shortname' => sprintf('HUB%02d', $c), 'fullname' => $names[$c % 6] . ' ' . $c, 'category' => $categories[$c % 4],
        'numsections' => 4, 'enablecompletion' => 1, 'startdate' => $now - (60 - $c) * DAYSECS,
        'groupmode' => $separate ? SEPARATEGROUPS : NOGROUPS, 'groupmodeforce' => $separate ? 1 : 0,
        'tags' => $c <= 2 ? ['compliance'] : [],
    ]);
    foreach ([[$teacher, 'editingteacher'], [$tutor, 'teacher'], [$nogroup, 'teacher']] as [$userid, $role]) {
        $generator->enrol_user($userid, $course->id, $role);
    }
    $members = [];
    foreach ($students as $i => $userid) {
        if ($c <= 20 || $i % 2 === $c % 2) {
            $generator->enrol_user($userid, $course->id, 'student');
            $members[$i] = $userid;
        }
    }
    $groups = [];
    foreach (['A', 'B'] as $n => $name) {
        $groups[$n] = $generator->create_group(['courseid' => $course->id, 'name' => 'Group ' . $name])->id;
    }
    foreach ($members as $i => $userid) {
        $DB->insert_record('groups_members', ['groupid' => $groups[$i % 2], 'userid' => $userid, 'timeadded' => $now]);
    }
    groups_add_member($groups[0], $tutor);

    // Ten readings with completion, one of them hidden, one for group A only.
    $cms = [];
    for ($n = 1; $n <= 10; $n++) {
        $only = $n === 9 ? json_encode(\core_availability\tree::get_root_json(
            [\availability_group\condition::get_json($groups[0])]
        )) : null;
        $cms[$n] = (int)$generator->create_module($n === 5 ? 'label' : 'page', [
            'course' => $course->id, 'section' => 1 + $n % 4, 'name' => "Reading $n: n<30 & more", 'intro' => "Reading $n",
            'completion' => COMPLETION_TRACKING_MANUAL, 'visible' => $n === 10 ? 0 : 1, 'availability' => $only,
        ])->cmid;
    }
    $generator->create_module('forum', ['course' => $course->id, 'section' => 1, 'name' => 'Questions']);
    $generator->create_module('quiz', ['course' => $course->id, 'section' => 2, 'name' => 'Quiz', 'timeopen' => 0,
        'timeclose' => $now + (2 + $c) * DAYSECS]);

    // Two reports: one was due three days ago, one is due in the next days.
    $assigns = [];
    foreach ([-3 * DAYSECS, $c * 6 * HOURSECS] as $n => $delta) {
        $assigns[$n] = (int)$generator->create_module('assign', ['course' => $course->id, 'section' => 3,
            'name' => 'Report ' . ($n + 1) . ' & figures', 'duedate' => $now + $delta, 'submissiondrafts' => 0,
            'assignsubmission_onlinetext_enabled' => 1, 'completion' => COMPLETION_TRACKING_MANUAL])->id;
    }
    // Group B has an exception, every tenth student an extension, every eleventh a personal date.
    $exceptions = $generator->get_plugin_generator('mod_assign');
    $exceptions->create_override(['assignid' => $assigns[0], 'groupid' => $groups[1], 'sortorder' => 1,
        'duedate' => $now - 12 * HOURSECS]);
    [$assigncourse, $cm] = get_course_and_cm_from_instance($assigns[0], 'assign');
    $assign = new assign(context_module::instance($cm->id), $cm, $assigncourse);
    // The extensions come last, because Moodle removes their dates from the calendar with each new exception.
    foreach ($members as $i => $userid) {
        if ($i % 11 === 0) {
            $exceptions->create_override(['assignid' => $assigns[0], 'userid' => $userid, 'duedate' => $now - 5 * DAYSECS]);
        }
    }
    foreach ($members as $i => $userid) {
        if ($i % 10 === 0) {
            $assign->save_user_extension($userid, $now + DAYSECS);
        }
    }

    // Work of the students: readings done, reports, marks, last visit and finished courses.
    $done = [];
    $visits = [];
    $finished = [];
    foreach ($members as $i => $userid) {
        for ($n = 1; $n <= ($i + $c) % 11; $n++) {
            $done[] = ['coursemoduleid' => $cms[$n], 'userid' => $userid, 'completionstate' => COMPLETION_COMPLETE,
                'timemodified' => $now - DAYSECS];
        }
        if ($i % 5) {
            $visits[] = ['userid' => $userid, 'courseid' => $course->id, 'timeaccess' => $now - (($i * 7 + $c) % 20) * DAYSECS];
        }
        if (($i + $c) % 11 === 10) {
            $finished[] = ['userid' => $userid, 'course' => $course->id, 'timeenrolled' => $now, 'timestarted' => $now,
                'timecompleted' => $now - HOURSECS];
        }
        if ($i % 3 === 0) {
            $time = $now - (2 + $i % 4) * DAYSECS + 6 * HOURSECS;
            $submission($assigns[0], $userid, $time);
            if ($i % 2 === 0) {
                $DB->insert_record('assign_grades', ['assignment' => $assigns[0], 'userid' => $userid, 'timecreated' => $time + 60,
                    'timemodified' => $time + 60, 'grader' => $teacher, 'grade' => 70, 'attemptnumber' => 0]);
            }
        }
        if ($i % 4 === 0) {
            $submission($assigns[1], $userid, $now - $i * MINSECS);
        }
    }
    $DB->insert_records('course_modules_completion', $done);
    $DB->insert_records('user_lastaccess', $visits);
    $DB->insert_records('course_completions', $finished);
    // Five people have left the course.
    foreach (array_slice($members, -5) as $userid) {
        $enrolid = $DB->get_field('enrol', 'id', ['courseid' => $course->id, 'enrol' => 'manual']);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['enrolid' => $enrolid, 'userid' => $userid]);
    }
    cli_writeln($course->shortname . ' with ' . count($members) . ' students');
}

// Visits in the log: student 4 was here on each of the last 12 days, the others now and then.
$log = [];
$entry = static fn(int $userid, int $time, string $event): array => ['eventname' => $event, 'component' => 'core',
    'action' => 'loggedin', 'target' => 'user', 'crud' => 'r', 'edulevel' => 0, 'contextid' => SYSCONTEXTID,
    'contextlevel' => CONTEXT_SYSTEM, 'contextinstanceid' => 0, 'userid' => $userid, 'anonymous' => 0, 'timecreated' => $time];
foreach ($students as $i => $userid) {
    for ($day = 0; $day < 12; $day++) {
        if ($i === 4 || ($i + $day) % 4) {
            $log[] = $entry($userid, $now - $day * DAYSECS, '\core\event\user_loggedin');
        }
    }
    $DB->set_field('user', 'lastaccess', $now - ($i % 40) * DAYSECS, ['id' => $userid]);
}
$DB->insert_records('logstore_standard_log', $log);
purge_all_caches();
cli_writeln('Done: ' . count($students) . ' students in ' . (int)$options['courses'] . ' courses.');
