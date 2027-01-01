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

namespace local_studenthub\local;

/**
 * Requests of students for more time on an assignment, and the answers of their teachers.
 *
 * There is one row per student and assignment. It holds the last request and counts how often somebody has asked.
 * An approved date is stored by the assignment itself, as an extension in assign_user_flags. The row only remembers
 * what was asked and answered, so nothing is lost when it is deleted or when the hub is uninstalled.
 *
 * Every rule about who may ask and who may answer is here, for the page, the web services and the notifications.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class extension_requests {
    /** @var string Table with the requests. */
    public const TABLE = 'local_studenthub_requests';

    /** @var string Table with the courses that have their own setting. */
    public const COURSETABLE = 'local_studenthub_course';

    /** @var int Waiting for an answer. */
    public const OPEN = 0;

    /** @var int Answered with a new date. */
    public const APPROVED = 1;

    /** @var int Answered with no. */
    public const DECLINED = 2;

    /** @var int Taken back by the student. */
    public const WITHDRAWN = 3;

    /** @var int Days after the deadline in which a student can still ask. The timeline shows overdue work as long. */
    public const LATE_DAYS = 14;

    /** @var int Days a student can ask for at most, counted from the deadline or from today if it has passed. */
    public const MAX_DAYS = 60;

    /** @var int Requests per student and assignment, so that asking and taking back does not flood the teachers. */
    public const MAX_ASKS = 3;

    /** @var int Longest explanation. */
    public const REASON_MAX = 500;

    /** @var int Requests read for one teacher at most. */
    private const QUEUE_MAX = 200;

    /** @var int Teachers who get a notification at most. */
    private const NOTIFY_MAX = 20;

    /**
     * Whether students of a course can ask for more time.
     *
     * Requests are answered in the grading queue. Without that widget nobody would see them, so there are none.
     *
     * @param int $courseid
     * @return bool
     */
    public static function enabled_in(int $courseid): bool {
        if (!config::enabled() || !config::bool('extensionrequests')) {
            return false;
        }
        if (in_array('grading_queue', layout::blueprint('teacher')['disabled'], true)) {
            return false;
        }
        return self::course_allows($courseid);
    }

    /**
     * The choice in the settings of a course, on until somebody switches it off.
     *
     * @param int $courseid
     * @return bool
     */
    public static function course_allows(int $courseid): bool {
        global $DB;
        $own = $DB->get_field(self::COURSETABLE, 'extensions', ['courseid' => $courseid]);
        return $own === false || (int)$own === 1;
    }

    /**
     * Stores the choice made in the settings of a course.
     *
     * @param int $courseid
     * @param bool $enabled
     * @return void
     */
    public static function set_course(int $courseid, bool $enabled): void {
        global $DB;
        $id = $DB->get_field(self::COURSETABLE, 'id', ['courseid' => $courseid]);
        if ($id) {
            $DB->set_field(self::COURSETABLE, 'extensions', (int)$enabled, ['id' => $id]);
        } else if (!$enabled) {
            // Courses without a row allow requests, so only the exception is stored.
            $DB->insert_record(self::COURSETABLE, ['courseid' => $courseid, 'extensions' => 0]);
        }
    }

    /**
     * The assignment of a course module, as seen by a user.
     *
     * @param int $cmid
     * @param int $userid
     * @return array{\assign, \cm_info}
     */
    public static function assignment(int $cmid, int $userid): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign', 0, $userid);
        return [new \assign($cm->context, $cm, $course), $cm];
    }

    /**
     * The date until which a student has to submit, with exceptions and an extension.
     *
     * @param \assign $assign
     * @param int $userid
     * @return int 0 without a due date.
     */
    public static function effective_due(\assign $assign, int $userid): int {
        // Without this call the assignment knows nothing of dates set for one group or one person.
        $assign->update_effective_access($userid);
        $due = (int)$assign->get_instance($userid)->duedate;
        return $due ? max($due, self::extension($assign, $userid)) : 0;
    }

    /**
     * The extension of a student.
     *
     * @param \assign $assign
     * @param int $userid
     * @return int 0 without an extension.
     */
    public static function extension(\assign $assign, int $userid): int {
        $flags = $assign->get_user_flags($userid, false);
        return $flags ? (int)$flags->extensionduedate : 0;
    }

    /**
     * The last request of a student for an assignment.
     *
     * @param int $assignid
     * @param int $userid
     * @return \stdClass|null
     */
    public static function find(int $assignid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['assignid' => $assignid, 'userid' => $userid]) ?: null;
    }

    /**
     * Whether a student can ask for more time now.
     *
     * Left out are assignments where a request makes no sense or gives something away: without a due date or nothing to
     * submit, with a group submission (an extension belongs to one person), and with anonymous submissions, because the
     * request would show the teacher who is behind them.
     *
     * @param \assign $assign
     * @param \cm_info $cm Course module as seen by the student.
     * @param int $userid
     * @param \stdClass|null $last The last request, if there is one.
     * @return bool
     */
    public static function can_ask(\assign $assign, \cm_info $cm, int $userid, ?\stdClass $last): bool {
        if ($last && ((int)$last->asks >= self::MAX_ASKS || in_array((int)$last->status, [self::OPEN, self::DECLINED], true))) {
            return false;
        }
        $due = self::effective_due($assign, $userid);
        $instance = $assign->get_instance($userid);
        if (
            !$due || $due < time() - self::LATE_DAYS * DAYSECS || (int)$instance->allowsubmissionsfromdate > time() ||
                $instance->teamsubmission || $assign->is_blind_marking() || !$assign->is_any_submission_plugin_enabled()
        ) {
            return false;
        }
        if (
            !$cm->uservisible || !self::enabled_in((int)$cm->course) ||
                !has_capability('local/studenthub:requestextension', $cm->context, $userid) ||
                !has_capability('mod/assign:submit', $cm->context, $userid) ||
                !is_enrolled($cm->context, $userid, '', true)
        ) {
            return false;
        }
        $flags = $assign->get_user_flags($userid, false);
        $submission = $assign->get_user_submission($userid, false);
        return !($flags && $flags->locked) && !($submission && $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED);
    }

    /**
     * First and last day a student can choose, and the one the form starts with.
     *
     * @param int $due The present deadline.
     * @return array{min: string, max: string, value: string} Days as in a date field, in the time zone of the current user.
     */
    public static function days(int $due): array {
        $base = max($due, time());
        return [
            'min' => self::day($base + DAYSECS),
            'max' => self::day($base + self::MAX_DAYS * DAYSECS),
            'value' => self::day($base + 3 * DAYSECS),
        ];
    }

    /**
     * A time as the value of a date field, in the time zone of the current user.
     *
     * @param int $time
     * @return string
     */
    public static function day(int $time): string {
        return (new \DateTimeImmutable("@$time"))->setTimezone(\core_date::get_user_timezone_object())->format('Y-m-d');
    }

    /**
     * Turns the day from a date field into a time.
     *
     * The time of day is that of the present deadline: who has to submit at 23:59 also gets 23:59 on the new day.
     *
     * @param string $day Year, month and day, as sent by a date field.
     * @param int $like A time whose time of day is used.
     * @return int
     * @throws \moodle_exception
     */
    public static function day_to_time(string $day, int $like): int {
        $zone = \core_date::get_user_timezone_object();
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone);
        // PHP turns 31 February into March without an error, so the result is compared with the text.
        if (!$date || $date->format('Y-m-d') !== $day) {
            throw new \moodle_exception('exterrordate', 'local_studenthub');
        }
        $clock = (new \DateTimeImmutable("@$like"))->setTimezone($zone);
        return $date->setTime((int)$clock->format('G'), (int)$clock->format('i'), (int)$clock->format('s'))->getTimestamp();
    }

    /**
     * Stores the request of the current user and tells the teachers.
     *
     * @param int $cmid
     * @param string $day
     * @param string $reason Plain text, may be empty.
     * @return \stdClass The request.
     * @throws \moodle_exception
     */
    public static function ask(int $cmid, string $day, string $reason): \stdClass {
        global $DB, $USER;
        $userid = (int)$USER->id;
        [$assign, $cm] = self::assignment($cmid, $userid);
        $reason = trim(fix_utf8($reason));
        if (\core_text::strlen($reason) > self::REASON_MAX) {
            throw new \moodle_exception('exterrorreason', 'local_studenthub', '', self::REASON_MAX);
        }
        // Two clicks or two windows must not store two requests or tell the teachers twice.
        $lock = self::lock("ask_{$cm->instance}_{$userid}");
        try {
            $last = self::find((int)$cm->instance, $userid);
            $due = self::effective_due($assign, $userid);
            $wanted = self::day_to_time($day, $due);
            if ($last && (int)$last->status === self::OPEN && (int)$last->requesteddate === $wanted && $last->reason === $reason) {
                // The same request again: the answer to the first one was lost on the way.
                return $last;
            }
            if (!self::can_ask($assign, $cm, $userid, $last)) {
                throw new \moodle_exception('exterrorask', 'local_studenthub');
            }
            if ($wanted <= max($due, time()) || $wanted > max($due, time()) + (self::MAX_DAYS + 1) * DAYSECS) {
                throw new \moodle_exception('exterrordate', 'local_studenthub');
            }
            $teachers = self::deciders($cm, $userid);
            if (!$teachers) {
                throw new \moodle_exception('exterrornobody', 'local_studenthub');
            }
            $row = (object)[
                'courseid' => (int)$cm->course,
                'assignid' => (int)$cm->instance,
                'userid' => $userid,
                'status' => self::OPEN,
                'requesteddate' => $wanted,
                'granteddate' => 0,
                'reason' => $reason,
                'asks' => $last ? (int)$last->asks + 1 : 1,
                'deciderid' => 0,
                'timecreated' => time(),
                'timemodified' => time(),
            ];
            if ($last) {
                $row->id = (int)$last->id;
                $DB->update_record(self::TABLE, $row);
            } else {
                $row->id = (int)$DB->insert_record(self::TABLE, $row);
            }
        } finally {
            $lock->release();
        }
        \local_studenthub\event\extension_requested::fire($cm->context->id, ['requestid' => $row->id], $userid);
        extension_messages::requested($row, $cm, $teachers);
        return $row;
    }

    /**
     * Takes back an open request of the current user.
     *
     * @param int $id
     * @return void
     * @throws \moodle_exception
     */
    public static function withdraw(int $id): void {
        global $DB, $USER;
        $lock = self::lock("decide_$id");
        try {
            $row = $DB->get_record(self::TABLE, ['id' => $id, 'userid' => $USER->id]);
            if (!$row || (int)$row->status !== self::OPEN) {
                throw new \moodle_exception('exterroranswered', 'local_studenthub');
            }
            // The explanation goes at once, the row stays because it counts how often somebody has asked.
            $DB->update_record(self::TABLE, ['id' => $id, 'status' => self::WITHDRAWN, 'reason' => '', 'timemodified' => time()]);
        } finally {
            $lock->release();
        }
        $cm = get_coursemodule_from_instance('assign', $row->assignid, $row->courseid, false, MUST_EXIST);
        \local_studenthub\event\extension_request_withdrawn::fire(
            \context_module::instance($cm->id)->id,
            ['requestid' => $id],
            (int)$USER->id
        );
    }

    /**
     * Answers a request as the current user.
     *
     * @param int $id
     * @param bool $approve
     * @param string $day Another day than the one asked for, empty to take that.
     * @return \stdClass The request with the answer.
     * @throws \moodle_exception
     */
    public static function decide(int $id, bool $approve, string $day = ''): \stdClass {
        global $DB, $USER;
        $lock = self::lock("decide_$id");
        try {
            $row = $DB->get_record(self::TABLE, ['id' => $id]);
            $cm = $row ? self::module((int)$row->courseid, (int)$row->assignid, (int)$USER->id) : null;
            // Somebody who may not answer learns nothing about the request, not even whether it exists.
            if (!$cm || !self::can_decide($cm, (int)$row->userid, (int)$USER->id)) {
                throw new \moodle_exception('exterrordecide', 'local_studenthub');
            }
            if ((int)$row->status !== self::OPEN) {
                throw new \moodle_exception('exterroranswered', 'local_studenthub');
            }
            $row->status = $approve ? self::APPROVED : self::DECLINED;
            $row->deciderid = (int)$USER->id;
            $row->timemodified = time();
            if (!$approve) {
                $DB->update_record(self::TABLE, $row);
            } else {
                [$assign] = self::assignment((int)$cm->id, (int)$USER->id);
                $row->granteddate = $day === '' ? (int)$row->requesteddate : self::day_to_time($day, (int)$row->requesteddate);
                if (
                    $row->granteddate <= max(time(), self::effective_due($assign, (int)$row->userid)) ||
                        $row->granteddate > time() + YEARSECS
                ) {
                    throw new \moodle_exception('exterrorgrant', 'local_studenthub');
                }
                $transaction = $DB->start_delegated_transaction();
                try {
                    // First the row, then the extension: the observer of extension_granted then finds it answered.
                    $DB->update_record(self::TABLE, $row);
                    if (!$assign->save_user_extension((int)$row->userid, $row->granteddate)) {
                        throw new \moodle_exception('exterrorgrant', 'local_studenthub');
                    }
                    $transaction->allow_commit();
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                }
            }
        } finally {
            $lock->release();
        }
        \local_studenthub\event\extension_request_decided::fire(
            $cm->context->id,
            ['requestid' => $id, 'approved' => $approve],
            (int)$row->userid
        );
        extension_messages::decided($row, $cm);
        return $row;
    }

    /**
     * Closes an open request after a teacher has granted an extension on the pages of the assignment.
     *
     * @param int $assignid
     * @param int $userid
     * @param int $teacherid
     * @return void
     */
    public static function granted_elsewhere(int $assignid, int $userid, int $teacherid): void {
        global $DB;
        $row = self::find($assignid, $userid);
        if (!$row || (int)$row->status !== self::OPEN) {
            return;
        }
        $date = (int)$DB->get_field('assign_user_flags', 'extensionduedate', ['assignment' => $assignid, 'userid' => $userid]);
        // The same event is sent when an extension is removed.
        if ($date > time()) {
            $DB->update_record(self::TABLE, ['id' => $row->id, 'status' => self::APPROVED, 'granteddate' => $date,
                'deciderid' => $teacherid, 'timemodified' => time()]);
        }
    }

    /**
     * Open requests a teacher can answer, the oldest first.
     *
     * Requests of people who have submitted in the meantime or left the course are not shown.
     *
     * @param int $teacherid
     * @return \stdClass[] Requests with the fields of the name, and the course module in cm.
     */
    public static function open_for(int $teacherid): array {
        global $DB;
        $courseids = teacher_data::courses($teacherid);
        if (!$courseids || !config::bool('extensionrequests')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        // The conditions about the student are those of can_decide(), here for all requests at once.
        $rows = $DB->get_records_sql(
            "SELECT r.* $names
               FROM {local_studenthub_requests} r
               JOIN {user} u ON u.id = r.userid AND u.deleted = 0 AND u.suspended = 0
               JOIN {assign} a ON a.id = r.assignid AND (a.blindmarking = 0 OR a.revealidentities = 1)
              WHERE r.courseid $insql AND r.status = :open AND r.userid <> :teacherid
                    AND NOT EXISTS (SELECT 1
                                      FROM {assign_submission} s
                                     WHERE s.assignment = r.assignid AND s.userid = r.userid
                                           AND s.latest = 1 AND s.status = :submitted)
                    AND EXISTS (SELECT 1
                                  FROM {user_enrolments} ue
                                  JOIN {enrol} e ON e.id = ue.enrolid
                                 WHERE ue.userid = r.userid AND e.courseid = r.courseid
                                       AND ue.status = :active AND e.status = :enabled
                                       AND ue.timestart <= :now1 AND (ue.timeend = 0 OR ue.timeend > :now2))
           ORDER BY r.timecreated, r.id",
            $params + ['open' => self::OPEN, 'teacherid' => $teacherid, 'submitted' => 'submitted',
                'active' => ENROL_USER_ACTIVE, 'enabled' => ENROL_INSTANCE_ENABLED, 'now1' => time(), 'now2' => time()]
        );
        $out = [];
        $modules = [];
        foreach ($rows as $row) {
            $assignid = (int)$row->assignid;
            if (!array_key_exists($assignid, $modules)) {
                $cm = self::module((int)$row->courseid, $assignid, $teacherid);
                $modules[$assignid] = $cm && self::may_answer($cm, $teacherid) ? [$cm, self::students($cm, $teacherid)] : null;
            }
            [$cm, $students] = $modules[$assignid] ?? [null, null];
            if ($cm && ($students === null || isset($students[(int)$row->userid]))) {
                $row->cm = $cm;
                $out[(int)$row->id] = $row;
            }
            // The limit counts what the teacher sees. In the query, requests of other groups would use it up.
            if (count($out) >= self::QUEUE_MAX) {
                break;
            }
        }
        return $out;
    }

    /**
     * Whether a teacher may answer the request of a student.
     *
     * @param \cm_info $cm Course module as seen by the teacher.
     * @param int $studentid
     * @param int $teacherid
     * @return bool
     */
    public static function can_decide(\cm_info $cm, int $studentid, int $teacherid): bool {
        global $DB;
        if (
            $studentid === $teacherid || !self::may_answer($cm, $teacherid) ||
                !is_enrolled($cm->context, $studentid, '', true)
        ) {
            return false;
        }
        // Anonymous submissions may have been switched on after the request was made.
        $anonymous = $DB->get_record('assign', ['id' => $cm->instance], 'blindmarking, revealidentities');
        if (!$anonymous || ($anonymous->blindmarking && !$anonymous->revealidentities)) {
            return false;
        }
        $students = self::students($cm, $teacherid);
        return $students === null || isset($students[$studentid]);
    }

    /**
     * Whether a teacher has the rights to grant extensions in an assignment, whoever asks.
     *
     * @param \cm_info $cm Course module as seen by the teacher.
     * @param int $teacherid
     * @return bool
     */
    private static function may_answer(\cm_info $cm, int $teacherid): bool {
        return $cm->uservisible &&
            has_capability('local/studenthub:viewteacher', \context_course::instance((int)$cm->course), $teacherid) &&
            has_capability('mod/assign:grantextension', $cm->context, $teacherid);
    }

    /**
     * People a teacher sees in an assignment with separate groups.
     *
     * Without a common group nobody is seen. That includes people who are in no group at all.
     *
     * @param \cm_info $cm
     * @param int $teacherid
     * @return array|null User ids as keys, null without a limit.
     */
    private static function students(\cm_info $cm, int $teacherid): ?array {
        global $DB;
        if (
            (int)groups_get_activity_groupmode($cm) !== SEPARATEGROUPS ||
                has_capability('moodle/site:accessallgroups', $cm->context, $teacherid)
        ) {
            return null;
        }
        $groups = groups_get_all_groups((int)$cm->course, $teacherid, (int)$cm->groupingid, 'g.*', false, true);
        [$insql, $params] = $DB->get_in_or_equal(array_keys($groups), SQL_PARAMS_NAMED, 'g', true, 0);
        return $DB->get_records_select_menu('groups_members', "groupid $insql", $params, '', 'DISTINCT userid, userid AS id');
    }

    /**
     * Deletes the requests that match, for example those of a deleted course.
     *
     * @param array $conditions Column and value.
     * @return void
     */
    public static function delete(array $conditions): void {
        global $DB;
        $DB->delete_records(self::TABLE, $conditions);
    }

    /**
     * Deletes requests that are older than the retention period, with their explanations.
     *
     * @return int Number of deleted requests.
     */
    public static function delete_old(): int {
        global $DB;
        $before = time() - max(1, config::int('requestdays')) * DAYSECS;
        $count = $DB->count_records_select(self::TABLE, 'timemodified < :before', ['before' => $before]);
        $DB->delete_records_select(self::TABLE, 'timemodified < :before', ['before' => $before]);
        return $count;
    }

    /**
     * The course module of an assignment, as seen by a user.
     *
     * @param int $courseid
     * @param int $assignid
     * @param int $userid
     * @return \cm_info|null Null when the assignment or the course is gone.
     */
    private static function module(int $courseid, int $assignid, int $userid): ?\cm_info {
        return get_fast_modinfo($courseid, $userid)->get_instances_of('assign')[$assignid] ?? null;
    }

    /**
     * Teachers who can answer a request, with the whole user record for the notification.
     *
     * @param \cm_info $cm
     * @param int $studentid
     * @return \stdClass[]
     */
    private static function deciders(\cm_info $cm, int $studentid): array {
        $out = [];
        foreach (get_enrolled_users($cm->context, 'mod/assign:grantextension', 0, 'u.*', 'u.id', 0, 0, true) as $teacher) {
            $own = self::module((int)$cm->course, (int)$cm->instance, (int)$teacher->id);
            if ($own && self::can_decide($own, $studentid, (int)$teacher->id)) {
                $out[] = $teacher;
            }
            if (count($out) >= self::NOTIFY_MAX) {
                break;
            }
        }
        return $out;
    }

    /**
     * Takes a lock.
     *
     * @param string $key
     * @return \core\lock\lock
     * @throws \moodle_exception
     */
    private static function lock(string $key): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('local_studenthub')->get_lock($key, 10);
        if (!$lock) {
            throw new \moodle_exception('exterrorbusy', 'local_studenthub');
        }
        return $lock;
    }
}
