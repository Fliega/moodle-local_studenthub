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
 * Asks the teachers of an assignment for more time.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_extension extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'date' => new external_value(PARAM_RAW, 'New day as YYYY-MM-DD'),
            'reason' => new external_value(PARAM_RAW, 'Explanation as plain text', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Asks.
     *
     * @param int $cmid
     * @param string $date
     * @param string $reason
     * @return array
     */
    public static function execute(int $cmid, string $date, string $reason = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'date' => $date, 'reason' => $reason]
        );
        $context = \context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('local/studenthub:requestextension', $context);
        extension_requests::ask($params['cmid'], $params['date'], $params['reason']);
        return ['message' => get_string('extsent', 'local_studenthub')];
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
