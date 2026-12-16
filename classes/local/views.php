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
 * Which hub views a user may open.
 *
 * A view is offered only when the user really has a reason for it: the Student view for people who hold
 * local/studenthub:viewstudent in at least one enrolled course, the Teacher view for local/studenthub:viewteacher
 * in at least one course, and the Admin view for local/studenthub:viewadmin in the system context. The switcher
 * appears only when more than one view is available.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class views {

    /** @var string Student view. */
    public const STUDENT = 'student';

    /** @var string Teacher view. */
    public const TEACHER = 'teacher';

    /** @var string Admin view. */
    public const ADMIN = 'admin';

    /** @var string[] All views, in switcher order. */
    public const ALL = [self::STUDENT, self::TEACHER, self::ADMIN];

    /**
     * Views of a user, cached for 15 minutes and purged on role and enrolment changes.
     *
     * @param int|null $userid Null for the current user.
     * @return string[]
     */
    public static function available(?int $userid = null): array {
        global $USER;
        $userid ??= (int)$USER->id;
        $cache = \cache::make('local_studenthub', 'views');
        $cached = $cache->get($userid);
        if (is_array($cached)) {
            return $cached;
        }
        $views = [];
        if (self::courses_with($userid, 'local/studenthub:viewstudent')) {
            $views[] = self::STUDENT;
        }
        if (self::courses_with($userid, 'local/studenthub:viewteacher')) {
            $views[] = self::TEACHER;
        }
        if (has_capability('local/studenthub:viewadmin', \context_system::instance(), $userid)) {
            $views[] = self::ADMIN;
        }
        if (!$views) {
            // Somebody without courses still gets a useful page: search, timeline, badges.
            $views[] = self::STUDENT;
        }
        $cache->set($userid, $views);
        return $views;
    }

    /**
     * Enrolled courses in which the user holds a capability.
     *
     * Uses the enrolment list Moodle already caches per user and one capability check per course, which
     * reads the user's access data in memory, so there is no query per course.
     *
     * @param int $userid
     * @param string $capability
     * @return int[] Course ids.
     */
    public static function courses_with(int $userid, string $capability): array {
        $out = [];
        foreach (enrol_get_all_users_courses($userid, true, 'id, visible') as $course) {
            $context = \context_course::instance((int)$course->id);
            if ((int)$course->visible === 0 && !has_capability('moodle/course:viewhiddencourses', $context, $userid)) {
                continue;
            }
            if (has_capability($capability, $context, $userid)) {
                $out[] = (int)$course->id;
            }
        }
        return $out;
    }

    /**
     * The view to show: the requested one if allowed, otherwise the last one used, otherwise the first.
     *
     * @param string $requested
     * @return string
     */
    public static function resolve(string $requested = ''): string {
        $available = self::available();
        if ($requested !== '' && in_array($requested, $available, true)) {
            set_user_preference('local_studenthub_lastview', $requested);
            return $requested;
        }
        $last = (string)get_user_preferences('local_studenthub_lastview', '');
        return in_array($last, $available, true) ? $last : $available[0];
    }

    /**
     * Forgets the cached views of a user.
     *
     * @param int $userid
     * @return void
     */
    public static function purge(int $userid): void {
        \cache::make('local_studenthub', 'views')->delete($userid);
    }
}
