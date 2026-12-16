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

/**
 * Calculates the Admin KPIs when an Admin opens the hub before the scheduled task ran.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compute_site_kpis extends \core\task\adhoc_task {

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksitekpis', 'local_studenthub');
    }

    /**
     * Runs.
     *
     * @return void
     */
    public function execute() {
        $start = microtime(true);
        \local_studenthub\local\admin_data::refresh();
        mtrace(sprintf('local_studenthub: site KPIs calculated in %.1f s', microtime(true) - $start));
    }
}
