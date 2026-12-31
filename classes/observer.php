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

use local_studenthub\local\extension_requests;
use local_studenthub\local\student_data;
use local_studenthub\local\teacher_data;
use local_studenthub\local\views;

/**
 * Event observers: purge exactly the cache entries an event makes stale, and keep requests for more time in step.
 *
 * Most callbacks only delete cache keys, so they cost a few microseconds in the request that triggered them.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * The learner affected by an event: the related user if there is one, else the actor.
     *
     * @param \core\event\base $event
     * @return int
     */
    private static function learner(\core\event\base $event): int {
        return (int)($event->relateduserid ?: $event->userid);
    }

    /**
     * Completion, course completion or badge: the learner's Student data changed.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function student_changed(\core\event\base $event): void {
        student_data::purge(self::learner($event));
        if ($event->courseid > SITEID) {
            teacher_data::purge_course((int)$event->courseid);
        }
    }

    /**
     * A course was opened: the resume target and course order may change.
     *
     * @param \core\event\course_viewed $event
     * @return void
     */
    public static function course_viewed(\core\event\course_viewed $event): void {
        if ($event->courseid > SITEID && $event->userid) {
            student_data::purge((int)$event->userid);
        }
    }

    /**
     * Enrolment created, changed or removed.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function enrolment_changed(\core\event\base $event): void {
        $userid = self::learner($event);
        student_data::purge($userid);
        views::purge($userid);
        if ($event->courseid > SITEID) {
            teacher_data::purge_course((int)$event->courseid);
        }
    }

    /**
     * Role assigned or unassigned: the views of the person may change.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function roles_changed(\core\event\base $event): void {
        $userid = (int)$event->relateduserid;
        if ($userid) {
            views::purge($userid);
            student_data::purge($userid);
        }
        if ($event->courseid > SITEID) {
            teacher_data::purge_course((int)$event->courseid);
        }
    }

    /**
     * A role definition changed: anybody's views may change.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function capabilities_changed(\core\event\base $event): void {
        \cache::make('local_studenthub', 'views')->purge();
    }

    /**
     * A submission arrived or a grade was given: the grading queue of the course changed.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function grading_changed(\core\event\base $event): void {
        if ($event->courseid > SITEID) {
            teacher_data::purge_course((int)$event->courseid);
        }
    }

    /**
     * A course was deleted.
     *
     * @param \core\event\course_deleted $event
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        teacher_data::purge_course((int)$event->courseid);
        \cache::make('local_studenthub', 'course_engagement')->delete((int)$event->courseid);
        extension_requests::delete(['courseid' => (int)$event->courseid]);
        $DB->delete_records(extension_requests::COURSETABLE, ['courseid' => (int)$event->courseid]);
    }

    /**
     * An activity was deleted.
     *
     * @param \core\event\course_module_deleted $event
     * @return void
     */
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        if ($event->other['modulename'] === 'assign') {
            extension_requests::delete(['assignid' => (int)$event->other['instanceid']]);
        }
    }

    /**
     * A course was reset: with the submissions, Moodle removes the extensions, and the requests go with them.
     *
     * @param \core\event\course_reset_ended $event
     * @return void
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        if (!empty($event->other['reset_options']['reset_assign_submissions'])) {
            extension_requests::delete(['courseid' => (int)$event->courseid]);
        }
    }

    /**
     * A user was deleted.
     *
     * @param \core\event\user_deleted $event
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        extension_requests::delete(['userid' => (int)$event->objectid]);
    }

    /**
     * A teacher granted an extension on the pages of the assignment. An open request is answered with it.
     *
     * @param \mod_assign\event\extension_granted $event
     * @return void
     */
    public static function extension_granted(\mod_assign\event\extension_granted $event): void {
        extension_requests::granted_elsewhere((int)$event->objectid, (int)$event->relateduserid, (int)$event->userid);
    }
}
