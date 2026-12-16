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

use local_studenthub\local\admin_data;

/**
 * Site health figures: active users, completion, compliance and seats. Calculated by the scheduled task.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_kpis extends base {

    /**
     * View.
     *
     * @return string
     */
    public function view(): string {
        return 'admin';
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
        $data = admin_data::get();
        if (!$data) {
            return ['pending' => true];
        }
        $number = static fn($v, $d = 0) => $v === null ? '–' : format_float((float)$v, $d, true, true);
        $complianceok = $data['compliance'] !== null && $data['compliance'] >= $data['compliancetarget'];
        return [
            'pending' => false,
            'active' => $number($data['active']),
            'hasactivechange' => $data['activechange'] !== null,
            'activechange' => get_string('weekchange', 'local_studenthub', ($data['activechange'] >= 0 ? '+' : '') .
                $data['activechange']),
            'activeup' => (int)$data['activechange'] >= 0,
            'completion' => $data['completion'] === null ? '–' : $number($data['completion'], 1) . ' %',
            'completionwidth' => (int)round((float)$data['completion']),
            'completiontarget' => get_string('target', 'local_studenthub', $data['completiontarget'] . ' %'),
            'compliance' => $data['compliance'] === null ? '–' : $number($data['compliance'], 1) . ' %',
            'hascompliance' => $data['compliance'] !== null,
            'compliancewidth' => (int)round((float)$data['compliance']),
            'compliancestate' => $data['compliance'] === null ? get_string('compliancenone', 'local_studenthub')
                : get_string($complianceok ? 'compliance_ontrack' : 'compliance_behind', 'local_studenthub'),
            'complianceok' => $complianceok,
            'hasseats' => (bool)$data['seats'],
            'seatsfree' => $data['seats'] ? get_string('seatsfree', 'local_studenthub', $number($data['seatsfree'])) : '',
            'seatsused' => $data['seats'] ? (int)round(100 * min($data['seatsused'], $data['seats']) / $data['seats']) : 0,
            'users' => $number($data['users']),
            'updated' => userdate($data['time'], get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }
}
