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

namespace local_studenthub\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_studenthub\local\config;
use local_studenthub\local\teacher_data;

/**
 * Sends one message to every student of a course who has not opened it for the configured number of days.
 *
 * Needs the same permissions as sending a message from the participants page. In separate groups, only students of
 * the sender's groups are reached.
 *
 * Uses Moodle's messaging, so students receive it through their own notification preferences and can reply.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_inactive extends external_api {
    /** @var int Recipients per call at most, to keep one click from flooding a large course. */
    public const MAX_RECIPIENTS = 300;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'message' => new external_value(PARAM_RAW, 'Plain text message'),
        ]);
    }

    /**
     * Sends.
     *
     * @param int $courseid
     * @param string $message
     * @return array
     */
    public static function execute(int $courseid, string $message): array {
        global $USER, $CFG;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'message' => $message]);
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('local/studenthub:messageinactive', $context);
        require_capability('moodle/site:sendmessage', $context);
        require_capability('moodle/course:bulkmessaging', $context);
        if (empty($CFG->messaging)) {
            throw new \moodle_exception('disabled', 'message');
        }
        $text = trim(fix_utf8($params['message']));
        if ($text === '' || \core_text::strlen($text) > 4000) {
            throw new \invalid_parameter_exception('The message must have 1 to 4000 characters');
        }
        $days = config::int('inactivedays');
        $students = array_slice(teacher_data::inactive_students(
            $params['courseid'],
            $days,
            teacher_data::group_limit($params['courseid'], (int)$USER->id)
        ), 0, self::MAX_RECIPIENTS);
        require_once($CFG->dirroot . '/message/lib.php');
        $sent = 0;
        foreach ($students as $student) {
            // Respect each student's messaging privacy settings and blocks.
            if (
                (int)$student->id === (int)$USER->id ||
                    !\core_message\api::can_send_message((int)$student->id, (int)$USER->id)
            ) {
                continue;
            }
            // The list holds names only, and the message needs the language of its reader.
            if (message_post_message($USER, \core_user::get_user((int)$student->id, '*', MUST_EXIST), $text, FORMAT_PLAIN)) {
                $sent++;
            }
        }
        if ($sent) {
            \local_studenthub\event\inactive_students_messaged::fire($context->id, ['count' => $sent, 'days' => $days]);
        }
        return ['sent' => $sent];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['sent' => new external_value(PARAM_INT, 'Messages sent')]);
    }
}
