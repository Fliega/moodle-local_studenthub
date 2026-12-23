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

namespace local_studenthub;

/**
 * Calls web service functions the way the hub page does.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait webservice_helper {
    /**
     * Calls a function as the current user, with the session key of that user.
     *
     * @param string $function
     * @param array $args
     * @return array
     */
    protected function call_service(string $function, array $args): array {
        $_POST['sesskey'] = sesskey();
        try {
            return \core_external\external_api::call_external_function($function, $args, true);
        } finally {
            unset($_POST['sesskey']);
        }
    }
}
