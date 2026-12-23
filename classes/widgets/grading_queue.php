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
 * Unified queue of submissions waiting for grading across the teacher's courses.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading_queue extends base {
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
        $queue = teacher_data::queue($userid);
        $items = array_slice($queue['items'], 0, 8);
        foreach ($items as $i => &$item) {
            $item['first'] = $i === 0;
            $item['due'] = $item['duedate'] ? userdate($item['duedate'], get_string('strftimedatetimeshort', 'langconfig')) : '';
            $item['pendinglabel'] = get_string('pendingcount', 'local_studenthub', $item['pending']);
        }
        unset($item);
        $nextdue = 0;
        foreach ($queue['items'] as $item) {
            if ($item['duedate'] > time() && (!$nextdue || $item['duedate'] < $nextdue)) {
                $nextdue = $item['duedate'];
            }
        }
        return [
            'hasitems' => !empty($items),
            'items' => $items,
            'more' => max(0, count($queue['items']) - count($items)),
            'summary' => get_string('gradingsummary', 'local_studenthub', [
                'total' => $queue['total'],
                'courses' => $queue['courses'],
            ]),
            'waiting' => $queue['oldest'] ? format_time(time() - $queue['oldest']) : '',
            'nextdue' => $nextdue ? userdate($nextdue, get_string('strftimedaydate', 'langconfig')) : '',
        ];
    }
}
