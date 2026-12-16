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
use local_studenthub\local\student_data;

/**
 * Learning momentum: progress per subject as a radar, with the study streak and completed courses.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class momentum extends base {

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
     * Charts load after the first paint.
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
        $data = student_data::get($userid);
        return charts::radar($data['subjects']) + [
            'axes' => $data['subjects'],
            'charttitle' => get_string('progresspersubject', 'local_studenthub'),
            'hasbars' => count($data['subjects']) > 0 && count($data['subjects']) < 3,
            'streak' => $data['streak'],
            'streaklabel' => get_string('streakdays', 'local_studenthub', $data['streak']),
            'creditlabel' => get_string('credit_' . config::str('creditlabel'), 'local_studenthub', $data['completed']),
        ];
    }
}
