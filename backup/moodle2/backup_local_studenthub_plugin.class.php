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
 * Backup of the choice about requests for more time in a course.
 *
 * The requests themselves are left out: they are answered within days, deleted after a set time, and an approved date is
 * part of the backup of the assignment.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_studenthub_plugin extends backup_local_plugin {
    /**
     * Course level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $course = new backup_nested_element('courseoptions', ['id'], ['extensions']);
        $wrapper->add_child($course);
        $course->set_source_table('local_studenthub_course', ['courseid' => backup::VAR_COURSEID]);
        return $plugin;
    }
}
