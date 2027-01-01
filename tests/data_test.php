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

declare(strict_types=1);

namespace local_studenthub;

use local_studenthub\local\admin_data;
use local_studenthub\local\student_data;
use local_studenthub\local\teacher_data;
use local_studenthub\widgets\registry;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/webservice_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\student_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\teacher_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\admin_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\load_widget::class)]
/**
 * Widget data: progress, grading queue, engagement, KPIs, and every widget rendering through the AJAX path.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\local\student_data
 * @covers     \local_studenthub\local\teacher_data
 * @covers     \local_studenthub\local\admin_data
 * @covers     \local_studenthub\external\load_widget
 */
final class data_test extends \advanced_testcase {
    use webservice_helper;

    /**
     * A course with three tracked pages, a student who completed one, a teacher and an assignment with a submission.
     *
     * @return array
     */
    private function setup_course(): array {
        global $CFG, $DB;
        $CFG->enablecompletion = 1;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'fullname' => 'Grundlagen der Statistik']);
        $pages = [];
        foreach (['Kapitel 1', 'Kapitel 2', 'Kapitel 3'] as $name) {
            $pages[] = $gen->create_module('page', ['course' => $course->id, 'name' => $name,
                'completion' => COMPLETION_TRACKING_MANUAL]);
        }
        $student = $gen->create_and_enrol($course, 'student', ['firstname' => 'Lena', 'lastname' => 'Müller']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher', ['firstname' => 'James', 'lastname' => 'Carter']);
        $completion = new \completion_info($course);
        $cm = get_coursemodule_from_instance('page', $pages[0]->id);
        $completion->update_state($cm, COMPLETION_COMPLETE, $student->id);
        $this->setUser($student);
        $DB->insert_record('user_lastaccess', ['userid' => $student->id, 'courseid' => $course->id, 'timeaccess' => time()]);

        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Laborbericht 2',
            'assignsubmission_onlinetext_enabled' => 1, 'submissiondrafts' => 0, 'duedate' => time() + DAYSECS,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        /** @var \mod_assign_generator $assigngen */
        $assigngen = $gen->get_plugin_generator('mod_assign');
        $assigngen->create_submission(['userid' => $student->id, 'cmid' => $assign->cmid, 'onlinetext' => 'Mein Bericht']);
        return [$course, $student, $teacher, $pages];
    }

    /**
     * Progress and the activity to resume.
     */
    public function test_student_data(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->setup_course();
        $data = student_data::build((int)$student->id);
        $this->assertCount(1, $data['courses']);
        $item = $data['courses'][0];
        $this->assertSame(25, $item['percent'], 'One of four tracked activities (three pages and the assignment) done.');
        $this->assertSame('Kapitel 2', $item['next']);
        $this->assertSame('resume', $item['action']);
        $this->assertNotNull($data['resume']);
        $this->assertSame('Grundlagen der Statistik', $data['resume']['fullname']);

        // Cached, then purged by a completion event.
        student_data::get((int)$student->id);
        $completion = new \completion_info($course);
        $this->assertNotFalse(\cache::make('local_studenthub', 'student_dashboard')->get((int)$student->id));
        foreach (get_fast_modinfo($course)->get_instances_of('page') as $pagecm) {
            $completion->update_state($pagecm, COMPLETION_COMPLETE, $student->id);
        }
        $this->assertFalse(\cache::make('local_studenthub', 'student_dashboard')->get((int)$student->id));
        $this->assertSame(75, student_data::get((int)$student->id)['courses'][0]['percent']);
    }

    /**
     * What a teacher hides or restricts disappears at the next visit, although the data of a student is cached.
     */
    public function test_hidden_activity_is_not_shown_from_cache(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $student, , $pages] = $this->setup_course();
        $userid = (int)$student->id;
        $checked = new \ReflectionProperty(student_data::class, 'checked');
        $next = function () use ($checked, $userid): string {
            // As in the next request.
            $checked->setValue(null, []);
            return student_data::get($userid)['courses'][0]['next'];
        };
        $cache = \cache::make('local_studenthub', 'student_dashboard');
        $this->assertSame('Kapitel 2', $next());

        // Without a change to the course, the stored data is used.
        $cache->set($userid, ['streak' => 99] + $cache->get($userid));
        $this->assertSame(99, student_data::get($userid)['streak']);

        // A hidden activity.
        set_coursemodule_visible($pages[1]->cmid, 0);
        $this->assertSame('Kapitel 3', $next());
        $this->assertSame('Kapitel 3', student_data::get($userid)['resume']['next']);

        // An activity for a group that the student leaves.
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group, $student);
        $restriction = \core_availability\tree::get_root_json([\availability_group\condition::get_json($group->id)]);
        $DB->set_field('course_modules', 'availability', json_encode($restriction), ['id' => $pages[2]->cmid]);
        rebuild_course_cache((int)$course->id, true);
        $this->assertSame('Kapitel 3', $next());
        $cache->set($userid, ['streak' => 99] + $cache->get($userid));
        $this->assertSame(99, student_data::get($userid)['streak']);
        groups_remove_member($group, $student);
        // As in the next request.
        get_fast_modinfo(0, 0, true);
        $this->assertSame('Laborbericht 2', $next());

        // The widgets of one page ask several times. Only the first time leads to queries.
        $next();
        $reads = $DB->perf_get_reads();
        student_data::get($userid);
        $this->assertSame($reads, $DB->perf_get_reads());

        // A hidden course.
        course_change_visibility((int)$course->id, false);
        $checked->setValue(null, []);
        $this->assertSame([], student_data::get($userid)['courses']);
        $this->assertNull(student_data::get($userid)['resume']);
    }

    /**
     * The grading queue counts the submission and empties when it is graded.
     */
    public function test_grading_queue(): void {
        $this->resetAfterTest();
        [$course, $student, $teacher] = $this->setup_course();
        $this->setUser($teacher);
        $queue = teacher_data::queue((int)$teacher->id);
        $this->assertSame(1, $queue['total']);
        $this->assertSame('Laborbericht 2', $queue['items'][0]['activity']);
        $figures = teacher_data::course_figures([(int)$course->id])[(int)$course->id];
        $this->assertSame(1, $figures['students']);
        $this->assertSame(1, $figures['pending']);

        // Grading purges the course entry through the observer.
        $assigncm = get_fast_modinfo($course)->get_instances_of('assign');
        $cm = reset($assigncm);
        $assign = new \assign(\context_module::instance($cm->id), $cm, $course);
        $grade = $assign->get_user_grade((int)$student->id, true);
        $grade->grade = 80;
        $assign->update_grade($grade);
        $item = \grade_item::fetch(['iteminstance' => $cm->instance, 'itemmodule' => 'assign']);
        $graded = \grade_grade::fetch(['userid' => $student->id, 'itemid' => $item->id]);
        $graded->load_grade_item();
        \core\event\user_graded::create_from_grade($graded)->trigger();
        $this->assertSame(0, teacher_data::queue((int)$teacher->id)['total']);
    }

    /**
     * With separate groups a teacher without access to all groups counts the submissions of the own groups only.
     */
    public function test_grading_queue_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $assign = $gen->create_module('assign', ['course' => $course->id, 'assignsubmission_onlinetext_enabled' => 1,
            'submissiondrafts' => 0]);
        $groups = [$gen->create_group(['courseid' => $course->id]), $gen->create_group(['courseid' => $course->id])];
        $students = [];
        foreach ([0, 0, 1, null, 0] as $i => $group) {
            $students[$i] = $gen->create_and_enrol($course, 'student');
            if ($group !== null) {
                groups_add_member($groups[$group], $students[$i]);
            }
            $this->setUser($students[$i]);
            $gen->get_plugin_generator('mod_assign')->create_submission(['userid' => $students[$i]->id, 'cmid' => $assign->cmid,
                'onlinetext' => 'Text']);
        }
        // The work of somebody who has left the course does not wait for anybody.
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $students[4]->id]);
        $editor = $gen->create_and_enrol($course, 'editingteacher');
        $member = $gen->create_and_enrol($course, 'teacher');
        groups_add_member($groups[0], $member);
        $outside = $gen->create_and_enrol($course, 'teacher');

        foreach ([[$editor, 4, 5], [$member, 2, 3], [$outside, 0, 0]] as [$teacher, $expected, $learners]) {
            $this->setUser($teacher);
            $this->assertSame($expected, teacher_data::queue((int)$teacher->id)['total']);
            $insights = registry::for_view('teacher')['course_insights']->export((int)$teacher->id, []);
            $this->assertSame($expected, $insights['courses'][0]['pending']);
            $this->assertSame(
                get_string('studentcount', 'local_studenthub', $learners),
                $insights['courses'][0]['studentslabel']
            );
        }
    }

    /**
     * Special characters in names are escaped once, by the template.
     */
    public function test_names_are_escaped_once(): void {
        global $DB, $OUTPUT;
        $this->resetAfterTest();
        [$course, $student, $teacher] = $this->setup_course();
        $DB->set_field('course', 'fullname', 'Biology & Chemistry', ['id' => $course->id]);
        rebuild_course_cache((int) $course->id, true);
        $this->setUser($teacher);
        $data = registry::for_view('teacher')['grading_queue']->export((int)$teacher->id, []);
        $html = $OUTPUT->render_from_template('local_studenthub/widget_grading_queue', $data);
        $this->assertStringContainsString('Biology &amp; Chemistry', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->setUser($student);
        $this->assertSame('Biology & Chemistry', student_data::build((int)$student->id)['courses'][0]['fullname']);
    }

    /**
     * Engagement figures and the inactive student list.
     */
    public function test_engagement(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->setup_course();
        $figures = teacher_data::compute_engagement((int)$course->id);
        $this->assertSame(100, $figures['attendance'], 'The student opened the course today.');
        $this->assertNull($figures['quiz'], 'The course has no quiz.');
        $this->assertSame([], teacher_data::inactive_students((int)$course->id, 7));
        $this->assertCount(1, teacher_data::inactive_students((int)$course->id, -1));
        unset($student);
    }

    /**
     * A student who is inactive in several courses is counted once.
     */
    public function test_inactive_students_counted_once(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $other = $gen->create_user();
        for ($i = 0; $i < 3; $i++) {
            $course = $gen->create_course($i === 2 ? ['groupmode' => SEPARATEGROUPS] : []);
            $gen->enrol_user($teacher->id, $course->id, $i === 2 ? 'teacher' : 'editingteacher');
            $gen->enrol_user($student->id, $course->id, 'student');
        }
        $gen->enrol_user($other->id, $course->id, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);
        groups_add_member($group, $teacher);
        groups_add_member($group, $student);
        $this->setUser($teacher);
        // The courses keep their order, the one used last first.
        foreach (enrol_get_all_users_courses((int)$teacher->id) as $mine) {
            $gen->create_user_course_lastaccess($teacher, $mine, 1000 + (int)$mine->id);
        }
        $data = teacher_data::engagement((int)$teacher->id);
        $this->assertSame(teacher_data::courses((int)$teacher->id), array_column($data['courses'], 'id'));
        $this->assertSame([1, 1, 1], array_column($data['courses'], 'inactive'));
        $this->assertSame(1, $data['inactive']);

        // A student who comes back disappears from the total and from the course at the same moment.
        $this->getDataGenerator()->create_user_course_lastaccess($student, $course, time());
        $gen->enrol_user($other->id, $data['courses'][2]['id'], 'student');
        $data = teacher_data::engagement((int)$teacher->id);
        $counts = array_column($data['courses'], 'inactive');
        sort($counts);
        $this->assertSame([1, 2], $counts);
        $this->assertSame(2, $data['inactive']);
    }

    /**
     * Site KPIs come only from the task; a page queues the calculation.
     */
    public function test_admin_kpis(): void {
        $this->resetAfterTest();
        [$course] = $this->setup_course();
        $this->assertNull(admin_data::get());
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\compute_site_kpis::class));
        $sink = $this->redirectEvents();
        ob_start();
        (new task\aggregate_analytics())->execute();
        ob_end_clean();
        $this->assertCount(1, array_filter($sink->get_events(), static fn($e) => $e instanceof event\analytics_aggregated));
        $data = admin_data::get();
        $this->assertNotNull($data);
        $this->assertArrayHasKey('active', $data);
        $this->assertCount(7, $data['days']);
        $engagement = \cache::make('local_studenthub', 'course_engagement')->get((int)$course->id);
        $this->assertIsArray($engagement, 'The course opened today was calculated.');
    }

    /**
     * Every widget of every view renders through the AJAX path for a user who has the view.
     */
    public function test_widgets_render(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        [, $student, $teacher] = $this->setup_course();
        ob_start();
        (new task\aggregate_analytics())->execute();
        ob_end_clean();
        foreach (['student' => $student, 'teacher' => $teacher, 'admin' => get_admin()] as $view => $user) {
            $this->setUser($user);
            \cache::make('local_studenthub', 'views')->purge();
            foreach (registry::for_view($view) as $name => $widget) {
                $result = $this->call_service('local_studenthub_load_widget', ['view' => $view, 'name' => $name]);
                $this->assertFalse($result['error'], $name . ': ' . json_encode($result));
                $html = $OUTPUT->render_from_template($result['data']['template'], json_decode($result['data']['data'], true));
                $this->assertNotEmpty($html, $name);
            }
        }
        $this->setUser($student);
        $result = $this->call_service('local_studenthub_load_widget', ['view' => 'teacher', 'name' => 'grading_queue']);
        $this->assertTrue($result['error'], 'A student cannot load Teacher widgets.');
    }

    /**
     * Submissions are in time by the date of the student: an extension or an exception for the student or a group counts.
     */
    public function test_ontime_with_exceptions(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $now = time();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'assignsubmission_onlinetext_enabled' => 1,
            'submissiondrafts' => 0, 'duedate' => $now - 3 * DAYSECS]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $students = [];
        foreach (['late', 'extension', 'own', 'group'] as $case) {
            $students[$case] = $gen->create_and_enrol($course, 'student');
            $this->setUser($students[$case]);
            $gen->get_plugin_generator('mod_assign')->create_submission(['userid' => $students[$case]->id,
                'cmid' => $assign->cmid, 'onlinetext' => 'Text']);
        }
        groups_add_member($group, $students['group']);
        $this->assertSame(0, teacher_data::compute_engagement((int)$course->id)['ontime']);

        $DB->insert_record('assign_user_flags', ['assignment' => $assign->id, 'userid' => $students['extension']->id,
            'extensionduedate' => $now + DAYSECS]);
        $DB->insert_record('assign_overrides', ['assignid' => $assign->id, 'userid' => $students['own']->id,
            'duedate' => $now + DAYSECS]);
        $DB->insert_record('assign_overrides', ['assignid' => $assign->id, 'groupid' => $group->id, 'sortorder' => 1,
            'duedate' => $now + DAYSECS]);
        $this->assertSame(75, teacher_data::compute_engagement((int)$course->id)['ontime']);

        // Without a due date nobody is late.
        $DB->set_field('assign', 'duedate', 0, ['id' => $assign->id]);
        $this->assertSame(100, teacher_data::compute_engagement((int)$course->id)['ontime']);
    }

    /**
     * Writes one line of the standard log.
     *
     * @param int $userid
     * @param string $time Time with its zone.
     * @param string $event
     */
    private function log_entry(int $userid, string $time, string $event = '\\core\\event\\course_viewed'): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', ['eventname' => $event, 'component' => 'core', 'action' => 'viewed',
            'target' => 'course', 'crud' => 'r', 'edulevel' => 0, 'contextid' => SYSCONTEXTID, 'contextlevel' => CONTEXT_SYSTEM,
            'contextinstanceid' => 0, 'userid' => $userid, 'anonymous' => 0, 'timecreated' => strtotime($time)]);
    }

    /**
     * The days of the streak are days on the clock of the learner, also across the change to summer time.
     */
    public function test_streak_and_clock_change(): void {
        $this->resetAfterTest();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $user = $this->getDataGenerator()->create_user(['timezone' => 'Europe/Zurich']);
        // Late in the evening, and the clock goes forward in the night to 29 March 2026.
        $times = ['2026-03-26 23:30 +0100', '2026-03-27 23:30 +0100', '2026-03-28 12:00 +0100', '2026-03-29 12:00 +0200'];
        foreach ($times as $time) {
            $this->log_entry((int)$user->id, $time);
        }
        $this->assertSame(4, student_data::streak((int)$user->id, strtotime('2026-03-29 20:00 +0200')));
        // The same moments in another part of the world: two of them fall on one day.
        $far = $this->getDataGenerator()->create_user(['timezone' => 'Pacific/Auckland']);
        foreach (['2026-06-10 13:00 +0000', '2026-06-11 11:00 +0000', '2026-06-11 13:00 +0000'] as $time) {
            $this->log_entry((int)$far->id, $time);
        }
        $this->assertSame(2, student_data::streak((int)$far->id, strtotime('2026-06-11 20:00 +0000')));
        // A day without activity ends it.
        $this->assertSame(0, student_data::streak((int)$user->id, strtotime('2026-03-31 20:00 +0200')));
    }

    /**
     * Logins count for the day in the time zone of the site.
     */
    public function test_daily_logins_time_zone(): void {
        $this->resetAfterTest();
        $this->setTimezone('Australia/Sydney', 'Australia/Sydney');
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $user = $this->getDataGenerator()->create_user();
        $this->log_entry((int)$user->id, '2026-06-10 08:00 +1000', '\\core\\event\\user_loggedin');
        $data = admin_data::compute(strtotime('2026-06-10 09:00 +1000'));
        $this->assertSame([0, 0, 0, 0, 0, 0, 1], array_column($data['days'], 'value'));
        $this->assertSame('2026-06-10', gmdate('Y-m-d', end($data['days'])['day'] * DAYSECS));
    }

    /**
     * Completions of people who have left a course do not count for the completion rate.
     */
    public function test_completion_rate_without_former_students(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $CFG->enablecompletion = 1;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $students = [];
        for ($i = 0; $i < 4; $i++) {
            $students[$i] = $gen->create_and_enrol($course, 'student');
        }
        foreach ([0, 1, 2] as $i) {
            $DB->insert_record('course_completions', ['userid' => $students[$i]->id, 'course' => $course->id,
                'timecompleted' => time()]);
        }
        $this->assertSame(75.0, admin_data::compute(time())['completion']);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $students[0]->id]);
        $DB->delete_records('user_enrolments', ['userid' => $students[1]->id]);
        $this->assertSame(50.0, admin_data::compute(time())['completion']);
    }

    /**
     * Texts with a "less than" sign are accepted and stay complete.
     */
    public function test_less_than_sign(): void {
        $this->resetAfterTest();
        [$course, $student, $teacher] = $this->setup_course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Why p<0.05 matters']);
        $this->setUser($student);
        $result = $this->call_service('local_studenthub_search', ['view' => 'student', 'query' => 'p<0.05']);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertCount(1, $result['data']['results']);
        $result = $this->call_service('local_studenthub_save_layout', ['view' => 'student', 'shortcuts' => [
            ['label' => 'Is p<0.05?', 'url' => '/my/courses.php'], ['label' => '<b>Bold</b>', 'url' => '/calendar/view.php'],
        ]]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(['Is p< 0.05?', 'Bold'], array_column($result['data']['shortcuts'], 'label'));

        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        $result = $this->call_service('local_studenthub_message_inactive', ['courseid' => $course->id,
            'message' => 'Read the chapter "p<0.05" & the tasks']);
        $this->assertFalse($result['error'], json_encode($result));
        $messages = array_values(array_filter($sink->get_messages(), static fn($m) => $m->useridto == $other->id));
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Read the chapter "p<0.05" & the tasks', $messages[0]->fullmessage);
    }

    /**
     * A group that is only for messages does not open its members to a teacher in separate groups.
     */
    public function test_group_for_messages_only(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $assign = $gen->create_module('assign', ['course' => $course->id, 'assignsubmission_onlinetext_enabled' => 1,
            'submissiondrafts' => 0]);
        $own = $gen->create_group(['courseid' => $course->id]);
        $chat = $gen->create_group(['courseid' => $course->id, 'participation' => 0]);
        $tutor = $gen->create_and_enrol($course, 'teacher');
        $mine = $gen->create_and_enrol($course, 'student');
        $foreign = $gen->create_and_enrol($course, 'student');
        foreach ([[$chat, $tutor], [$chat, $foreign], [$own, $mine]] as [$group, $user]) {
            groups_add_member($group, $user);
        }
        foreach ([$mine, $foreign] as $student) {
            $this->setUser($student);
            $gen->get_plugin_generator('mod_assign')->create_submission(['userid' => $student->id, 'cmid' => $assign->cmid,
                'onlinetext' => 'Text']);
        }
        $this->setUser($tutor);
        $seen = function () use ($tutor, $course): array {
            $card = registry::for_view('teacher')['course_insights']->export((int)$tutor->id, [])['courses'][0];
            $sink = $this->redirectMessages();
            $answer = $this->call_service('local_studenthub_message_inactive', ['courseid' => $course->id, 'message' => 'Hello']);
            $this->assertFalse($answer['error']);
            $told = array_map(static fn($message) => (int)$message->useridto, $sink->get_messages());
            $sink->close();
            return [teacher_data::queue((int)$tutor->id)['total'], $card['studentslabel'],
                teacher_data::engagement((int)$tutor->id)['inactive'], $told];
        };
        $this->assertSame([0, get_string('studentcount', 'local_studenthub', 0), 0, []], $seen());
        groups_add_member($own, $tutor);
        $this->assertSame([1, get_string('studentcount', 'local_studenthub', 1), 1, [(int)$mine->id]], $seen());
    }

    /**
     * Switches the filter for names in several languages on.
     */
    private function names_in_languages(): void {
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \filter_manager::reset_caches();
    }

    /**
     * Stored data belongs to one person and one language.
     */
    public function test_stored_data_of_person_and_language(): void {
        global $DB, $SESSION;
        $this->resetAfterTest();
        [$course, $student] = $this->setup_course();
        $this->names_in_languages();
        $DB->set_field('course', 'fullname', '<span lang="en" class="multilang">Statistics</span>' .
            '<span lang="de" class="multilang">Statistik</span>', ['id' => $course->id]);
        rebuild_course_cache((int)$course->id, true);
        $checked = new \ReflectionProperty(student_data::class, 'checked');
        $name = static function (\stdClass $user) use ($checked): string {
            $checked->setValue(null, []);
            return student_data::get((int)$user->id)['courses'][0]['fullname'];
        };
        $this->assertSame('Statistics', $name($student));
        $SESSION->lang = 'de';
        $this->assertSame('Statistik', $name($student));
        unset($SESSION->lang);
        $this->assertSame('Statistics', $name($student));

        // Another student of the course has made no progress.
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($other);
        $this->assertSame(0, student_data::get((int)$other->id)['courses'][0]['percent']);
        $this->assertSame(25, student_data::get((int)$student->id)['courses'][0]['percent']);
    }

    /**
     * The task stores the figures of the site once, and everybody reads them in the own language.
     */
    public function test_site_figures_in_language_of_reader(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->names_in_languages();
        $gen = $this->getDataGenerator();
        $cohort = $gen->create_cohort(['name' => '<span lang="en" class="multilang">Nurses & doctors</span>' .
            '<span lang="de" class="multilang">Pflege</span>']);
        cohort_add_member($cohort->id, $gen->create_user()->id);
        $this->setAdminUser();
        admin_data::refresh();
        $widget = registry::for_view('admin')['cohort_analytics'];
        $this->assertSame('Nurses & doctors', $widget->export((int)get_admin()->id, [])['cohorts'][0]['name']);
        $SESSION->lang = 'de';
        $data = $widget->export((int)get_admin()->id, []);
        $this->assertSame('Pflege', $data['cohorts'][0]['name']);
        $this->assertCount(7, array_filter(array_column($data['chart']['bars'], 'label')));
    }

    /**
     * Groups of courses the student can no longer open are left out.
     */
    public function test_groups_of_a_former_course(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $student = $gen->create_user();
        foreach (['Chemistry', 'Physics'] as $name) {
            $course = $gen->create_course(['fullname' => $name]);
            $gen->enrol_user($student->id, $course->id, 'student');
            groups_add_member($gen->create_group(['courseid' => $course->id, 'name' => "Team $name"]), $student);
        }
        $hidden = $gen->create_group(['courseid' => $course->id, 'name' => 'Extra help', 'visibility' => GROUPS_VISIBILITY_NONE,
            'participation' => 0]);
        groups_add_member($hidden, $student);
        $this->setUser($student);
        $names = static fn(): array => array_column(widgets\student_tabs::pods((int)$student->id), 'name');
        $this->assertSame(['Team Chemistry', 'Team Physics'], $names());
        $enrol = $DB->get_field('enrol', 'id', ['courseid' => $course->id, 'enrol' => 'manual']);
        enrol_get_plugin('manual')->update_user_enrol(
            $DB->get_record('enrol', ['id' => $enrol]),
            $student->id,
            ENROL_USER_SUSPENDED
        );
        $this->assertSame(['Team Chemistry'], $names());
    }

    /**
     * No widget of a student shows a grade, hidden or not.
     */
    public function test_no_widget_shows_a_grade(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->setup_course();
        $this->setAdminUser();
        $instances = get_fast_modinfo($course)->get_instances_of('assign');
        $item = \grade_item::fetch(['iteminstance' => reset($instances)->instance, 'itemmodule' => 'assign']);
        $item->update_final_grade($student->id, 61.73);
        $item->set_hidden(1);
        $this->setUser($student);
        foreach (array_keys(registry::for_view('student')) as $name) {
            $result = $this->call_service('local_studenthub_load_widget', ['view' => 'student', 'name' => $name]);
            $this->assertFalse($result['error'], $name);
            $this->assertStringNotContainsString('61.7', $result['data']['data'], $name);
        }
    }

    /**
     * A changed submission waits again, and an assignment the teacher cannot grade is not counted.
     */
    public function test_queue_after_new_version_and_without_right(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $student, $teacher] = $this->setup_course();
        $instances = get_fast_modinfo($course)->get_instances_of('assign');
        $cm = reset($instances);
        $this->setUser($teacher);
        $assign = new \assign($cm->context, $cm, $course);
        $grade = $assign->get_user_grade((int)$student->id, true);
        $grade->grade = 50;
        $assign->update_grade($grade);
        $total = static function () use ($course, $teacher): int {
            teacher_data::purge_course((int)$course->id);
            return teacher_data::queue((int)$teacher->id)['total'];
        };
        $this->assertSame(0, $total());
        $DB->set_field('assign_submission', 'timemodified', time() + 5, ['assignment' => $cm->instance]);
        $this->assertSame(1, $total());
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/assign:grade', CAP_PROHIBIT, $role, $cm->context->id, true);
        $this->assertSame(0, $total());
        $data = registry::for_view('teacher')['course_insights']->export((int)$teacher->id, []);
        $this->assertSame(0, $data['courses'][0]['pending']);
    }

    /**
     * The figures of the site are refused to everybody without the right, widget by widget.
     */
    public function test_site_figures_need_the_right(): void {
        global $DB;
        $this->resetAfterTest();
        [, $student, $teacher] = $this->setup_course();
        admin_data::refresh();
        $manager = $this->getDataGenerator()->create_user();
        $role = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($role, $manager->id, SYSCONTEXTID);
        $refused = function (\stdClass $user): int {
            $this->setUser($user);
            $count = 0;
            foreach (array_keys(registry::for_view('admin')) as $name) {
                $result = $this->call_service('local_studenthub_load_widget', ['view' => 'admin', 'name' => $name]);
                $count += (int)$result['error'];
                // The name of a widget does not open it from another view either.
                $result = $this->call_service('local_studenthub_load_widget', ['view' => 'student', 'name' => $name]);
                $this->assertTrue($result['error'], $name);
            }
            return $count;
        };
        $all = count(registry::for_view('admin'));
        $this->assertSame([$all, $all, 0], [$refused($student), $refused($teacher), $refused($manager)]);
        assign_capability('local/studenthub:viewadmin', CAP_PROHIBIT, $role, SYSCONTEXTID, true);
        \cache::make('local_studenthub', 'views')->purge();
        $this->assertSame($all, $refused($manager));
    }
}
