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
 * Data of the Teacher view: grading queue, course figures, engagement and inactive students.
 *
 * Course figures are cached per course in the application cache, so all teachers of a course share them,
 * and they are purged when a submission or grade arrives in that course. Engagement figures are calculated
 * by the scheduled task and read from the cache.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_data {
    /** @var int Courses shown at most. */
    public const MAX_COURSES = 30;

    /** @var string[] Engagement dimensions in radar order. */
    public const DIMENSIONS = ['completion', 'forum', 'quiz', 'attendance', 'ontime'];

    /** @var string[] Capabilities needed in a course to message its inactive students. */
    public const MESSAGE_CAPABILITIES = ['local/studenthub:messageinactive', 'moodle/site:sendmessage',
        'moodle/course:bulkmessaging'];

    /**
     * Courses in which the user teaches, most recently used first.
     *
     * @param int $userid
     * @return int[]
     */
    public static function courses(int $userid): array {
        global $DB;
        $ids = views::courses_with($userid, 'local/studenthub:viewteacher');
        $last = $DB->get_records_menu('user_lastaccess', ['userid' => $userid], '', 'courseid, timeaccess');
        usort($ids, static fn($a, $b) => ((int)($last[$b] ?? 0)) <=> ((int)($last[$a] ?? 0)));
        return array_slice($ids, 0, self::MAX_COURSES);
    }

    /**
     * Ids of the roles whose members are graded learners ($CFG->gradebookroles).
     *
     * @return int[]
     */
    public static function learner_roles(): array {
        global $CFG;
        return array_values(array_filter(array_map('intval', explode(',', (string)($CFG->gradebookroles ?? '')))));
    }

    /**
     * Figures of courses, from the cache or calculated together for the missing ones.
     *
     * @param int[] $courseids
     * @param int[]|null $groupids Only members of these groups, never cached; null for everybody.
     * @return array<int, array> Course id to students, percent, pending, inactive and per-assignment queue.
     */
    public static function course_figures(array $courseids, ?array $groupids = null): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $cache = \cache::make('local_studenthub', 'teacher_queues');
        $found = $groupids === null ? array_filter($cache->get_many($courseids), 'is_array') : [];
        $missing = array_values(array_diff($courseids, array_keys($found)));
        if (!$missing) {
            return $found;
        }
        $roles = self::learner_roles() ?: [0];
        [$cinsql, $cparams] = $DB->get_in_or_equal($missing, SQL_PARAMS_NAMED, 'c');
        [$rinsql, $rparams] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
        $members = '';
        if ($groupids !== null) {
            [$ginsql, $gparams] = $DB->get_in_or_equal($groupids ?: [0], SQL_PARAMS_NAMED, 'g');
            $members = " AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = ra.userid AND gm.groupid $ginsql)";
            $rparams += $gparams;
        }
        $students = $DB->get_records_sql_menu("SELECT ctx.instanceid, COUNT(DISTINCT ra.userid)
                                                 FROM {role_assignments} ra
                                                 JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                                                WHERE ctx.instanceid $cinsql AND ra.roleid $rinsql $members
                                             GROUP BY ctx.instanceid", ['level' => CONTEXT_COURSE] + $cparams + $rparams);
        $trackable = $DB->get_records_sql_menu("SELECT course, COUNT(1) FROM {course_modules}
                                                 WHERE course $cinsql AND completion > 0 AND visible = 1
                                                       AND deletioninprogress = 0
                                              GROUP BY course", $cparams);
        $done = $DB->get_records_sql_menu("SELECT cm.course, COUNT(1)
                                             FROM {course_modules_completion} cmc
                                             JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                                            WHERE cm.course $cinsql AND cm.completion > 0 AND cm.visible = 1
                                                  AND cm.deletioninprogress = 0 AND cmc.completionstate IN (1, 2)
                                                  AND EXISTS (SELECT 1 FROM {role_assignments} ra
                                                                JOIN {context} ctx ON ctx.id = ra.contextid
                                                               WHERE ctx.contextlevel = :level AND ctx.instanceid = cm.course
                                                                     AND ra.userid = cmc.userid AND ra.roleid $rinsql $members)
                                         GROUP BY cm.course", ['level' => CONTEXT_COURSE] + $cparams + $rparams);
        [$inactivesql, $iparams] = self::inactive_sql();
        $inactive = $DB->get_records_sql_menu(
            "SELECT ctx.instanceid, COUNT(DISTINCT ra.userid) $inactivesql
                    AND ctx.instanceid $cinsql AND ra.roleid $rinsql $members
           GROUP BY ctx.instanceid",
            $iparams + $cparams + $rparams
        );
        $queues = self::grading_counts($missing, null, $groupids);
        $new = [];
        foreach ($missing as $courseid) {
            $count = (int)($students[$courseid] ?? 0);
            $total = (int)($trackable[$courseid] ?? 0) * $count;
            $new[$courseid] = [
                'students' => $count,
                'percent' => $total ? (int)round(100 * (int)($done[$courseid] ?? 0) / $total) : null,
                'inactive' => (int)($inactive[$courseid] ?? 0),
                'queue' => $queues[$courseid] ?? [],
                'pending' => array_sum(array_column($queues[$courseid] ?? [], 'pending')),
            ];
        }
        if ($groupids === null) {
            $cache->set_many($new);
        }
        return $found + $new;
    }

    /**
     * FROM and WHERE of the students with an active enrolment who have not opened the course for some time.
     *
     * @return array{string, array} SQL with the aliases ra and ctx, ready for more conditions, and its parameters.
     */
    private static function inactive_sql(): array {
        return ["FROM {role_assignments} ra
                 JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                 JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.suspended = 0
            LEFT JOIN {user_lastaccess} ula ON ula.userid = ra.userid AND ula.courseid = ctx.instanceid
                WHERE (ula.id IS NULL OR ula.timeaccess < :since)
                      AND EXISTS (SELECT 1 FROM {user_enrolments} ue
                                    JOIN {enrol} e ON e.id = ue.enrolid
                                   WHERE e.courseid = ctx.instanceid AND ue.userid = ra.userid
                                         AND e.status = :enabled AND ue.status = :active
                                         AND ue.timestart < :now1
                                         AND (ue.timeend = 0 OR ue.timeend > :now2))", [
            'level' => CONTEXT_COURSE,
            'since' => time() - config::int('inactivedays') * DAYSECS,
            'enabled' => ENROL_INSTANCE_ENABLED,
            'active' => ENROL_USER_ACTIVE,
            'now1' => time() + 1,
            'now2' => time(),
        ]];
    }

    /**
     * Ids of the inactive students of several courses, with one query for all of them.
     *
     * @param int[] $courseids
     * @return array[] User ids by course id
     */
    private static function inactive_ids(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$cinsql, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
        [$rinsql, $rparams] = $DB->get_in_or_equal(self::learner_roles() ?: [0], SQL_PARAMS_NAMED, 'r');
        [$sql, $params] = self::inactive_sql();
        $rows = $DB->get_recordset_sql(
            "SELECT DISTINCT ctx.instanceid AS courseid, ra.userid $sql AND ctx.instanceid $cinsql AND ra.roleid $rinsql",
            $params + $cparams + $rparams
        );
        $ids = [];
        foreach ($rows as $row) {
            $ids[(int)$row->courseid][] = (int)$row->userid;
        }
        $rows->close();
        return $ids;
    }

    /**
     * Ungraded assignment submissions per assignment, one query for all courses.
     *
     * A submission waits for grading when it is the latest attempt, has been submitted, and has no grade or
     * a grade older than the submission.
     *
     * Like the grading table, it leaves out people without an active enrolment.
     *
     * @param int[] $courseids
     * @param int[]|null $assignids Only these assignments, null for all.
     * @param int[]|null $groupids Only members of these groups, null for everybody.
     * @return array<int, array[]> Course id to assignments with pending count, oldest submission and due date.
     */
    public static function grading_counts(array $courseids, ?array $assignids = null, ?array $groupids = null): array {
        global $DB;
        if (!$courseids || $assignids === [] || $groupids === []) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $only = '';
        if ($assignids !== null) {
            [$ainsql, $aparams] = $DB->get_in_or_equal($assignids, SQL_PARAMS_NAMED, 'a');
            $only .= " AND a.id $ainsql";
            $params += $aparams;
        }
        if ($groupids !== null) {
            [$ginsql, $gparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'g');
            $only .= " AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = s.userid AND gm.groupid $ginsql)";
            $params += $gparams;
        }
        $params += ['enabled' => ENROL_INSTANCE_ENABLED, 'active' => ENROL_USER_ACTIVE, 'now1' => time() + 1, 'now2' => time()];
        $rows = $DB->get_records_sql("SELECT a.id, a.course, a.name, a.duedate, COUNT(s.id) AS pending,
                                             MIN(s.timemodified) AS oldest
                                        FROM {assign} a
                                        JOIN {assign_submission} s ON s.assignment = a.id AND s.latest = 1
                                             AND s.status = 'submitted' AND s.userid <> 0
                                   LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid
                                             AND g.attemptnumber = s.attemptnumber
                                       WHERE a.course $insql $only
                                             AND (g.id IS NULL OR g.grade IS NULL OR g.grade < 0 OR g.timemodified < s.timemodified)
                                             AND EXISTS (SELECT 1 FROM {user_enrolments} ue
                                                           JOIN {enrol} e ON e.id = ue.enrolid
                                                          WHERE e.courseid = a.course AND ue.userid = s.userid
                                                                AND e.status = :enabled AND ue.status = :active
                                                                AND ue.timestart < :now1
                                                                AND (ue.timeend = 0 OR ue.timeend > :now2))
                                    GROUP BY a.id, a.course, a.name, a.duedate", $params);
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row->course][] = ['assignid' => (int)$row->id, 'name' => (string)$row->name,
                'duedate' => (int)$row->duedate, 'pending' => (int)$row->pending, 'oldest' => (int)$row->oldest];
        }
        return $out;
    }

    /**
     * Replaces the figures of assignments with separate groups by those of the groups the user may see.
     *
     * The cached figures cover the whole course.
     *
     * @param int $courseid
     * @param int $userid
     * @param array[] $entries Entries of grading_counts() keyed by assignment id.
     * @param \cm_info[] $cms Course modules keyed by assignment id.
     * @return array[]
     */
    private static function limit_to_groups(int $courseid, int $userid, array $entries, array $cms): array {
        $limited = [];
        foreach (array_keys($entries) as $assignid) {
            $cm = $cms[$assignid];
            if (
                groups_get_activity_groupmode($cm) != SEPARATEGROUPS ||
                    has_capability('moodle/site:accessallgroups', \context_module::instance($cm->id), $userid)
            ) {
                continue;
            }
            // One query for all assignments of the same grouping.
            $limited[(int)$cm->groupingid][] = $assignid;
            unset($entries[$assignid]);
        }
        foreach ($limited as $groupingid => $assignids) {
            $groupids = self::own_groups($courseid, $userid, $groupingid);
            $entries += array_column(self::grading_counts([$courseid], $assignids, $groupids)[$courseid] ?? [], null, 'assignid');
        }
        return $entries;
    }

    /**
     * The grading queue across courses, filtered to assignments and learners the user may grade.
     *
     * @param int $userid
     * @return array{items: array[], total: int, courses: int, oldest: int}
     */
    public static function queue(int $userid): array {
        $items = [];
        foreach (self::course_figures(self::courses($userid)) as $courseid => $figures) {
            if (!$figures['queue']) {
                continue;
            }
            $modinfo = get_fast_modinfo($courseid, $userid);
            $instances = $modinfo->get_instances_of('assign');
            $entries = array_filter(
                array_column($figures['queue'], null, 'assignid'),
                static fn(array $entry): bool => isset($instances[$entry['assignid']]) &&
                    $instances[$entry['assignid']]->uservisible &&
                    has_capability('mod/assign:grade', $instances[$entry['assignid']]->context, $userid)
            );
            foreach (self::limit_to_groups($courseid, $userid, $entries, $instances) as $entry) {
                $cm = $instances[$entry['assignid']];
                $items[] = $entry + [
                    'course' => format_string($modinfo->get_course()->fullname, true, ['escape' => false]),
                    'courseid' => $courseid,
                    'activity' => $cm->get_formatted_name(['escape' => false]),
                    'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grader']))->out(false),
                    'overdue' => $entry['duedate'] && $entry['duedate'] < time(),
                ];
            }
        }
        // Oldest due date first; assignments without a due date after those with one.
        $rank = static fn(array $item): array => [$item['duedate'] ?: PHP_INT_MAX, -$item['pending']];
        usort($items, static fn($a, $b) => $rank($a) <=> $rank($b));
        return [
            'items' => $items,
            'total' => array_sum(array_column($items, 'pending')),
            'courses' => count(array_unique(array_column($items, 'courseid'))),
            'oldest' => $items ? min(array_column($items, 'oldest')) : 0,
        ];
    }

    /**
     * Engagement figures of a course, calculated from the database. Used by the task, never by a page.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array<string, int|null> Dimension to percent of students, null where the course has no such activity.
     */
    public static function compute_engagement(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $roles = self::learner_roles() ?: [0];
        [$rinsql, $rparams] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
        $context = \context_course::instance($courseid);
        $students = $DB->get_fieldset_sql("SELECT DISTINCT ra.userid FROM {role_assignments} ra
                                            WHERE ra.contextid = :ctx AND ra.roleid $rinsql", ['ctx' => $context->id] + $rparams);
        $count = count($students);
        $out = array_fill_keys(self::DIMENSIONS, null);
        if (!$count) {
            return $out;
        }
        $month = $now - 30 * DAYSECS;
        $figures = self::course_figures([$courseid])[$courseid];
        $out['completion'] = $figures['percent'];
        $stu = "SELECT ra.userid FROM {role_assignments} ra WHERE ra.contextid = :ctx2 AND ra.roleid $rinsql";
        $base = ['ctx2' => $context->id] + $rparams;
        if ($DB->record_exists('forum', ['course' => $courseid])) {
            $posted = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT p.userid) FROM {forum_posts} p
                                                JOIN {forum_discussions} d ON d.id = p.discussion
                                               WHERE d.course = :course AND p.created > :since AND p.userid IN ($stu)",
                ['course' => $courseid, 'since' => $month] + $base
            );
            $out['forum'] = (int)round(100 * $posted / $count);
        }
        if ($DB->record_exists('quiz', ['course' => $courseid])) {
            $attempted = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT qa.userid) FROM {quiz_attempts} qa
                                                   JOIN {quiz} q ON q.id = qa.quiz
                                                  WHERE q.course = :course AND qa.timestart > :since AND qa.preview = 0
                                                        AND qa.userid IN ($stu)",
                ['course' => $courseid, 'since' => $month] + $base
            );
            $out['quiz'] = (int)round(100 * $attempted / $count);
        }
        $present = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {user_lastaccess}
                                            WHERE courseid = :course AND timeaccess > :since AND userid IN ($stu)",
            ['course' => $courseid, 'since' => $now - 7 * DAYSECS] + $base
        );
        $out['attendance'] = (int)round(100 * $present / $count);
        $out['ontime'] = self::ontime($courseid, $month, $stu, $base);
        return $out;
    }

    /**
     * Share of the submissions of the last weeks that came in time, with the due date of each student.
     *
     * An extension counts first, then an exception for the student, then the first one for a group of the student.
     *
     * @param int $courseid Course id.
     * @param int $since Submissions after this time.
     * @param string $students Query for the ids of the students.
     * @param array $params Parameters of that query.
     * @return int|null Percent, null without submissions.
     */
    private static function ontime(int $courseid, int $since, string $students, array $params): ?int {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT s.id, s.assignment, s.userid, s.timemodified, a.duedate, uo.id AS userexception,
                    uo.duedate AS userdue, f.extensionduedate
               FROM {assign_submission} s
               JOIN {assign} a ON a.id = s.assignment
          LEFT JOIN {assign_overrides} uo ON uo.assignid = a.id AND uo.userid = s.userid
          LEFT JOIN {assign_user_flags} f ON f.assignment = a.id AND f.userid = s.userid
              WHERE a.course = :course AND s.status = 'submitted' AND s.latest = 1
                    AND s.timemodified > :since AND s.userid IN ($students)",
            ['course' => $courseid, 'since' => $since] + $params
        );
        if (!$rows) {
            return null;
        }
        $groupdue = [];
        $overrides = $DB->get_recordset_sql(
            "SELECT o.id, o.assignid, gm.userid, o.duedate
               FROM {assign_overrides} o
               JOIN {assign} a ON a.id = o.assignid
               JOIN {groups_members} gm ON gm.groupid = o.groupid
              WHERE a.course = :course
           ORDER BY o.sortorder, o.id",
            ['course' => $courseid]
        );
        foreach ($overrides as $override) {
            $groupdue[$override->assignid][$override->userid] ??= [$override->duedate];
        }
        $overrides->close();
        $ontime = 0;
        foreach ($rows as $row) {
            $exception = $row->userexception ? $row->userdue : ($groupdue[$row->assignment][$row->userid][0] ?? null);
            $due = (int)($exception ?? $row->duedate);
            $due = $due ? max($due, (int)$row->extensionduedate) : 0;
            $ontime += !$due || $row->timemodified <= $due ? 1 : 0;
        }
        return (int)round(100 * $ontime / count($rows));
    }

    /**
     * Engagement of the user's courses from the cache, averaged; courses not yet calculated are queued.
     *
     * @param int $userid
     * @return array{dimensions: array, inactive: int, courses: array[], pending: bool, limited: bool} Limited: the user sees
     *     only groups in one of the courses, but the dimensions cover all students.
     */
    public static function engagement(int $userid): array {
        $courseids = self::courses($userid);
        $cache = \cache::make('local_studenthub', 'course_engagement');
        $values = $cache->get_many($courseids);
        $sums = array_fill_keys(self::DIMENSIONS, []);
        $pending = false;
        foreach ($courseids as $courseid) {
            $entry = $values[$courseid] ?? false;
            if (!is_array($entry)) {
                $pending = true;
                $task = new \local_studenthub\task\compute_course_engagement();
                $task->set_custom_data(['courseid' => $courseid]);
                // Identical tasks are queued once, however many teachers open the page.
                \core\task\manager::queue_adhoc_task($task, true);
                continue;
            }
            foreach (self::DIMENSIONS as $dimension) {
                if ($entry[$dimension] !== null) {
                    $sums[$dimension][] = (int)$entry[$dimension];
                }
            }
        }
        $dimensions = [];
        foreach (self::DIMENSIONS as $dimension) {
            $dimensions[] = ['key' => $dimension, 'label' => get_string('dim_' . $dimension, 'local_studenthub'),
                'value' => $sums[$dimension] ? (int)round(array_sum($sums[$dimension]) / count($sums[$dimension])) : null];
        }
        $courses = [];
        // Somebody who is inactive in three courses is one student. Total and courses come from the same lists.
        $people = [];
        $inactive = self::inactive_ids($courseids);
        foreach ($courseids as $courseid) {
            $students = $inactive[$courseid] ?? [];
            if (!$students) {
                continue;
            }
            $context = \context_course::instance($courseid);
            if (!has_all_capabilities(self::MESSAGE_CAPABILITIES, $context, $userid)) {
                continue;
            }
            $groupids = self::group_limit($courseid, $userid);
            if ($groupids !== null) {
                $students = array_keys(self::inactive_students($courseid, config::int('inactivedays'), $groupids));
            }
            if ($students) {
                $courses[] = ['id' => $courseid, 'name' => format_string(
                    get_course($courseid)->fullname,
                    true,
                    ['context' => $context, 'escape' => false]
                ), 'inactive' => count($students)];
                $people += array_fill_keys($students, true);
            }
        }
        $limited = false;
        foreach ($courseids as $courseid) {
            $limited = $limited || self::group_limit($courseid, $userid) !== null;
        }
        return ['dimensions' => $dimensions, 'inactive' => count($people), 'courses' => $courses, 'pending' => $pending,
            'limited' => $limited];
    }

    /**
     * Groups a user is limited to in a course with separate groups.
     *
     * @param int $courseid
     * @param int $userid
     * @return int[]|null Group ids, or null when the user may see everybody.
     */
    public static function group_limit(int $courseid, int $userid): ?array {
        if (
            groups_get_course_groupmode(get_course($courseid)) != SEPARATEGROUPS ||
                has_capability('moodle/site:accessallgroups', \context_course::instance($courseid), $userid)
        ) {
            return null;
        }
        return self::own_groups($courseid, $userid);
    }

    /**
     * Groups that separate the students of a teacher. Groups that are only for messages open nothing.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $groupingid 0 for all groups of the course.
     * @return int[]
     */
    private static function own_groups(int $courseid, int $userid, int $groupingid = 0): array {
        return array_map('intval', array_keys(groups_get_all_groups($courseid, $userid, $groupingid, 'g.*', false, true)));
    }

    /**
     * Students with an active enrolment who have not opened the course for the given number of days.
     *
     * @param int $courseid
     * @param int $days
     * @param int[]|null $groupids Only members of these groups, null for everybody.
     * @return \stdClass[] User records.
     */
    public static function inactive_students(int $courseid, int $days, ?array $groupids = null): array {
        global $DB;
        if ($groupids === []) {
            return [];
        }
        $roles = self::learner_roles() ?: [0];
        [$rinsql, $rparams] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
        $context = \context_course::instance($courseid);
        [$esql, $eparams] = get_enrolled_sql($context, '', $groupids ?? 0, true);
        // The name fields come with a leading comma.
        $fields = \core_user\fields::for_name()->get_sql('u')->selects;
        return $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.email, u.mailformat, u.maildisplay, u.auth, u.suspended,
                                            u.deleted, u.emailstop $fields
                                       FROM {role_assignments} ra
                                       JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.suspended = 0
                                       JOIN ($esql) enrolled ON enrolled.id = u.id
                                  LEFT JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = :course
                                      WHERE ra.contextid = :ctx AND ra.roleid $rinsql
                                            AND (ula.id IS NULL OR ula.timeaccess < :since)",
            ['course' => $courseid, 'ctx' => $context->id, 'since' => time() - $days * DAYSECS] + $rparams + $eparams
        );
    }

    /**
     * Forgets the cached figures of a course.
     *
     * @param int $courseid
     * @return void
     */
    public static function purge_course(int $courseid): void {
        \cache::make('local_studenthub', 'teacher_queues')->delete($courseid);
    }
}
