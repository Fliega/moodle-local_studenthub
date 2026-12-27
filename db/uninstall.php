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

/**
 * Uninstall steps of local_studenthub.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Removes the personal layouts and the home page choice that point at the hub.
 *
 * @return bool
 */
function xmldb_local_studenthub_uninstall() {
    global $DB, $CFG;
    $DB->delete_records_select('user_preferences', $DB->sql_like('name', ':name'), ['name' => 'local_studenthub\_%']);
    // The values of preferences are long texts in newer versions of Moodle.
    $DB->delete_records_select(
        'user_preferences',
        'name = :name AND ' . $DB->sql_compare_text('value') . ' = ' . $DB->sql_compare_text(':value'),
        ['name' => 'user_home_page_preference', 'value' => '/local/studenthub/index.php']
    );
    if (($CFG->defaulthomepage ?? '') === '/local/studenthub/index.php') {
        set_config('defaulthomepage', HOMEPAGE_MY);
    }
    return true;
}
