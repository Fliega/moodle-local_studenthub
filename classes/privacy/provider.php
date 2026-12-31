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

namespace local_studenthub\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_studenthub\local\extension_requests;

/**
 * Privacy provider.
 *
 * The hub stores the user's layouts and last view in user preferences, and requests for more time in a table until the
 * retention period ends. Everything else is cached aggregates that expire within hours. The optional AI search sends the
 * question and result titles to the site's core AI provider, which core_ai declares and logs.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (\local_studenthub\local\views::ALL as $view) {
            $collection->add_user_preference('local_studenthub_layout_' . $view, 'privacy:metadata:preference:layout');
        }
        $collection->add_user_preference('local_studenthub_lastview', 'privacy:metadata:preference:lastview');
        $collection->add_database_table(extension_requests::TABLE, [
            'userid' => 'privacy:metadata:requests:userid',
            'assignid' => 'privacy:metadata:requests:assignid',
            'status' => 'privacy:metadata:requests:status',
            'requesteddate' => 'privacy:metadata:requests:requesteddate',
            'granteddate' => 'privacy:metadata:requests:granteddate',
            'reason' => 'privacy:metadata:requests:reason',
            'deciderid' => 'privacy:metadata:requests:deciderid',
            'timecreated' => 'privacy:metadata:requests:timecreated',
            'timemodified' => 'privacy:metadata:requests:timemodified',
        ], 'privacy:metadata:requests');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        return $collection;
    }

    /**
     * Exports the preferences of a user.
     *
     * @param int $userid
     * @return void
     */
    public static function export_user_preferences(int $userid) {
        foreach (\local_studenthub\local\views::ALL as $view) {
            $value = get_user_preferences('local_studenthub_layout_' . $view, null, $userid);
            if ($value === null) {
                continue;
            }
            $data = json_decode((string)$value, true) ?: [];
            $description = get_string('privacy:export:layout', 'local_studenthub', (object)[
                'view' => get_string('view_' . $view, 'local_studenthub'),
                'order' => implode(', ', array_merge((array)($data['main'] ?? []), (array)($data['side'] ?? []))),
                'hidden' => implode(', ', (array)($data['hidden'] ?? [])) ?: '-',
                'density' => (string)($data['density'] ?? ''),
                'shortcuts' => implode(', ', array_map(
                    static fn($s) => ($s['label'] ?? '') . ' (' . ($s['url'] ?? '') . ')',
                    (array)($data['shortcuts'] ?? [])
                )) ?: '-',
            ]);
            writer::export_user_preference('local_studenthub', 'local_studenthub_layout_' . $view, $value, $description);
        }
        $last = get_user_preferences('local_studenthub_lastview', null, $userid);
        if ($last !== null) {
            writer::export_user_preference(
                'local_studenthub',
                'local_studenthub_lastview',
                $last,
                get_string('privacy:metadata:preference:lastview', 'local_studenthub')
            );
        }
    }

    /**
     * Assignments in which a user has asked for more time or answered such a request.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            "SELECT ctx.id
               FROM {local_studenthub_requests} r
               JOIN {modules} m ON m.name = 'assign'
               JOIN {course_modules} cm ON cm.instance = r.assignid AND cm.module = m.id
               JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
              WHERE r.userid = :userid OR r.deciderid = :deciderid",
            ['level' => CONTEXT_MODULE, 'userid' => $userid, 'deciderid' => $userid]
        );
        return $list;
    }

    /**
     * People with a request in an assignment, and those who answered.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        $assignid = self::assignid($userlist->get_context());
        if ($assignid) {
            $table = extension_requests::TABLE;
            $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE assignid = :id", ['id' => $assignid]);
            $userlist->add_from_sql(
                'deciderid',
                "SELECT deciderid FROM {{$table}} WHERE assignid = :id AND deciderid <> 0",
                ['id' => $assignid]
            );
        }
    }

    /**
     * Exports the requests of a user, and which requests the user answered.
     *
     * The explanation belongs to the student, so it is not part of the export of a teacher.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $assignid = self::assignid($context);
            if (!$assignid) {
                continue;
            }
            $own = $DB->get_records(extension_requests::TABLE, ['assignid' => $assignid, 'userid' => $userid]);
            $answered = $DB->get_records(extension_requests::TABLE, ['assignid' => $assignid, 'deciderid' => $userid]);
            $data = [
                'requests' => array_map([self::class, 'export_row'], array_values($own)),
                'answered' => array_map(
                    static fn(\stdClass $row): array => array_diff_key(self::export_row($row), ['reason' => 1]),
                    array_values($answered)
                ),
            ];
            if (array_filter($data)) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_studenthub')], (object)$data);
            }
        }
    }

    /**
     * Deletes all requests of an assignment.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        $assignid = self::assignid($context);
        if ($assignid) {
            extension_requests::delete(['assignid' => $assignid]);
        }
    }

    /**
     * Deletes the requests of a user. From requests of others only the name of the teacher is removed.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users($context, [(int)$contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the requests of several users in one assignment.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes requests of users and takes them out as the person who answered.
     *
     * @param \context $context
     * @param int[] $userids
     * @return void
     */
    private static function delete_users(\context $context, array $userids): void {
        global $DB;
        $assignid = self::assignid($context);
        if (!$assignid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['assignid'] = $assignid;
        $DB->delete_records_select(extension_requests::TABLE, "assignid = :assignid AND userid $insql", $params);
        $DB->set_field_select(extension_requests::TABLE, 'deciderid', 0, "assignid = :assignid AND deciderid $insql", $params);
    }

    /**
     * The assignment of a context.
     *
     * @param \context $context
     * @return int 0 for every other context.
     */
    private static function assignid(\context $context): int {
        if (!$context instanceof \context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('assign', $context->instanceid);
        return $cm ? (int)$cm->instance : 0;
    }

    /**
     * One request in readable form.
     *
     * @param \stdClass $row
     * @return array
     */
    private static function export_row(\stdClass $row): array {
        return [
            'status' => get_string('extstatus' . (int)$row->status, 'local_studenthub'),
            'requesteddate' => transform::datetime($row->requesteddate),
            'granteddate' => $row->granteddate ? transform::datetime($row->granteddate) : null,
            'reason' => $row->reason,
            'timecreated' => transform::datetime($row->timecreated),
            'timemodified' => transform::datetime($row->timemodified),
        ];
    }
}
