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
 * Event observers of local_studenthub: targeted cache invalidation.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\core\event\course_module_completion_updated', 'callback' => '\local_studenthub\observer::student_changed'],
    ['eventname' => '\core\event\course_completed', 'callback' => '\local_studenthub\observer::student_changed'],
    ['eventname' => '\core\event\course_viewed', 'callback' => '\local_studenthub\observer::course_viewed'],
    ['eventname' => '\core\event\badge_awarded', 'callback' => '\local_studenthub\observer::student_changed'],
    ['eventname' => '\core\event\user_enrolment_created', 'callback' => '\local_studenthub\observer::enrolment_changed'],
    ['eventname' => '\core\event\user_enrolment_updated', 'callback' => '\local_studenthub\observer::enrolment_changed'],
    ['eventname' => '\core\event\user_enrolment_deleted', 'callback' => '\local_studenthub\observer::enrolment_changed'],
    ['eventname' => '\core\event\role_assigned', 'callback' => '\local_studenthub\observer::roles_changed'],
    ['eventname' => '\core\event\role_unassigned', 'callback' => '\local_studenthub\observer::roles_changed'],
    ['eventname' => '\core\event\role_capability_updated', 'callback' => '\local_studenthub\observer::capabilities_changed'],
    ['eventname' => '\mod_assign\event\assessable_submitted', 'callback' => '\local_studenthub\observer::grading_changed'],
    ['eventname' => '\mod_assign\event\submission_graded', 'callback' => '\local_studenthub\observer::grading_changed'],
    ['eventname' => '\core\event\user_graded', 'callback' => '\local_studenthub\observer::grading_changed'],
    ['eventname' => '\core\event\course_deleted', 'callback' => '\local_studenthub\observer::course_deleted'],
    ['eventname' => '\core\event\course_module_deleted', 'callback' => '\local_studenthub\observer::module_deleted'],
    ['eventname' => '\core\event\course_reset_ended', 'callback' => '\local_studenthub\observer::course_reset'],
    ['eventname' => '\core\event\user_deleted', 'callback' => '\local_studenthub\observer::user_deleted'],
    ['eventname' => '\mod_assign\event\extension_granted', 'callback' => '\local_studenthub\observer::extension_granted'],
];
