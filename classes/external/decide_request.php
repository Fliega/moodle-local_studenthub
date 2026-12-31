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
use local_studenthub\local\extension_requests;

/**
 * Approves or declines a request for more time.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decide_request extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Request id'),
            'approve' => new external_value(PARAM_BOOL, 'True to approve, false to decline'),
            'date' => new external_value(PARAM_RAW, 'Another day as YYYY-MM-DD, empty for the day asked for', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Answers.
     *
     * @param int $id
     * @param bool $approve
     * @param string $date
     * @return array
     */
    public static function execute(int $id, bool $approve, string $date = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['id' => $id, 'approve' => $approve, 'date' => $date]
        );
        self::validate_context(\context_system::instance());
        // The rights in the assignment are checked together with the groups, before anything is said about the request.
        $request = extension_requests::decide($params['id'], $params['approve'], $params['date']);
        if (!$params['approve']) {
            return ['message' => get_string('extdeclinedtoast', 'local_studenthub')];
        }
        $date = userdate($request->granteddate, get_string('strftimedatetimeshort', 'langconfig'));
        return ['message' => get_string('extapprovedtoast', 'local_studenthub', $date)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['message' => new external_value(PARAM_RAW, 'Confirmation as plain text')]);
    }
}
