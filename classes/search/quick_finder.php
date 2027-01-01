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

namespace local_studenthub\search;

use local_studenthub\local\config;
use local_studenthub\local\student_data;
use local_studenthub\local\views;

/**
 * Hub search over everything the user may see, without external services.
 *
 * Uses Moodle's global search when it is enabled and set up, because its index already applies every
 * access check. Otherwise it searches the user's courses directly: course names, activity names from the
 * cached course structure, forum discussion subjects and calendar events, each checked for visibility. In the
 * Admin view, users, cohorts and admin settings are added for people allowed to manage them.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quick_finder {
    /** @var int Results per kind. */
    public const PER_KIND = 5;

    /** @var int Results in total. */
    public const LIMIT = 20;

    /** @var int Courses searched at most in the fallback. */
    public const MAX_COURSES = 200;

    /**
     * Searches.
     *
     * @param string $query
     * @param string $view student, teacher or admin.
     * @return array{results: array[], engine: string}
     */
    public static function search(string $query, string $view): array {
        $query = trim(preg_replace('/\s+/u', ' ', $query));
        if (\core_text::strlen($query) < 2) {
            return ['results' => [], 'engine' => 'none'];
        }
        $results = [];
        $engine = 'native';
        if (config::bool('globalsearch') && self::global_search_ready()) {
            $results = self::global_search($query);
            $engine = 'global';
        } else {
            $results = array_merge(
                self::courses($query),
                self::activities($query),
                self::discussions($query),
                self::events($query)
            );
        }
        if ($view === views::ADMIN && has_capability('local/studenthub:viewadmin', \context_system::instance())) {
            $results = array_merge($results, self::admin($query));
        }
        return ['results' => array_slice($results, 0, self::LIMIT), 'engine' => $engine];
    }

    /**
     * Whether global search is enabled and its engine answers.
     *
     * @return bool
     */
    public static function global_search_ready(): bool {
        if (!\core_search\manager::is_global_search_enabled()) {
            return false;
        }
        try {
            return \core_search\manager::instance()->get_engine()->is_server_ready() === true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Results from global search.
     *
     * @param string $query
     * @return array[]
     */
    private static function global_search(string $query): array {
        $out = [];
        try {
            $docs = \core_search\manager::instance()->search((object)['q' => $query], self::LIMIT);
        } catch (\Throwable $e) {
            debugging('local_studenthub: global search failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [];
        }
        foreach ($docs as $doc) {
            $area = \core_search\manager::get_search_area($doc->get('areaid'));
            $out[] = ['kind' => self::area_kind($doc->get('areaid')), 'kindlabel' => $area ? $area->get_visible_name() : '',
                'title' => self::plain((string)$doc->get('title'), 120),
                'detail' => self::plain((string)$doc->get('content'), 140),
                'url' => $doc->get_doc_url()->out(false)];
        }
        return $out;
    }

    /**
     * Shortens a text of the search index.
     *
     * The index holds plain text, so "p<0.05" is no tag. Solr marks the words that were found with "@@HI_S@@" and "@@HI_E@@".
     *
     * @param string $text
     * @param int $length
     * @return string
     */
    private static function plain(string $text, int $length): string {
        $text = trim(preg_replace(['/@@HI_[SE]@@/', '/\s+/u'], ['', ' '], $text) ?? '');
        return \core_text::strlen($text) <= $length ? $text : rtrim(\core_text::substr($text, 0, $length - 3)) . '...';
    }

    /**
     * Kind of the results of a global search area.
     *
     * Titles of the user and message areas hold names of people.
     *
     * @param string $areaid Such as core_user-user or mod_page-activity.
     * @return string user or content
     */
    public static function area_kind(string $areaid): string {
        return in_array(explode('-', $areaid)[0], ['core_user', 'core_message'], true) ? 'user' : 'content';
    }

    /**
     * LIKE pattern for a query.
     *
     * @param string $query
     * @return string
     */
    private static function pattern(string $query): string {
        global $DB;
        return '%' . $DB->sql_like_escape($query) . '%';
    }

    /**
     * Courses the user is enrolled in, newest access first.
     *
     * @return \stdClass[]
     */
    private static function my_courses(): array {
        global $USER;
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'local_studenthub', 'searchcourses');
        $courses = $cache->get((int)$USER->id);
        if ($courses === false) {
            $courses = enrol_get_my_courses(['fullname', 'shortname'], 'ul.timeaccess DESC', self::MAX_COURSES);
            $cache->set((int)$USER->id, $courses);
        }
        return $courses;
    }

    /**
     * Matching courses.
     *
     * @param string $query
     * @return array[]
     */
    private static function courses(string $query): array {
        $out = [];
        $needle = \core_text::strtolower($query);
        foreach (self::my_courses() as $course) {
            $context = \context_course::instance((int)$course->id);
            $name = format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
            if (!str_contains(\core_text::strtolower($name . ' ' . $course->shortname), $needle)) {
                continue;
            }
            $out[] = ['kind' => 'course', 'kindlabel' => get_string('course'), 'title' => $name,
                'detail' => format_string($course->shortname, true, ['context' => $context, 'escape' => false]),
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false)];
            if (count($out) >= self::PER_KIND) {
                break;
            }
        }
        return $out;
    }

    /**
     * Matching activities and resources, from the cached course structure.
     *
     * @param string $query
     * @return array[]
     */
    private static function activities(string $query): array {
        $out = [];
        $needle = \core_text::strtolower($query);
        foreach (self::my_courses() as $course) {
            $modinfo = get_fast_modinfo($course);
            foreach ($modinfo->get_cms() as $cm) {
                if (!$cm->uservisible || !$cm->url || !str_contains(\core_text::strtolower($cm->name), $needle)) {
                    continue;
                }
                $out[] = ['kind' => 'activity', 'kindlabel' => get_string('modulename', $cm->modname),
                    'title' => $cm->get_formatted_name(['escape' => false]),
                    'detail' => format_string($course->fullname, true, ['escape' => false]),
                    'url' => $cm->url->out(false), 'icon' => $cm->get_icon_url()->out(false)];
                if (count($out) >= self::PER_KIND) {
                    return $out;
                }
            }
        }
        return $out;
    }

    /**
     * Matching forum discussions in forums the user can see.
     *
     * @param string $query
     * @return array[]
     */
    private static function discussions(string $query): array {
        global $DB;
        $courseids = array_keys(self::my_courses());
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT d.id, d.name, d.course, d.forum, d.groupid, d.timestart, d.timeend
                                        FROM {forum_discussions} d
                                       WHERE d.course $insql AND " . $DB->sql_like('d.name', ':q', false, false) . "
                                    ORDER BY d.timemodified DESC", $params + ['q' => self::pattern($query)], 0, 30);
        $out = [];
        foreach ($rows as $row) {
            $modinfo = get_fast_modinfo((int)$row->course);
            $cm = $modinfo->get_instances_of('forum')[(int)$row->forum] ?? null;
            if (!$cm || !$cm->uservisible) {
                continue;
            }
            $context = \context_module::instance($cm->id);
            if (!has_capability('mod/forum:viewdiscussion', $context)) {
                continue;
            }
            if (
                ($row->timestart && $row->timestart > time() || $row->timeend && $row->timeend < time()) &&
                    !has_capability('mod/forum:viewhiddentimedposts', $context)
            ) {
                continue;
            }
            // Separate groups: only discussions of the user's groups and those for everybody.
            if (
                (int)$row->groupid > 0 && groups_get_activity_groupmode($cm) == SEPARATEGROUPS &&
                    !has_capability('moodle/site:accessallgroups', $context) &&
                    !groups_is_member((int)$row->groupid)
            ) {
                continue;
            }
            $out[] = ['kind' => 'discussion', 'kindlabel' => get_string('discussion', 'forum'),
                'title' => format_string($row->name, true, ['context' => $context, 'escape' => false]),
                'detail' => $cm->get_formatted_name(['escape' => false]),
                'url' => (new \moodle_url('/mod/forum/discuss.php', ['d' => $row->id]))->out(false)];
            if (count($out) >= self::PER_KIND) {
                break;
            }
        }
        return $out;
    }

    /**
     * Matching upcoming events of the user's courses, the site and the user.
     *
     * Dates set for one group are shown to its members and to people who can access all groups, grading dates to graders.
     *
     * @param string $query
     * @return array[]
     */
    private static function events(string $query): array {
        global $DB, $USER;
        $courseids = array_merge([SITEID], array_keys(self::my_courses()));
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        [$groupsql, $gparams] = student_data::event_group_condition($courseids, 'e.');
        $rows = $DB->get_records_sql(
            "SELECT e.id, e.name, e.courseid, e.timestart, e.modulename, e.instance, e.eventtype
                                        FROM {event} e
                                       WHERE e.visible = 1 AND e.timestart > :now
                                             AND ((e.courseid $insql AND e.eventtype IN ('site', 'course', 'due', 'open', 'close',
                                                  'expectcompletionon', 'gradingdue')
                                                   AND $groupsql)
                                                  OR (e.eventtype = 'user' AND e.userid = :userid))
                                             AND " . $DB->sql_like('e.name', ':q', false, false) . "
                                    ORDER BY e.timestart ASC",
            $params + $gparams + ['now' => time() - DAYSECS, 'userid' => $USER->id, 'q' => self::pattern($query)],
            0,
            20
        );
        $out = [];
        foreach ($rows as $row) {
            if ($row->modulename) {
                $instances = get_fast_modinfo((int)$row->courseid)->get_instances_of((string)$row->modulename);
                $cm = $instances[(int)$row->instance] ?? null;
                if (!$cm || !$cm->uservisible) {
                    continue;
                }
                $cangrade = $row->modulename === 'assign' ? 'mod/assign:grade' : 'moodle/grade:viewall';
                if ($row->eventtype === 'gradingdue' && !has_capability($cangrade, \context_module::instance($cm->id))) {
                    continue;
                }
            }
            $out[] = ['kind' => 'event', 'kindlabel' => get_string('kind_event', 'local_studenthub'),
                'title' => format_string($row->name, true, ['escape' => false]),
                'detail' => userdate((int)$row->timestart, get_string('strftimedatetimeshort', 'langconfig')),
                'url' => (new \moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $row->timestart]))->out(false)];
            if (count($out) >= self::PER_KIND) {
                break;
            }
        }
        return $out;
    }

    /**
     * Users, cohorts and admin settings for Admins.
     *
     * @param string $query
     * @return array[]
     */
    private static function admin(string $query): array {
        global $DB, $CFG;
        $system = \context_system::instance();
        $out = [];
        if (has_capability('moodle/user:update', $system)) {
            $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
            $users = $DB->get_records_sql(
                "SELECT u.id, u.email, " . implode(', ', array_map(
                    static fn($f) => 'u.' . $f,
                    \core_user\fields::get_name_fields()
                )) . "
                                             FROM {user} u
                                            WHERE u.deleted = 0 AND u.id > 1 AND (" .
                                                  $DB->sql_like($fullname, ':q1', false, false) . " OR " .
                                                  $DB->sql_like('u.email', ':q2', false, false) . ")
                                         ORDER BY u.lastname, u.firstname",
                ['q1' => self::pattern($query), 'q2' => self::pattern($query)],
                0,
                self::PER_KIND
            );
            foreach ($users as $user) {
                $out[] = ['kind' => 'user', 'kindlabel' => get_string('user'), 'title' => fullname($user),
                    'detail' => '', 'url' => (new \moodle_url('/user/profile.php', ['id' => $user->id]))->out(false)];
            }
        }
        if (has_capability('moodle/cohort:view', $system)) {
            $cohorts = $DB->get_records_select(
                'cohort',
                $DB->sql_like('name', ':q', false, false),
                ['q' => self::pattern($query)],
                'name',
                'id, name, contextid',
                0,
                self::PER_KIND
            );
            foreach ($cohorts as $cohort) {
                $url = new \moodle_url('/cohort/index.php', ['contextid' => $cohort->contextid, 'search' => $cohort->name]);
                $out[] = ['kind' => 'cohort', 'kindlabel' => get_string('cohort', 'cohort'),
                    'title' => format_string($cohort->name, true, ['escape' => false]), 'detail' => '', 'url' => $url->out(false)];
            }
        }
        if (has_capability('moodle/site:config', $system)) {
            require_once($CFG->libdir . '/adminlib.php');
            $found = 0;
            foreach (admin_get_root()->search($query) as $page) {
                if ($found >= self::PER_KIND || !$page->page instanceof \admin_settingpage) {
                    continue;
                }
                $out[] = ['kind' => 'setting', 'kindlabel' => get_string('settings'), 'title' => $page->page->visiblename,
                    'detail' => '',
                    'url' => (new \moodle_url('/admin/settings.php', ['section' => $page->page->name]))->out(false)];
                $found++;
            }
        }
        return $out;
    }
}
