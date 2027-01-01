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

use local_studenthub\local\deadlines;
use local_studenthub\local\extension_requests;
use local_studenthub\widgets\grading_queue;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\extension_requests::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\extension_messages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\deadlines::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\request_extension::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\withdraw_request::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\decide_request::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\task\delete_old_requests::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\hook_callbacks::class)]
/**
 * Requests for more time and the deadlines they belong to.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\local\extension_requests
 * @covers     \local_studenthub\local\extension_messages
 * @covers     \local_studenthub\local\deadlines
 * @covers     \local_studenthub\external\request_extension
 * @covers     \local_studenthub\external\withdraw_request
 * @covers     \local_studenthub\external\decide_request
 * @covers     \local_studenthub\observer
 * @covers     \local_studenthub\task\delete_old_requests
 * @covers     \local_studenthub\hook_callbacks
 */
final class extension_requests_test extends \advanced_testcase {
    use webservice_helper;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Assignment, due in two days. */
    private \stdClass $assign;

    /**
     * One course with a teacher, a student and an assignment.
     */
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'A & B']);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        // Moodle cleans the name in its own functions, but imported accounts can hold anything.
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $this->student->id]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->assign = $this->create_assign();
    }

    /**
     * Creates an assignment.
     *
     * @param array $options
     * @return \stdClass
     */
    private function create_assign(array $options = []): \stdClass {
        return $this->getDataGenerator()->create_module('assign', $options + ['course' => $this->course->id,
            'name' => 'Report & more', 'duedate' => time() + 2 * DAYSECS, 'assignsubmission_onlinetext_enabled' => 1,
            'submissiondrafts' => 0]);
    }

    /**
     * Asks as a student and returns the answer of the service.
     *
     * @param int $days Days from now.
     * @param string $reason
     * @param \stdClass|null $assign
     * @param \stdClass|null $student
     * @return array
     */
    private function ask(int $days = 5, string $reason = '', ?\stdClass $assign = null, ?\stdClass $student = null): array {
        $this->setUser($student ?? $this->student);
        return $this->call_service('local_studenthub_request_extension', ['cmid' => (int)($assign ?? $this->assign)->cmid,
            'date' => extension_requests::day(time() + $days * DAYSECS), 'reason' => $reason]);
    }

    /**
     * Answers as a teacher.
     *
     * @param bool $approve
     * @param string $date
     * @param \stdClass|null $teacher
     * @return array
     */
    private function decide(bool $approve, string $date = '', ?\stdClass $teacher = null): array {
        $this->setUser($teacher ?? $this->teacher);
        return $this->call_service('local_studenthub_decide_request', ['id' => (int)$this->request()->id, 'approve' => $approve,
            'date' => $date]);
    }

    /**
     * The stored request of the student.
     *
     * @return \stdClass|null
     */
    private function request(): ?\stdClass {
        return extension_requests::find((int)$this->assign->id, (int)$this->student->id);
    }

    /**
     * Stored extension of the student.
     *
     * @return int
     */
    private function extension(): int {
        global $DB;
        return (int)$DB->get_field('assign_user_flags', 'extensionduedate', ['assignment' => $this->assign->id,
            'userid' => $this->student->id]);
    }

    /**
     * Asserts that a call was refused.
     *
     * @param string $code
     * @param array $response
     */
    private function assert_refused(string $code, array $response): void {
        $this->assertTrue($response['error']);
        $this->assertSame($code, $response['exception']->errorcode);
    }

    /**
     * Timeline of a user, by name.
     *
     * @param \stdClass|null $user
     * @return array[]
     */
    private function timeline(?\stdClass $user = null): array {
        $user ??= $this->student;
        $this->setUser($user);
        return array_column(deadlines::for_user((int)$user->id), null, 'name');
    }

    /**
     * From the request to the extension, with notifications and events.
     */
    public function test_ask_and_approve(): void {
        $name = 'Report & more is due';
        $this->assertTrue($this->timeline()[$name]['canask']);
        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        $this->assertFalse($this->ask(5, "Ill, p<0.05\n<script>")['error']);
        $row = $this->request();
        $this->assertSame("Ill, p<0.05\n<script>", $row->reason);
        // The time of day is that of the deadline.
        $this->assertSame(userdate($this->assign->duedate, '%H:%M'), userdate($row->requesteddate, '%H:%M'));
        $sent = $messages->get_messages();
        $this->assertCount(1, $sent);
        $this->assertEquals($this->teacher->id, $sent[0]->useridto);
        $this->assertStringContainsString('A & B', $sent[0]->fullmessage);
        $this->assertStringNotContainsString('Ill', $sent[0]->fullmessage);
        $this->assertStringNotContainsString('<b>', $sent[0]->fullmessagehtml);
        $item = $this->timeline()[$name];
        $this->assertTrue($item['requestopen']);
        $this->assertFalse($item['canask']);

        $this->setUser($this->teacher);
        $data = (new grading_queue())->export((int)$this->teacher->id, []);
        $this->assertTrue($data['hasrequests']);
        $this->assertFalse($data['hasitems']);
        $this->assertSame('A & B', $data['requests'][0]['course']);
        $this->assertSame(extension_requests::day((int)$row->requesteddate), $data['requests'][0]['value']);
        $html = $this->render_queue($data);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<b>Ann', $html);

        $messages->clear();
        $this->assertFalse($this->decide(true)['error']);
        $this->assertSame((int)$row->requesteddate, $this->extension());
        $this->assertEquals($this->student->id, $messages->get_messages()[0]->useridto);
        $item = $this->timeline()[$name];
        $this->assertSame((int)$row->requesteddate, $item['timestamp']);
        $this->assertTrue($item['extended']);
        $this->assertCount(1, $this->timeline());
        $this->assertSame([], extension_requests::open_for((int)$this->teacher->id));
        // A second answer changes nothing.
        $this->assert_refused('exterroranswered', $this->decide(false));
        $names = array_map(static fn($e) => $e::class, $events->get_events());
        $this->assertContains(event\extension_requested::class, $names);
        $this->assertContains(event\extension_request_decided::class, $names);
    }

    /**
     * Renders the grading queue.
     *
     * @param array $data
     * @return string
     */
    private function render_queue(array $data): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_studenthub/widget_grading_queue', $data);
    }

    /**
     * Another date, a refused date and no.
     */
    public function test_other_date_and_decline(): void {
        $this->ask(5);
        $this->assert_refused('exterrorgrant', $this->decide(true, extension_requests::day(time())));
        $this->assertSame(extension_requests::OPEN, (int)$this->request()->status);
        $this->assertSame(0, $this->extension());
        $this->assert_refused('exterrordate', $this->decide(true, '2027-02-31'));
        $day = extension_requests::day(time() + 9 * DAYSECS);
        $this->assertFalse($this->decide(true, $day)['error']);
        $this->assertSame($day, extension_requests::day($this->extension()));
        // More time can be asked for once more, and a no is final.
        $this->assertFalse($this->ask(12)['error']);
        $this->assertFalse($this->decide(false)['error']);
        $this->assertSame($day, extension_requests::day($this->extension()));
        $this->assert_refused('exterrorask', $this->ask(13));
        $this->assertTrue($this->timeline()['Report & more is due']['declined']);
    }

    /**
     * The same request twice tells the teachers once, and the number of requests is limited.
     */
    public function test_repeat_withdraw_and_limit(): void {
        $messages = $this->redirectMessages();
        $this->ask(5, 'x');
        $this->assertFalse($this->ask(5, 'x')['error']);
        $this->assertCount(1, $messages->get_messages());
        $this->assert_refused('exterrorask', $this->ask(6, 'x'));
        for ($i = 1; $i <= extension_requests::MAX_ASKS; $i++) {
            $args = ['id' => (int)$this->request()->id];
            $this->assertFalse($this->call_service('local_studenthub_withdraw_request', $args)['error']);
            $this->assertSame('', $this->request()->reason);
            $this->assert_refused('exterroranswered', $this->call_service('local_studenthub_withdraw_request', $args));
            $this->assertSame($i === extension_requests::MAX_ASKS, $this->ask(5, 'x')['error']);
        }
    }

    /**
     * Dates and texts out of bounds.
     */
    public function test_input_limits(): void {
        $this->assert_refused('exterrordate', $this->ask(1));
        $this->assert_refused('exterrordate', $this->ask(80));
        $this->assert_refused('exterrorreason', $this->ask(5, str_repeat('ä', extension_requests::REASON_MAX + 1)));
        $this->assertFalse($this->ask(5, str_repeat('ä', extension_requests::REASON_MAX))['error']);
    }

    /**
     * Assignments without the link.
     */
    public function test_not_offered(): void {
        $cases = [
            'nodue' => ['duedate' => 0],
            'late' => ['duedate' => time() - 20 * DAYSECS],
            'blind' => ['blindmarking' => 1],
            'team' => ['teamsubmission' => 1],
            'closed' => ['allowsubmissionsfromdate' => time() + DAYSECS],
            'nothing' => ['assignsubmission_onlinetext_enabled' => 0, 'assignsubmission_file_enabled' => 0],
        ];
        foreach ($cases as $name => $options) {
            $this->setAdminUser();
            $this->assert_refused('exterrorask', $this->ask(5, '', $this->create_assign($options + ['name' => $name])));
        }
        $this->setAdminUser();
        $this->assertTrue($this->ask(5, '', $this->create_assign(['visible' => 0]))['error']);
        // Not for teachers, people of other courses and after a submission.
        $this->assertTrue($this->ask(5, '', null, $this->teacher)['error']);
        $this->assertTrue($this->ask(5, '', null, $this->getDataGenerator()->create_user())['error']);
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission(['cmid' => $this->assign->cmid,
            'userid' => $this->student->id, 'onlinetext' => 'Done']);
        $this->assert_refused('exterrorask', $this->ask(5));
        $this->assertNull($this->request());
    }

    /**
     * Switched off for the site, for a course or together with the grading queue.
     */
    public function test_switches(): void {
        $courseid = (int)$this->course->id;
        $this->assertTrue(extension_requests::enabled_in($courseid));
        update_course((object)['id' => $courseid, 'local_studenthub_extensions' => 0]);
        $this->assertFalse(extension_requests::enabled_in($courseid));
        // Saved without the field, the choice stays.
        update_course((object)['id' => $courseid, 'fullname' => 'C']);
        $this->assertFalse(extension_requests::enabled_in($courseid));
        $this->assert_refused('exterrorask', $this->ask(5));
        $this->setAdminUser();
        update_course((object)['id' => $courseid, 'local_studenthub_extensions' => 1]);
        $this->assertTrue(extension_requests::enabled_in($courseid));
        set_config('blueprint_teacher', json_encode(['locked' => [], 'disabled' => ['grading_queue']]), 'local_studenthub');
        $this->assertFalse(extension_requests::enabled_in($courseid));
        unset_config('blueprint_teacher', 'local_studenthub');
        set_config('extensionrequests', 0, 'local_studenthub');
        $this->assertFalse(extension_requests::enabled_in($courseid));
    }

    /**
     * Separate groups: only teachers of the group see, get told about and answer a request.
     */
    public function test_separate_groups(): void {
        $generator = $this->getDataGenerator();
        $this->assign = $this->create_assign(['groupmode' => SEPARATEGROUPS]);
        [$own, $other, $none] = array_map(fn() => $generator->create_and_enrol($this->course, 'teacher'), [1, 2, 3]);
        foreach ([[$own, $this->student], [$other]] as $members) {
            $group = $generator->create_group(['courseid' => $this->course->id]);
            foreach ($members as $user) {
                groups_add_member($group, $user);
            }
        }
        $messages = $this->redirectMessages();
        $this->assertFalse($this->ask(5)['error']);
        $told = array_map(static fn($m) => (int)$m->useridto, $messages->get_messages());
        $this->assertEqualsCanonicalizing([(int)$own->id, (int)$this->teacher->id], $told);
        foreach ([$other, $none, $this->student] as $user) {
            $this->setUser($user);
            $this->assertSame([], extension_requests::open_for((int)$user->id));
            $this->assert_refused('exterrordecide', $this->decide(true, '', $user));
        }
        $this->setUser($own);
        $this->assertCount(1, extension_requests::open_for((int)$own->id));
        $this->assertFalse($this->decide(true, '', $own)['error']);
        // A request that does not exist gets the same answer as one of somebody else.
        $this->assert_refused('exterrordecide', $this->call_service('local_studenthub_decide_request', ['id' => 999999,
            'approve' => true]));
    }

    /**
     * Changes after the request: anonymous submissions, a lost right, a student who left or has submitted.
     */
    public function test_checked_again_when_answered(): void {
        global $DB;
        $this->ask(5);
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $this->assign->id]);
        $this->assert_refused('exterrordecide', $this->decide(true));
        $DB->set_field('assign', 'blindmarking', 0, ['id' => $this->assign->id]);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_module::instance($this->assign->cmid);
        assign_capability('mod/assign:grantextension', CAP_PROHIBIT, $role, $context->id, true);
        $this->assert_refused('exterrordecide', $this->decide(true));
        assign_capability('mod/assign:grantextension', CAP_ALLOW, $role, $context->id, true);
        $this->assertCount(1, extension_requests::open_for((int)$this->teacher->id));
        $enrol = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($enrol, $this->student->id);
        $this->assertSame([], extension_requests::open_for((int)$this->teacher->id));
        $this->assert_refused('exterrordecide', $this->decide(true));
        $this->assertSame(0, $this->extension());
    }

    /**
     * An extension granted on the pages of the assignment answers the request.
     */
    public function test_granted_elsewhere(): void {
        $this->ask(5);
        $this->setUser($this->teacher);
        [$assign] = extension_requests::assignment((int)$this->assign->cmid, (int)$this->teacher->id);
        $date = time() + 7 * DAYSECS;
        $this->assertTrue($assign->save_user_extension((int)$this->student->id, $date));
        $row = $this->request();
        $this->assertSame([extension_requests::APPROVED, $date], [(int)$row->status, (int)$row->granteddate]);
    }

    /**
     * The timeline shows the date that counts, once, and overdue work as long as something can be done.
     */
    public function test_timeline_dates(): void {
        // One clock for all dates, and none twice, so that the order does not depend on how fast the test runs.
        $now = time();
        $this->create_assign(['name' => 'Old', 'duedate' => $now - 5 * DAYSECS]);
        $this->create_assign(['name' => 'Closed', 'duedate' => $now - 5 * DAYSECS - HOURSECS, 'cutoffdate' => $now - 4 * DAYSECS]);
        $extended = $this->create_assign(['name' => 'Extended', 'duedate' => $now - 30 * DAYSECS]);
        $this->setAdminUser();
        $date = time() + DAYSECS;
        [$assign] = extension_requests::assignment((int)$extended->cmid, (int)get_admin()->id);
        $this->assertTrue($assign->save_user_extension((int)$this->student->id, $date));
        $timeline = $this->timeline();
        $this->assertSame(
            ['Closed is due', 'Old is due', 'Extended is due', 'Report & more is due'],
            array_keys($timeline)
        );
        $this->assertTrue($timeline['Old is due']['overdue']);
        $this->assertSame($date, $timeline['Extended is due']['timestamp']);
        $this->assertFalse($timeline['Extended is due']['overdue']);
        // Many overdue items leave room for the next ones.
        $this->setAdminUser();
        $late = $now - 2 * DAYSECS;
        for ($i = 1; $i <= 6; $i++) {
            $this->create_assign(['name' => "Late $i", 'duedate' => $late - $i * MINSECS]);
        }
        $names = array_keys($this->timeline());
        $this->assertSame(['Late 3 is due', 'Late 2 is due', 'Late 1 is due', 'Extended is due', 'Report & more is due'], $names);
    }

    /**
     * Requests go with their assignment, course, submissions, user and after the retention period.
     */
    public function test_cleanup(): void {
        global $DB;
        $table = extension_requests::TABLE;
        $this->ask(5);
        $row = (array)$this->request();
        unset($row['id']);
        $second = $this->create_assign();
        $this->setAdminUser();
        $DB->insert_record($table, ['assignid' => $second->id] + $row);
        $actions = \core_courseformat\formatactions::cm($this->course);
        if (method_exists($actions, 'delete')) {
            $actions->delete((int)$second->cmid);
        } else {
            // Moodle 5.1 and older.
            course_delete_module($second->cmid);
        }
        $this->assertSame(1, $DB->count_records($table));
        $DB->set_field($table, 'timemodified', time() - 91 * DAYSECS);
        $this->expectOutputRegex('/Deleted requests: 1/');
        (new task\delete_old_requests())->execute();
        $this->assertSame(0, $DB->count_records($table));
        $DB->insert_record($table, $row);
        reset_course_userdata((object)['id' => $this->course->id, 'courseid' => $this->course->id, 'timeshift' => 0,
            'reset_assign_submissions' => 1, 'reset_start_date' => 0, 'reset_end_date' => 0]);
        $this->assertSame(0, $DB->count_records($table));
        $DB->insert_record($table, $row);
        delete_user($DB->get_record('user', ['id' => $this->student->id]));
        $this->assertSame(0, $DB->count_records($table));
        $DB->insert_record($table, $row);
        extension_requests::set_course((int)$this->course->id, false);
        delete_course($this->course->id, false);
        $this->assertSame(0, $DB->count_records($table) + $DB->count_records(extension_requests::COURSETABLE));
    }

    /**
     * A request shows although the teacher has hidden the widget.
     */
    public function test_hidden_widget_shows_requests(): void {
        $this->setUser($this->teacher);
        $widget = new grading_queue();
        $this->assertFalse($widget->urgent((int)$this->teacher->id));
        $this->ask(5);
        $this->setUser($this->teacher);
        $this->assertTrue($widget->urgent((int)$this->teacher->id));
    }

    /**
     * The choice of a course is part of its backup.
     */
    public function test_backup(): void {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        // The same backup is restored twice.
        $CFG->keeptempdirectoriesonbackup = true;
        extension_requests::set_course((int)$this->course->id, false);
        $this->setAdminUser();
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $id = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        foreach ([\backup::TARGET_NEW_COURSE => false, \backup::TARGET_EXISTING_ADDING => true] as $target => $allowed) {
            $course = $this->getDataGenerator()->create_course();
            $rc = new \restore_controller($id, $course->id, \backup::INTERACTIVE_NO, \backup::MODE_IMPORT, $USER->id, $target);
            $this->assertTrue($rc->execute_precheck());
            $rc->execute_plan();
            $rc->destroy();
            $this->assertSame($allowed, extension_requests::course_allows((int)$course->id));
        }
    }

    /**
     * A group that is only for messages neither shows a request nor leads to a notification.
     */
    public function test_group_for_messages_only(): void {
        $generator = $this->getDataGenerator();
        $this->assign = $this->create_assign(['groupmode' => SEPARATEGROUPS]);
        $tutor = $generator->create_and_enrol($this->course, 'teacher');
        $chat = $generator->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        groups_add_member($chat, $tutor);
        groups_add_member($chat, $this->student);
        $messages = $this->redirectMessages();
        $this->assertFalse($this->ask(5)['error']);
        $this->assertSame([(int)$this->teacher->id], array_map(static fn($m) => (int)$m->useridto, $messages->get_messages()));
        $this->setUser($tutor);
        $this->assertSame([], extension_requests::open_for((int)$tutor->id));
        $this->assert_refused('exterrordecide', $this->decide(true, '', $tutor));
        $this->assertSame(0, $this->extension());
    }

    /**
     * Nobody takes back the request of somebody else or answers the own one.
     */
    public function test_foreign_and_own_requests(): void {
        $this->ask(5, 'Private reason');
        $id = (int)$this->request()->id;
        $classmate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        foreach ([$classmate, $this->teacher] as $user) {
            $this->setUser($user);
            $this->assert_refused('exterroranswered', $this->call_service('local_studenthub_withdraw_request', ['id' => $id]));
        }
        $this->assertSame('Private reason', $this->request()->reason);

        // A student who also helps as a teacher sees all requests but the own one.
        $this->getDataGenerator()->enrol_user($this->student->id, $this->course->id, 'editingteacher');
        $this->ask(4, '', null, $classmate);
        $this->setUser($this->student);
        $open = extension_requests::open_for((int)$this->student->id);
        $this->assertSame([(int)$classmate->id], array_map(static fn($row) => (int)$row->userid, array_values($open)));
        $this->assert_refused('exterrordecide', $this->decide(true, '', $this->student));
        $this->assertSame(0, $this->extension());
    }

    /**
     * The date of a group counts for its members: for the days on offer, the request and the answer.
     */
    public function test_exception_for_a_group(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $this->student);
        $classmate = $generator->create_and_enrol($this->course, 'student');
        $own = time() + 10 * DAYSECS;
        $DB->insert_record('assign_overrides', ['assignid' => $this->assign->id, 'groupid' => $group->id, 'sortorder' => 1,
            'duedate' => $own]);
        // Before the date of the group, more time would be less.
        $this->assert_refused('exterrordate', $this->ask(9));
        $this->assertFalse($this->ask(12)['error']);
        $this->assertFalse($this->ask(9, '', null, $classmate)['error']);
        $this->setUser($this->teacher);
        $due = array_column((new grading_queue())->export((int)$this->teacher->id, [])['requests'], 'due');
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $this->assertEqualsCanonicalizing([userdate($own, $format), userdate($this->assign->duedate, $format)], $due);
        $this->assert_refused('exterrorgrant', $this->decide(true, extension_requests::day(time() + 9 * DAYSECS)));
        $this->assertFalse($this->decide(true)['error']);
        $this->assertSame(extension_requests::day(time() + 12 * DAYSECS), extension_requests::day($this->extension()));
    }

    /**
     * The teacher moves or removes the deadline while a request waits.
     */
    public function test_deadline_changed_meanwhile(): void {
        global $DB;
        $this->ask(5);
        $request = function (int $due) use ($DB): array {
            $DB->set_field('assign', 'duedate', $due, ['id' => $this->assign->id]);
            $this->setUser($this->teacher);
            return (new grading_queue())->export((int)$this->teacher->id, [])['requests'][0];
        };
        $this->assertFalse($request((int)$this->assign->duedate)['late']);

        // Now everybody has more time than was asked for.
        $later = $request(time() + 8 * DAYSECS);
        $this->assertTrue($later['late']);
        $this->assertStringNotContainsString('extapprove"', $this->render_queue(['hasrequests' => true, 'requests' => [$later]]));
        $this->assert_refused('exterrorgrant', $this->decide(true));
        $this->assertSame([extension_requests::OPEN, 0], [(int)$this->request()->status, $this->extension()]);

        // Without a deadline, no date from 1970 is shown.
        $none = $request(0);
        $html = $this->render_queue(['hasrequests' => true, 'requests' => [$none]]);
        $this->assertStringNotContainsString(userdate(0, get_string('strftimedatetimeshort', 'langconfig')), $html);
        $this->assertStringContainsString($none['wanted'], $html);

        $request(time() + 3 * DAYSECS);
        $this->assertFalse($this->decide(true)['error']);
        $this->assertSame((int)$this->request()->requesteddate, $this->extension());
    }

    /**
     * Two teachers answer the same request: the first answer stays, and the student is told once.
     */
    public function test_two_teachers(): void {
        $second = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->ask(5);
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        $this->assertFalse($this->decide(true)['error']);
        $extension = $this->extension();
        $later = extension_requests::day(time() + 20 * DAYSECS);
        $this->assert_refused('exterroranswered', $this->decide(true, $later, $second));
        $this->assert_refused('exterroranswered', $this->decide(false, '', $second));
        $row = $this->request();
        $this->assertSame([$extension, (int)$this->teacher->id], [$this->extension(), (int)$row->deciderid]);
        $this->assertCount(1, $messages->get_messages());
        $this->assertCount(1, array_filter($events->get_events(), static fn($e) => $e instanceof event\extension_request_decided));
    }

    /**
     * Student and teacher live in different time zones: the day in the field of the teacher means the date asked for.
     */
    public function test_time_zones(): void {
        global $DB;
        $DB->set_field('user', 'timezone', 'Pacific/Auckland', ['id' => $this->student->id]);
        $DB->set_field('user', 'timezone', 'America/Los_Angeles', ['id' => $this->teacher->id]);
        $this->student = $DB->get_record('user', ['id' => $this->student->id]);
        $this->teacher = $DB->get_record('user', ['id' => $this->teacher->id]);
        $messages = $this->redirectMessages();
        $this->assertFalse($this->ask(5)['error']);
        $wanted = (int)$this->request()->requesteddate;
        $format = get_string('strftimedatetime', 'langconfig');
        $asked = $messages->get_messages()[0]->fullmessage;
        $this->assertStringContainsString(userdate($wanted, $format, 'America/Los_Angeles'), $asked);
        $this->setUser($this->teacher);
        $item = (new grading_queue())->export((int)$this->teacher->id, [])['requests'][0];
        $this->assertFalse($this->decide(true, $item['value'])['error']);
        $this->assertSame($wanted, $this->extension());
        $told = $messages->get_messages()[1]->fullmessage;
        $this->assertStringContainsString(userdate($wanted, $format, 'Pacific/Auckland'), $told);
    }
}
