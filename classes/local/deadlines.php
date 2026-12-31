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
 * The deadlines in the timeline of a student.
 *
 * They come from the calendar of Moodle, like those of the Timeline block. For an assignment with an extension the calendar
 * keeps the general due date and adds a second entry for the extension. The hub shows one entry with the date that counts.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deadlines {
    /** @var int Deadlines shown. */
    public const LIMIT = 6;

    /** @var int Overdue ones among them at most, so that old work does not push out what comes next. */
    public const OVERDUE_LIMIT = 3;

    /** @var int[] Days to look back for overdue work, step by step. */
    private const PERIODS = [1, 3, 7, extension_requests::LATE_DAYS];

    /**
     * What the current user has to do: a few overdue items, then the next ones, soonest first.
     *
     * The assignment runs about twenty queries for each entry of the calendar, so no more entries are read than needed.
     *
     * @param int $userid Has to be the current user, because the calendar only answers for that person.
     * @return array[]
     */
    public static function for_user(int $userid): array {
        global $CFG, $USER;
        if ((int)$USER->id !== $userid) {
            return [];
        }
        // The event constants are not loaded in a web service request.
        require_once($CFG->dirroot . '/calendar/lib.php');
        $now = time();
        $extensions = self::extensions($userid);
        $overdue = self::overdue($userid, $now, $extensions);
        // Entries of assignments with an extension are left out, so more has to be read when there are any.
        $next = array_merge(
            self::from_calendar($now, null, $extensions ? 3 * self::LIMIT : self::LIMIT, $extensions),
            self::extended($userid, array_filter($extensions, static fn(\stdClass $row): bool =>
                (int)$row->extensionduedate >= $now), self::LIMIT)
        );
        $next = array_slice(self::sorted($next), 0, self::LIMIT - count($overdue));
        return array_merge($overdue, array_map(static fn(array $item): array => self::finish($item, $userid), $next));
    }

    /**
     * The latest overdue items.
     *
     * Work stays while something can be done about it. The rest leaves after a day.
     *
     * @param int $userid
     * @param int $now
     * @param \stdClass[] $extensions
     * @return array[]
     */
    private static function overdue(int $userid, int $now, array $extensions): array {
        $kept = [];
        $to = $now - 1;
        foreach (self::PERIODS as $days) {
            $from = $now - $days * DAYSECS;
            $rows = array_filter($extensions, static fn(\stdClass $row): bool =>
                (int)$row->extensionduedate >= $from && (int)$row->extensionduedate <= $to);
            $items = array_merge(
                // The calendar returns the oldest first and at most 50.
                self::from_calendar($from, $to, 50, $extensions),
                self::extended($userid, array_reverse($rows, true), self::OVERDUE_LIMIT)
            );
            foreach (array_reverse(self::sorted($items)) as $item) {
                $item = self::finish($item, $userid);
                if ($item['timestamp'] >= $now - DAYSECS || $item['actionable'] || $item['canask'] || $item['requestopen']) {
                    array_unshift($kept, $item);
                }
                if (count($kept) >= self::OVERDUE_LIMIT) {
                    return $kept;
                }
            }
            $to = $from - 1;
        }
        return $kept;
    }

    /**
     * Sorts items by date.
     *
     * @param array[] $items
     * @return array[]
     */
    private static function sorted(array $items): array {
        usort($items, static fn(array $a, array $b): int => [$a['timestamp'], $a['name']] <=> [$b['timestamp'], $b['name']]);
        return $items;
    }

    /**
     * Entries of the calendar in a period, without assignments whose date was moved by an extension.
     *
     * @param int $from
     * @param int|null $to
     * @param int $limit At most 50.
     * @param \stdClass[] $extensions
     * @return array[]
     */
    private static function from_calendar(int $from, ?int $to, int $limit, array $extensions): array {
        $items = [];
        foreach (\core_calendar\local\api::get_action_events_by_timesort($from, $to, null, $limit) as $event) {
            $module = $event->get_course_module();
            $time = $event->get_times()->get_sort_time()->getTimestamp();
            $type = $module && $module->get('modname') === 'assign' ? $event->get_type() : '';
            if ($type === 'extension') {
                continue;
            }
            // Assignments also have entries for the expected completion. Only the due date can be extended.
            if ($type === 'due' && (int)($extensions[(int)$module->get('instance')]->extensionduedate ?? 0) >= $time) {
                continue;
            }
            $course = $event->get_course() ? (string)$event->get_course()->get('fullname') : '';
            $items[] = [
                'name' => format_string($event->get_name(), true, ['escape' => false]),
                'course' => format_string($course, true, ['escape' => false]),
                'url' => $event->get_action()->get_url()->out(false),
                'actionable' => $event->get_action()->is_actionable(),
                'timestamp' => $time,
                'extended' => false,
                'assigncmid' => $type === 'due' ? (int)$module->get('id') : 0,
            ];
        }
        return $items;
    }

    /**
     * Extensions of a student that still matter.
     *
     * @param int $userid
     * @return \stdClass[] Course and date by assignment id.
     */
    private static function extensions(int $userid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT a.id, a.course, f.extensionduedate
               FROM {assign_user_flags} f
               JOIN {assign} a ON a.id = f.assignment
              WHERE f.userid = :userid AND f.extensionduedate > :since
           ORDER BY f.extensionduedate, a.id",
            ['userid' => $userid, 'since' => time() - extension_requests::LATE_DAYS * DAYSECS],
            0,
            100
        );
    }

    /**
     * Assignments with an extension, dated by it.
     *
     * @param int $userid
     * @param \stdClass[] $extensions Rows of extensions(), the most important first.
     * @param int $limit
     * @return array[]
     */
    private static function extended(int $userid, array $extensions, int $limit): array {
        $courses = $extensions ? enrol_get_my_courses(['id', 'fullname']) : [];
        $items = [];
        foreach (array_filter($extensions, static fn(\stdClass $row): bool => isset($courses[$row->course])) as $row) {
            if (count($items) >= $limit) {
                break;
            }
            $cm = get_fast_modinfo((int)$row->course, $userid)->get_instances_of('assign')[(int)$row->id] ?? null;
            if (!$cm || !$cm->uservisible) {
                continue;
            }
            [$assign] = extension_requests::assignment((int)$cm->id, $userid);
            if (extension_requests::effective_due($assign, $userid) > (int)$row->extensionduedate) {
                // The due date is later than the extension, for example after an exception. The calendar has the entry.
                continue;
            }
            // The assignment itself decides whether there is something left to do, as for every entry of the calendar.
            $action = mod_assign_core_calendar_provide_event_action(
                new \calendar_event((object)['id' => 0, 'courseid' => (int)$row->course, 'instance' => (int)$row->id,
                    'modulename' => 'assign', 'eventtype' => 'due', 'timestart' => (int)$row->extensionduedate]),
                new \core_calendar\action_factory(),
                $userid
            );
            if ($action) {
                $items[] = [
                    'name' => get_string('calendardue', 'assign', $cm->get_formatted_name(['escape' => false])),
                    'course' => format_string($courses[$row->course]->fullname, true, ['escape' => false]),
                    'url' => $action->get_url()->out(false),
                    'actionable' => $action->is_actionable(),
                    'timestamp' => (int)$row->extensionduedate,
                    'extended' => true,
                    'assigncmid' => (int)$cm->id,
                ];
            }
        }
        return $items;
    }

    /**
     * Adds what the template needs, with the request for more time where there is one.
     *
     * @param array $item
     * @param int $userid
     * @return array
     */
    private static function finish(array $item, int $userid): array {
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $now = time();
        $item += [
            'time' => userdate($item['timestamp'], $format),
            'overdue' => $item['timestamp'] < $now,
            'soon' => $item['timestamp'] >= $now && $item['timestamp'] < $now + DAYSECS,
            'canask' => false,
            'requestopen' => false,
            'declined' => false,
        ];
        if (!$item['assigncmid']) {
            return $item;
        }
        [$assign, $cm] = extension_requests::assignment($item['assigncmid'], $userid);
        $request = extension_requests::find((int)$cm->instance, $userid);
        $item['canask'] = extension_requests::can_ask($assign, $cm, $userid, $request);
        if ($item['canask']) {
            $item += extension_requests::days($item['timestamp']) + ['reasonmax' => extension_requests::REASON_MAX];
        }
        if ($request && (int)$request->status === extension_requests::OPEN) {
            $item['requestopen'] = true;
            $item['requestid'] = (int)$request->id;
            $item['requested'] = userdate((int)$request->requesteddate, $format);
        }
        $item['declined'] = $request && (int)$request->status === extension_requests::DECLINED;
        return $item;
    }
}
