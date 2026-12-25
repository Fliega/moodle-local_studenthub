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

namespace local_studenthub\widgets;

/**
 * Timeline, badges and study groups in one tabbed card.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class student_tabs extends base {
    /** @var int Items per tab. */
    public const LIMIT = 6;

    /**
     * View.
     *
     * @return string
     */
    public function view(): string {
        return 'student';
    }

    /**
     * Column.
     *
     * @return string
     */
    public function column(): string {
        return 'side';
    }

    /**
     * Loads after the first paint.
     *
     * @return bool
     */
    public function async(): bool {
        return true;
    }

    /**
     * Template context.
     *
     * @param int $userid
     * @param array $layout
     * @return array
     */
    public function export(int $userid, array $layout): array {
        global $CFG;
        $timeline = self::timeline($userid);
        $pods = self::pods($userid);
        $badges = [];
        if (!empty($CFG->enablebadges)) {
            require_once($CFG->libdir . '/badgeslib.php');
            foreach (badges_get_user_badges($userid, 0, 0, self::LIMIT) as $badge) {
                $context = $badge->type == BADGE_TYPE_SITE ? \context_system::instance()
                    : \context_course::instance((int)$badge->courseid);
                $badges[] = ['name' => format_string($badge->name, true, ['context' => $context, 'escape' => false]),
                    'image' => \moodle_url::make_pluginfile_url(
                        $context->id,
                        'badges',
                        'badgeimage',
                        (int)$badge->id,
                        '/',
                        'f3',
                        false
                    )->out(false),
                    'url' => (new \moodle_url('/badges/badge.php', ['hash' => $badge->uniquehash]))->out(false),
                    'date' => userdate((int)$badge->dateissued, get_string('strftimedate', 'langconfig'))];
            }
        }
        return [
            'timeline' => $timeline,
            'hastimeline' => !empty($timeline),
            'badgesenabled' => !empty($CFG->enablebadges),
            'badges' => $badges,
            'hasbadges' => !empty($badges),
            'pods' => $pods,
            'haspods' => !empty($pods),
            'timelineurl' => (new \moodle_url('/calendar/view.php', ['view' => 'upcoming']))->out(false),
            'badgesurl' => (new \moodle_url('/badges/mybadges.php'))->out(false),
        ];
    }

    /**
     * Upcoming action events: what the user has to do, soonest first.
     *
     * @param int $userid
     * @return array[]
     */
    public static function timeline(int $userid): array {
        global $CFG, $USER;
        if ((int)$USER->id !== $userid) {
            return [];
        }
        // The event constants are not loaded in a web service request.
        require_once($CFG->dirroot . '/calendar/lib.php');
        $now = time();
        $out = [];
        $events = \core_calendar\local\api::get_action_events_by_timesort($now - DAYSECS, null, null, self::LIMIT);
        foreach ($events as $event) {
            $time = $event->get_times()->get_sort_time()->getTimestamp();
            $action = $event->get_action();
            $course = $event->get_course() ? $event->get_course()->get('fullname') : '';
            $out[] = [
                'name' => format_string($event->get_name(), true, ['escape' => false]),
                'course' => format_string((string)$course, true, ['escape' => false]),
                'url' => $action ? $action->get_url()->out(false) : '',
                'actionname' => $action ? $action->get_name() : '',
                'time' => userdate($time, get_string('strftimedatetimeshort', 'langconfig')),
                'overdue' => $time < $now,
                'soon' => $time >= $now && $time < $now + DAYSECS,
            ];
        }
        return $out;
    }

    /**
     * The user's groups, as study pods, with member counts. One query.
     *
     * @param int $userid
     * @return array[]
     */
    public static function pods(int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql("SELECT g.id, g.name, g.courseid, c.fullname,
                                             (SELECT COUNT(1) FROM {groups_members} gm2 WHERE gm2.groupid = g.id) AS members
                                        FROM {groups} g
                                        JOIN {groups_members} gm ON gm.groupid = g.id AND gm.userid = :userid
                                        JOIN {course} c ON c.id = g.courseid AND c.visible = 1
                                       WHERE g.visibility = 0
                                    ORDER BY c.fullname, g.name", ['userid' => $userid], 0, self::LIMIT);
        $out = [];
        foreach ($rows as $row) {
            $context = \context_course::instance((int)$row->courseid);
            $out[] = ['name' => format_string($row->name, true, ['context' => $context, 'escape' => false]),
                'course' => format_string($row->fullname, true, ['context' => $context, 'escape' => false]),
                'members' => get_string('podmembers', 'local_studenthub', (int)$row->members),
                'url' => (new \moodle_url('/user/index.php', ['id' => (int)$row->courseid]))->out(false)];
        }
        return $out;
    }
}
