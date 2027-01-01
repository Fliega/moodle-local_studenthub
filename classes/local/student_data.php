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
 * Data of the Student view: courses with progress, the activity to resume, momentum and live sessions.
 *
 * Everything per course is computed from a fixed number of queries for all courses together: one for
 * completion states, one for course images, one for last access, one for completions. Course structure comes
 * from Moodle's cached course modinfo. The result is cached per user for 15 minutes and purged by the
 * observer when the user completes an activity, enrols or opens a course.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class student_data {
    /** @var int Courses shown at most, most recently used first. */
    public const MAX_COURSES = 24;

    /** @var bool[] Users whose data was checked or built in this request. */
    private static array $checked = [];

    /**
     * The cached dashboard data of a user.
     *
     * @param int $userid
     * @return array
     */
    public static function get(int $userid): array {
        $cache = \cache::make('local_studenthub', 'student_dashboard');
        $data = $cache->get($userid);
        // Several widgets ask in one request, and the check reads every course with a restriction.
        if (!is_array($data) || (!isset(self::$checked[$userid]) && !self::is_current($data, $userid))) {
            $data = self::build($userid);
            $cache->set($userid, $data);
        }
        self::$checked[$userid] = true;
        return $data;
    }

    /**
     * Whether cached data still fits the courses, so that nothing is shown that was hidden or restricted meanwhile.
     *
     * @param array $data Result of build()
     * @param int $userid
     * @return bool
     */
    private static function is_current(array $data, int $userid): bool {
        // Names of courses and activities are stored in the language they were read in.
        if (($data['language'] ?? '') !== current_language()) {
            return false;
        }
        $versions = $data['versions'] ?? [];
        if ($versions != self::versions(array_keys($versions))) {
            return false;
        }
        foreach ($data['restricted'] ?? [] as $courseid => $cmid) {
            $cm = get_fast_modinfo($courseid, $userid)->get_cms()[$cmid] ?? null;
            if (!$cm || !$cm->uservisible) {
                return false;
            }
        }
        return true;
    }

    /**
     * Visibility and revision of courses. Moodle raises the revision whenever an activity or a section changes.
     *
     * @param int[] $courseids
     * @return string[] By course id
     */
    private static function versions(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $courses = $DB->get_records_list('course', 'id', $courseids, '', 'id, visible, cacherev');
        return array_map(static fn($course) => $course->visible . '/' . $course->cacherev, $courses);
    }

    /**
     * Forgets the cached data of a user.
     *
     * @param int $userid
     * @return void
     */
    public static function purge(int $userid): void {
        \cache::make('local_studenthub', 'student_dashboard')->delete($userid);
        unset(self::$checked[$userid]);
    }

    /**
     * Builds the data.
     *
     * @param int $userid
     * @return array{courses: array, resume: array|null, streak: int, completed: int, subjects: array}
     */
    public static function build(int $userid): array {
        global $DB;
        $courseids = views::courses_with($userid, 'local/studenthub:viewstudent');
        $result = ['courses' => [], 'resume' => null, 'streak' => self::streak($userid), 'completed' => 0, 'subjects' => [],
            'language' => current_language()];
        if (!$courseids) {
            return $result;
        }
        $lastaccess = $DB->get_records_menu('user_lastaccess', ['userid' => $userid], '', 'courseid, timeaccess');
        // Most recently used courses first; courses never opened keep their enrolment order at the end.
        usort($courseids, static fn($a, $b) => ((int)($lastaccess[$b] ?? 0)) <=> ((int)($lastaccess[$a] ?? 0)));
        $courseids = array_slice($courseids, 0, self::MAX_COURSES);

        // Read before the activities: a change in between leads to a new calculation at the next visit.
        $result['versions'] = self::versions($courseids);
        $result['restricted'] = [];
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $states = $DB->get_records_sql_menu(
            "SELECT cmc.coursemoduleid, cmc.completionstate
                                               FROM {course_modules_completion} cmc
                                               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                                              WHERE cmc.userid = :userid AND cm.course $insql",
            ['userid' => $userid] + $params
        );
        $completed = $DB->get_records_select_menu(
            'course_completions',
            "userid = :userid AND course $insql AND timecompleted > 0",
            ['userid' => $userid] + $params,
            '',
            'course, timecompleted'
        );
        $result['completed'] = (int)$DB->count_records_select('course_completions', 'userid = ? AND timecompleted > 0', [$userid]);
        $images = self::images($courseids);

        $subjects = [];
        foreach ($courseids as $courseid) {
            $modinfo = get_fast_modinfo($courseid, $userid);
            $course = $modinfo->get_course();
            $context = \context_course::instance($courseid);
            $total = 0;
            $done = 0;
            $next = null;
            $first = null;
            foreach ($modinfo->get_cms() as $cm) {
                if (!$cm->uservisible || $cm->completion == COMPLETION_TRACKING_NONE || $cm->deletioninprogress) {
                    continue;
                }
                $first ??= $cm;
                $total++;
                $state = (int)($states[$cm->id] ?? COMPLETION_INCOMPLETE);
                if ($state === COMPLETION_COMPLETE || $state === COMPLETION_COMPLETE_PASS) {
                    $done++;
                } else if ($next === null) {
                    $next = $cm;
                }
            }
            // Dates and groups can close an activity without a change to the course.
            $section = $next ? $next->get_section_info() : null;
            if ($next && ($next->availability || $section->availability || $section->component)) {
                $result['restricted'][$courseid] = (int)$next->id;
            }
            $percent = $total ? (int)round(100 * $done / $total) : null;
            $category = \core_course_category::get((int)$course->category, IGNORE_MISSING, true);
            $categoryname = $category ? $category->get_formatted_name(['escape' => false]) : '';
            $action = $done === 0 && empty($lastaccess[$courseid]) ? 'start' : ($next ? 'resume' : 'open');
            $item = [
                'id' => $courseid,
                'fullname' => format_string($course->fullname, true, ['context' => $context, 'escape' => false]),
                'shortname' => format_string($course->shortname, true, ['context' => $context, 'escape' => false]),
                'category' => $categoryname,
                'url' => (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
                'image' => $images[$courseid] ?? self::pattern($courseid),
                'hasimage' => isset($images[$courseid]),
                'percent' => $percent,
                'hasprogress' => $percent !== null,
                'remaining' => $total - $done,
                'next' => $next ? $next->get_formatted_name(['escape' => false]) : '',
                'nexturl' => $next && $next->url ? $next->url->out(false) : '',
                'action' => $action,
                'actionurl' => $action === 'open' || !$next || !$next->url
                    ? (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false) : $next->url->out(false),
                'lastaccess' => (int)($lastaccess[$courseid] ?? 0),
                'completed' => isset($completed[$courseid]),
                'startdate' => (int)$course->startdate,
            ];
            $result['courses'][] = $item;
            if ($percent !== null) {
                $subjects[$categoryname ?: $item['shortname']][] = $percent;
            }
            if (!$result['resume'] && $next && !empty($lastaccess[$courseid])) {
                $result['resume'] = $item + ['minutes' => ($total - $done) * config::int('minutesperactivity'),
                    'modname' => $next->modname, 'icon' => $next->get_icon_url()->out(false)];
            }
        }
        foreach ($subjects as $name => $values) {
            $result['subjects'][] = ['name' => (string)$name, 'value' => (int)round(array_sum($values) / count($values))];
        }
        usort($result['subjects'], static fn($a, $b) => $b['value'] <=> $a['value']);
        $result['subjects'] = array_slice($result['subjects'], 0, 6);
        return $result;
    }

    /**
     * Course images from Moodle's own course image cache, one cache call for all courses.
     *
     * @param int[] $courseids
     * @return array<int, string> Course id to image URL; courses without an image are left out.
     */
    public static function images(array $courseids): array {
        if (!$courseids) {
            return [];
        }
        $out = [];
        foreach (\cache::make('core', 'course_image')->get_many($courseids) as $courseid => $image) {
            if ($image) {
                $out[(int)$courseid] = (new \moodle_url($image))->out(false);
            }
        }
        return $out;
    }

    /**
     * The generated pattern Moodle shows for courses without an image.
     *
     * @param int $courseid
     * @return string Data URI.
     */
    public static function pattern(int $courseid): string {
        global $OUTPUT;
        return $OUTPUT->get_generated_image_for_id($courseid);
    }

    /**
     * Days in a row, up to today, on which the user did something on the site.
     *
     * Reads the standard log through its user index, over the last 60 days only.
     *
     * @param int $userid
     * @param int|null $now
     * @return int
     */
    public static function streak(int $userid, ?int $now = null): int {
        global $DB;
        $now ??= time();
        $enabled = explode(',', (string)get_config('tool_log', 'enabled_stores'));
        if (!in_array('logstore_standard', $enabled, true)) {
            return 0;
        }
        // The clock change in spring and autumn moves the start of a day, so each quarter of an hour is converted by itself.
        $quarters = $DB->get_fieldset_sql(
            'SELECT DISTINCT FLOOR(timecreated / 900)
                                         FROM {logstore_standard_log}
                                        WHERE userid = :userid AND timecreated > :since',
            ['userid' => $userid, 'since' => $now - 60 * DAYSECS]
        );
        // A user id would be taken for a time zone.
        $timezone = \core_date::get_user_timezone_object(\core_user::get_user($userid, 'id, timezone') ?: null);
        $dayof = static fn(int $time): int => intdiv(
            $time + $timezone->getOffset(new \DateTimeImmutable('@' . $time)),
            DAYSECS
        );
        $set = [];
        foreach ($quarters as $quarter) {
            $set[$dayof((int)$quarter * 900)] = true;
        }
        $day = $dayof($now);
        // Today without activity yet does not break a streak that ran until yesterday.
        if (!isset($set[$day])) {
            $day--;
        }
        $streak = 0;
        while (isset($set[$day])) {
            $streak++;
            $day--;
        }
        return $streak;
    }

    /**
     * SQL condition for events of courses: dates set for one group are for its members and people with access to all groups.
     *
     * @param int[] $courseids Courses the events come from.
     * @param string $prefix Table alias with a dot, or ''.
     * @return array{string, array} Condition and named parameters.
     */
    public static function event_group_condition(array $courseids, string $prefix = ''): array {
        global $DB, $USER;
        $allgroups = array_filter($courseids, static fn($courseid) => has_capability(
            'moodle/site:accessallgroups',
            \context_course::instance((int)$courseid)
        ));
        [$insql, $params] = $DB->get_in_or_equal($allgroups, SQL_PARAMS_NAMED, 'allgroups', true, 0);
        return ["({$prefix}groupid = 0 OR {$prefix}courseid $insql
                  OR {$prefix}groupid IN (SELECT gm.groupid FROM {groups_members} gm WHERE gm.userid = :groupmember))",
            $params + ['groupmember' => (int)$USER->id]];
    }

    /**
     * Upcoming and running live sessions in the given courses.
     *
     * @param int[] $courseids
     * @param int $hours Look-ahead window.
     * @param int $limit
     * @param int|null $now
     * @return array[]
     */
    public static function live_sessions(array $courseids, int $hours, int $limit = 5, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $modules = config::list('livemodules');
        if (!$courseids || !$modules) {
            return [];
        }
        [$cinsql, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
        [$minsql, $mparams] = $DB->get_in_or_equal($modules, SQL_PARAMS_NAMED, 'm');
        [$groupsql, $gparams] = self::event_group_condition($courseids);
        // A session without a duration counts as running for an hour after its start.
        $events = $DB->get_records_select(
            'event',
            "courseid $cinsql AND modulename $minsql AND visible = 1 AND timestart <= :until
             AND (timestart + CASE WHEN timeduration > 0 THEN timeduration ELSE 3600 END) > :now
             AND $groupsql",
            $cparams + $mparams + $gparams + ['until' => $now + $hours * HOURSECS, 'now' => $now],
            'timestart ASC',
            'id, name, courseid, modulename, instance, timestart, timeduration',
            0,
            $limit * 3
        );
        $out = [];
        foreach ($events as $event) {
            $modinfo = get_fast_modinfo((int)$event->courseid);
            $instances = $modinfo->get_instances_of((string)$event->modulename);
            $cm = $instances[(int)$event->instance] ?? null;
            if (!$cm || !$cm->uservisible) {
                continue;
            }
            $start = (int)$event->timestart;
            $out[] = [
                'name' => format_string($event->name, true, ['context' => \context_module::instance($cm->id), 'escape' => false]),
                'activity' => $cm->get_formatted_name(['escape' => false]),
                'course' => format_string($modinfo->get_course()->fullname, true, ['escape' => false]),
                'provider' => get_string('modulename', $cm->modname),
                'url' => $cm->url ? $cm->url->out(false) : '',
                'start' => $start,
                'startlabel' => userdate($start, get_string('strftimedatetimeshort', 'langconfig')),
                'running' => $start <= $now,
                'seconds' => max(0, $start - $now),
            ];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}
