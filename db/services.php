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
 * AJAX functions of local_studenthub. All need a logged-in session; there is no external consumer.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_studenthub_save_layout' => [
        'classname' => \local_studenthub\external\save_layout::class,
        'description' => 'Saves the hub layout of the current user for one view, for example order, density and shortcuts.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:view',
    ],
    'local_studenthub_reset_layout' => [
        'classname' => \local_studenthub\external\reset_layout::class,
        'description' => 'Resets the hub layout of the current user for one view to the Admin blueprint.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:view',
    ],
    'local_studenthub_load_widget' => [
        'classname' => \local_studenthub\external\load_widget::class,
        'description' => 'Returns the data of a widget that loads after the first paint.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:view',
    ],
    'local_studenthub_search' => [
        'classname' => \local_studenthub\external\search::class,
        'description' => 'Searches courses, activities, discussions, events and, for Admins, users and settings the user may see.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:view',
    ],
    'local_studenthub_ask_ai' => [
        'classname' => \local_studenthub\external\ask_ai::class,
        'description' => 'Answers a question with the core AI subsystem, grounded in search results the user may see.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:useai',
    ],
    'local_studenthub_message_inactive' => [
        'classname' => \local_studenthub\external\message_inactive::class,
        'description' => 'Sends a message to the students of a course who have been inactive for a number of days.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:messageinactive, moodle/site:sendmessage, moodle/course:bulkmessaging',
    ],
    'local_studenthub_request_extension' => [
        'classname' => \local_studenthub\external\request_extension::class,
        'description' => 'Asks the teachers of an assignment for more time.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:requestextension, mod/assign:submit',
    ],
    'local_studenthub_withdraw_request' => [
        'classname' => \local_studenthub\external\withdraw_request::class,
        'description' => 'Takes back an own request for more time that has no answer yet.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => '',
    ],
    'local_studenthub_decide_request' => [
        'classname' => \local_studenthub\external\decide_request::class,
        'description' => 'Approves or declines the request of a student for more time.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/studenthub:viewteacher, mod/assign:grantextension',
    ],
];
