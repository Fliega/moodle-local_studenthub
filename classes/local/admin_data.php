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

namespace local_studenthub\local;

/**
 * Data of the Admin view.
 *
 * Site-wide figures are expensive on large sites, so they are calculated only by the scheduled task and
 * stored in the admin_kpis cache. A page never calculates them: when the cache is empty it shows that the
 * figures are being prepared and queues the calculation.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class admin_data {
    /** @var string Cache key of the site figures. */
    public const KEY = 'site';

    /** @var int Cohorts shown at most. */
    public const MAX_COHORTS = 6;

    /**
     * The cached figures, or null while they are being prepared.
     *
     * @return array|null
     */
    public static function get(): ?array {
        $data = \cache::make('local_studenthub', 'admin_kpis')->get(self::KEY);
        if (is_array($data)) {
            return self::localise($data);
        }
        $task = new \local_studenthub\task\compute_site_kpis();
        \core\task\manager::queue_adhoc_task($task, true);
        return null;
    }

    /**
     * Adds the names of the days and the cohorts in the language of the reader. The task runs without one.
     *
     * @param array $data Result of compute()
     * @return array
     */
    private static function localise(array $data): array {
        foreach ($data['days'] as &$day) {
            $day['label'] = userdate($day['day'] * DAYSECS + 12 * HOURSECS, '%a', 'UTC');
        }
        unset($day);
        foreach ($data['cohorts'] as &$cohort) {
            $context = \context::instance_by_id($cohort['contextid'], IGNORE_MISSING) ?: \context_system::instance();
            $cohort['name'] = format_string($cohort['name'], true, ['context' => $context, 'escape' => false]);
        }
        unset($cohort);
        return $data;
    }

    /**
     * Calculates and stores the figures. Called by the tasks only.
     *
     * @param int|null $now
     * @return array
     */
    public static function refresh(?int $now = null): array {
        $data = self::compute($now ?? time());
        \cache::make('local_studenthub', 'admin_kpis')->set(self::KEY, $data);
        return $data;
    }

    /**
     * Calculates the figures.
     *
     * @param int $now
     * @return array
     */
    public static function compute(int $now): array {
        global $DB;
        $week = $now - 7 * DAYSECS;
        $active = $DB->count_records_select(
            'user',
            'deleted = 0 AND suspended = 0 AND lastaccess >= ? AND id > ?',
            [$week, 1]
        );
        $daily = self::daily_logins($now, 14);
        $thisweek = array_sum(array_slice($daily, 7));
        $lastweek = array_sum(array_slice($daily, 0, 7));

        // Completion: completed (user, course) pairs among active enrolments in courses that track completion.
        $enrolled = (int)$DB->count_records_sql("SELECT COUNT(1) FROM (
                                                    SELECT DISTINCT ue.userid, e.courseid
                                                      FROM {user_enrolments} ue
                                                      JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                                                      JOIN {course} c ON c.id = e.courseid AND c.enablecompletion = 1
                                                     WHERE ue.status = 0) pairs");
        $completed = (int)$DB->count_records_sql("SELECT COUNT(1) FROM {course_completions} cc
                                                    JOIN {course} c ON c.id = cc.course AND c.enablecompletion = 1
                                                   WHERE cc.timecompleted > 0
                                                         AND EXISTS (SELECT 1 FROM {user_enrolments} ue
                                                                       JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                                                                      WHERE e.courseid = cc.course AND ue.userid = cc.userid
                                                                            AND ue.status = 0)");
        $completion = $enrolled ? round(100 * $completed / $enrolled, 1) : null;

        $compliance = self::compliance();
        $seats = config::int('seats');
        $monthly = $DB->count_records_select(
            'user',
            'deleted = 0 AND suspended = 0 AND lastaccess >= ? AND id > ?',
            [$now - 30 * DAYSECS, 1]
        );

        $days = [];
        foreach (array_slice($daily, 7, null, true) as $day => $count) {
            $days[] = ['day' => $day, 'value' => $count];
        }
        return [
            'time' => $now,
            'active' => $active,
            'activechange' => $lastweek ? (int)round(100 * ($thisweek - $lastweek) / $lastweek) : null,
            'completion' => $completion,
            'completiontarget' => config::int('completiontarget'),
            'compliance' => $compliance,
            'compliancetarget' => config::int('compliancetarget'),
            'seats' => $seats,
            'seatsused' => $monthly,
            'seatsfree' => $seats ? max(0, $seats - $monthly) : null,
            'users' => $DB->count_records_select('user', 'deleted = 0 AND id > ?', [1]),
            'days' => $days,
            'cohorts' => self::cohorts(),
        ];
    }

    /**
     * Distinct users who logged in, per day, oldest first.
     *
     * @param int $now
     * @param int $count Number of days.
     * @return array<int, int> Day number (days since 1970 in the time zone of the site) to users.
     */
    public static function daily_logins(int $now, int $count): array {
        global $DB;
        $offset = \core_date::get_server_timezone_object()->getOffset(new \DateTimeImmutable('@' . $now));
        $today = intdiv($now + $offset, DAYSECS);
        $out = [];
        for ($day = $today - $count + 1; $day <= $today; $day++) {
            $out[$day] = 0;
        }
        $enabled = explode(',', (string)get_config('tool_log', 'enabled_stores'));
        if (!in_array('logstore_standard', $enabled, true)) {
            return $out;
        }
        $rows = $DB->get_records_sql(
            "SELECT FLOOR((timecreated + $offset) / 86400) AS day, COUNT(DISTINCT userid) AS users
                                        FROM {logstore_standard_log}
                                       WHERE eventname = :event AND timecreated >= :since
                                    GROUP BY FLOOR((timecreated + $offset) / 86400)",
            ['event' => '\\core\\event\\user_loggedin', 'since' => ($today - $count + 1) * DAYSECS - $offset]
        );
        foreach ($rows as $row) {
            if (isset($out[(int)$row->day])) {
                $out[(int)$row->day] = (int)$row->users;
            }
        }
        return $out;
    }

    /**
     * Completion rate of the courses tagged as compliance training.
     *
     * @return float|null Percent, or null when no course carries the tag.
     */
    public static function compliance(): ?float {
        global $DB;
        $tag = config::str('compliancetag');
        if ($tag === '') {
            return null;
        }
        $courseids = $DB->get_fieldset_sql(
            "SELECT ti.itemid FROM {tag_instance} ti
                                              JOIN {tag} t ON t.id = ti.tagid
                                             WHERE ti.itemtype = 'course' AND ti.component = 'core' AND t.name = :tag",
            ['tag' => \core_text::strtolower($tag)]
        );
        if (!$courseids) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $courseids), SQL_PARAMS_NAMED);
        $row = $DB->get_record_sql(
            "SELECT COUNT(1) AS total, SUM(CASE WHEN cc.timecompleted > 0 THEN 1 ELSE 0 END) AS done
                                      FROM (SELECT DISTINCT ue.userid, e.courseid
                                              FROM {user_enrolments} ue
                                              JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                                             WHERE ue.status = 0 AND e.courseid $insql) pairs
                                 LEFT JOIN {course_completions} cc ON cc.userid = pairs.userid AND cc.course = pairs.courseid",
            $params
        );
        return (int)$row->total ? round(100 * (int)$row->done / (int)$row->total, 1) : null;
    }

    /**
     * Completion of the largest cohorts.
     *
     * @return array[]
     */
    public static function cohorts(): array {
        global $DB;
        $cohorts = $DB->get_records_sql("SELECT c.id, c.name, c.contextid, COUNT(cm.id) AS members
                                           FROM {cohort} c
                                           JOIN {cohort_members} cm ON cm.cohortid = c.id
                                          WHERE c.visible = 1
                                       GROUP BY c.id, c.name, c.contextid
                                       ORDER BY COUNT(cm.id) DESC, c.name ASC", [], 0, self::MAX_COHORTS);
        if (!$cohorts) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($cohorts), SQL_PARAMS_NAMED);
        $rates = $DB->get_records_sql("SELECT pairs.cohortid, COUNT(1) AS total,
                                              SUM(CASE WHEN cc.timecompleted > 0 THEN 1 ELSE 0 END) AS done
                                         FROM (SELECT DISTINCT m.cohortid, ue.userid, e.courseid
                                                 FROM {cohort_members} m
                                                 JOIN {user_enrolments} ue ON ue.userid = m.userid AND ue.status = 0
                                                 JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                                                 JOIN {course} co ON co.id = e.courseid AND co.enablecompletion = 1
                                                WHERE m.cohortid $insql) pairs
                                    LEFT JOIN {course_completions} cc ON cc.userid = pairs.userid AND cc.course = pairs.courseid
                                     GROUP BY pairs.cohortid", $params);
        $out = [];
        foreach ($cohorts as $cohort) {
            $rate = $rates[$cohort->id] ?? null;
            $out[] = ['id' => (int)$cohort->id,
                'name' => $cohort->name,
                'contextid' => (int)$cohort->contextid,
                'members' => (int)$cohort->members,
                'percent' => $rate && (int)$rate->total ? (int)round(100 * (int)$rate->done / (int)$rate->total) : null];
        }
        return $out;
    }

    /**
     * Site notices for the Admin: updates, cron, backups, maintenance mode and the hub broadcast. Cheap reads only.
     *
     * @return array[] Each with level (info, warning, danger), text and url.
     */
    public static function alerts(): array {
        global $CFG;
        $out = [];
        $updates = \core\update\checker::instance()->get_update_info('core', ['minmaturity' => MATURITY_STABLE]);
        if ($updates) {
            $latest = reset($updates);
            $out[] = ['level' => 'warning', 'icon' => 'i/warning', 'text' => get_string(
                'alertupdate',
                'local_studenthub',
                s($latest->release ?? $latest->version)
            ), 'url' => (new \moodle_url('/admin/index.php'))->out(false)];
        }
        $lastcron = (int)get_config('tool_task', 'lastcronstart');
        if (!$lastcron || $lastcron < time() - HOURSECS) {
            $out[] = ['level' => 'danger', 'icon' => 'i/warning', 'text' => $lastcron ? get_string(
                'alertcronlate',
                'local_studenthub',
                format_time(time() - $lastcron)
            ) : get_string('alertcronnever', 'local_studenthub'),
                'url' => (new \moodle_url('/admin/tool/task/scheduledtasks.php'))->out(false)];
        }
        $backup = \core\task\manager::get_scheduled_task(\core\task\automated_backup_task::class);
        if (get_config('backup', 'backup_auto_active') && $backup) {
            $next = $backup->get_next_scheduled_time();
            $out[] = ['level' => 'info', 'icon' => 'i/backup', 'text' => get_string(
                'alertbackup',
                'local_studenthub',
                userdate($next, get_string('strftimedatetimeshort', 'langconfig'))
            ),
                'url' => (new \moodle_url('/admin/settings.php', ['section' => 'automated']))->out(false)];
        } else {
            $out[] = ['level' => 'warning', 'icon' => 'i/backup', 'text' => get_string('alertbackupoff', 'local_studenthub'),
                'url' => (new \moodle_url('/admin/settings.php', ['section' => 'automated']))->out(false)];
        }
        if (!empty($CFG->maintenance_enabled)) {
            $out[] = ['level' => 'danger', 'icon' => 'i/warning', 'text' => get_string('alertmaintenance', 'local_studenthub'),
                'url' => (new \moodle_url('/admin/settings.php', ['section' => 'maintenancemode']))->out(false)];
        }
        if (config::str('broadcast') !== '') {
            $out[] = ['level' => 'info', 'icon' => 'i/info', 'text' => get_string('alertbroadcast', 'local_studenthub'),
                'url' => (new \moodle_url('/admin/settings.php', ['section' => 'local_studenthub_general']))->out(false)];
        }
        return $out;
    }
}
