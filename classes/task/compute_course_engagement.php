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

namespace local_studenthub\task;

use local_studenthub\local\teacher_data;

/**
 * Calculates the engagement figures of one course that a teacher opened before the scheduled task reached it.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compute_course_engagement extends \core\task\adhoc_task {

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcourseengagement', 'local_studenthub');
    }

    /**
     * Runs.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        $courseid = (int)($this->get_custom_data()->courseid ?? 0);
        if (!$courseid || !$DB->record_exists('course', ['id' => $courseid])) {
            mtrace('local_studenthub: course ' . $courseid . ' no longer exists');
            return;
        }
        \cache::make('local_studenthub', 'course_engagement')->set($courseid, teacher_data::compute_engagement($courseid));
        mtrace('local_studenthub: engagement of course ' . $courseid . ' calculated');
    }
}
