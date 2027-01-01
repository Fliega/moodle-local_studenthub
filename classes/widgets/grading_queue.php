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

use local_studenthub\local\extension_requests;
use local_studenthub\local\teacher_data;

/**
 * Unified queue of submissions waiting for grading across the teacher's courses.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading_queue extends base {
    /** @var int Requests for more time shown at once. */
    private const REQUESTS = 5;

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
     * Students wait for an answer, so open requests also show when the teacher has hidden the widget.
     *
     * @param int $userid
     * @return bool
     */
    public function urgent(int $userid): bool {
        return (bool)extension_requests::open_for($userid);
    }

    /**
     * Requests for more time that wait for an answer.
     *
     * @param int $userid
     * @return array
     */
    private static function requests(int $userid): array {
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $open = extension_requests::open_for($userid);
        $items = [];
        foreach (array_slice($open, 0, self::REQUESTS) as $request) {
            [$assign] = extension_requests::assignment((int)$request->cm->id, $userid);
            $due = extension_requests::effective_due($assign, (int)$request->userid);
            $days = extension_requests::days($due);
            $items[] = [
                'id' => (int)$request->id,
                'student' => fullname($request),
                'course' => format_string($request->cm->get_course()->fullname, true, ['escape' => false]),
                'activity' => $request->cm->get_formatted_name(['escape' => false]),
                // Empty when the deadline was removed while the request was waiting.
                'due' => $due ? userdate($due, $format) : '',
                'wanted' => userdate((int)$request->requesteddate, $format),
                'reason' => (string)$request->reason,
                // The day asked for may have passed while the request was waiting. Only another day can be approved then.
                'late' => (int)$request->requesteddate <= max($due, time()),
                'min' => $days['min'],
                'value' => max($days['min'], extension_requests::day((int)$request->requesteddate)),
            ];
        }
        return ['hasrequests' => (bool)$items, 'requests' => $items, 'morerequests' => count($open) - count($items)];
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
        return self::requests($userid) + [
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
