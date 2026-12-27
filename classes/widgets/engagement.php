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

use local_studenthub\local\charts;
use local_studenthub\local\config;
use local_studenthub\local\teacher_data;

/**
 * Class engagement across the teacher's courses as a radar, with inactive students and an outreach action.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class engagement extends base {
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
        $data = teacher_data::engagement($userid);
        $axes = array_values(array_filter($data['dimensions'], static fn($d) => $d['value'] !== null));
        $days = config::int('inactivedays');
        return charts::radar($axes) + [
            'axes' => $axes,
            'charttitle' => get_string('engagementchart', 'local_studenthub'),
            'pending' => $data['pending'] && !$axes,
            'wholecourse' => $data['limited'] && $axes,
            'inactive' => $data['inactive'],
            'hasinactive' => $data['inactive'] > 0,
            'inactivelabel' => get_string('inactivestudents', 'local_studenthub', ['count' => $data['inactive'], 'days' => $days]),
            'days' => $days,
            'courses' => $data['courses'],
            'defaultmessage' => get_string('inactivemessagedefault', 'local_studenthub'),
        ];
    }
}
