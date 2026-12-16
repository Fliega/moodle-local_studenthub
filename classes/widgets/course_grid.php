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

use local_studenthub\local\student_data;

/**
 * Active courses as cards, a compact list or a pathway.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_grid extends base {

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
        $all = student_data::get($userid)['courses'];
        // Most recently used first; the full list stays one click away on My courses.
        $limit = max(1, \local_studenthub\local\config::int('maxcourses'));
        $courses = array_slice($all, 0, $limit);
        // The pathway follows the course start dates, so a programme reads from first term to last.
        $pathway = $courses;
        usort($pathway, static fn($a, $b) => [$a['startdate'], $a['fullname']] <=> [$b['startdate'], $b['fullname']]);
        $mark = static function(array $list): array {
            foreach ($list as $i => &$course) {
                $course['actionlabel'] = get_string('action_' . $course['action'], 'local_studenthub');
                $course['step'] = $i + 1;
                $course['last'] = $i === count($list) - 1;
            }
            return $list;
        };
        return [
            'hascourses' => !empty($courses),
            'courses' => $mark($courses),
            'pathway' => $mark($pathway),
            'iscards' => $layout['courseview'] === 'cards',
            'islist' => $layout['courseview'] === 'list',
            'ispathway' => $layout['courseview'] === 'pathway',
            'courseview' => $layout['courseview'],
            'allcoursesurl' => (new \moodle_url('/my/courses.php'))->out(false),
            'more' => count($all) > $limit,
            'allcourseslabel' => count($all) > $limit ? get_string('showallcourses', 'local_studenthub', count($all))
                : get_string('allcourses', 'local_studenthub'),
        ];
    }
}
