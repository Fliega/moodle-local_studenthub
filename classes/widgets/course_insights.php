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

use local_studenthub\local\teacher_data;

/**
 * Cards for each course taught: students, average progress, pending grades, course administration.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_insights extends base {
    /**
     * View.
     *
     * @return string
     */
    public function view(): string {
        return 'teacher';
    }

    /**
     * Column.
     *
     * @return string
     */
    public function column(): string {
        return 'main';
    }

    /**
     * Template context.
     *
     * @param int $userid
     * @param array $layout
     * @return array
     */
    public function export(int $userid, array $layout): array {
        $courses = [];
        $all = teacher_data::courses($userid);
        $limit = max(1, \local_studenthub\local\config::int('maxcourses'));
        $pending = [];
        foreach (teacher_data::queue($userid)['items'] as $item) {
            $pending[$item['courseid']] = ($pending[$item['courseid']] ?? 0) + $item['pending'];
        }
        foreach (teacher_data::course_figures(array_slice($all, 0, $limit)) as $courseid => $figures) {
            $course = get_course($courseid);
            $context = \context_course::instance($courseid);
            $groupids = teacher_data::group_limit($courseid, $userid);
            if ($groupids !== null) {
                $figures = teacher_data::course_figures([$courseid], $groupids)[$courseid];
            }
            $courses[] = [
                'id' => $courseid,
                'fullname' => format_string($course->fullname, true, ['context' => $context, 'escape' => false]),
                'url' => (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
                'studentslabel' => get_string('studentcount', 'local_studenthub', $figures['students']),
                'percent' => $figures['percent'],
                'hasprogress' => $figures['percent'] !== null,
                'pending' => $pending[$courseid] ?? 0,
                'pendinglabel' => get_string('pendinggrades', 'local_studenthub', $pending[$courseid] ?? 0),
                'canadmin' => has_capability('moodle/course:update', $context, $userid),
                'adminurl' => (new \moodle_url('/course/edit.php', ['id' => $courseid]))->out(false),
                'image' => \local_studenthub\local\student_data::pattern($courseid),
            ];
        }
        return ['hascourses' => !empty($courses), 'courses' => $courses, 'more' => count($all) > $limit,
            'morelabel' => get_string('showallcourses', 'local_studenthub', count($all)),
            'allcoursesurl' => (new \moodle_url('/my/courses.php'))->out(false)];
    }
}
