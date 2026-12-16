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

use local_studenthub\local\admin_data;
use local_studenthub\local\config;
use local_studenthub\local\teacher_data;

/**
 * Pre-calculates the Admin KPIs and the engagement figures of active courses.
 *
 * Runs every 30 minutes by default. Courses count as active when somebody opened them in the last 30 days;
 * the rest keep their last figures until the cache expires.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aggregate_analytics extends \core\task\scheduled_task {

    /** @var int Courses handled per run at most. */
    public const MAX_COURSES = 2000;

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskaggregate', 'local_studenthub');
    }

    /**
     * Runs.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        if (!config::enabled()) {
            mtrace('local_studenthub: the hub is disabled, nothing to do');
            return;
        }
        $start = microtime(true);
        admin_data::refresh();
        $courseids = $DB->get_fieldset_sql('SELECT courseid FROM {user_lastaccess}
                                             WHERE timeaccess > ? AND courseid > ?
                                          GROUP BY courseid
                                          ORDER BY MAX(timeaccess) DESC', [time() - 30 * DAYSECS, SITEID]);
        $courseids = array_slice(array_map('intval', $courseids), 0, self::MAX_COURSES);
        $cache = \cache::make('local_studenthub', 'course_engagement');
        $done = 0;
        foreach ($courseids as $courseid) {
            if (!$DB->record_exists('course', ['id' => $courseid])) {
                continue;
            }
            teacher_data::purge_course($courseid);
            $cache->set($courseid, teacher_data::compute_engagement($courseid));
            $done++;
        }
        \local_studenthub\event\analytics_aggregated::fire(\context_system::instance()->id, ['courses' => $done]);
        mtrace(sprintf('local_studenthub: KPIs and %d course(s) calculated in %.1f s', $done, microtime(true) - $start));
    }
}
