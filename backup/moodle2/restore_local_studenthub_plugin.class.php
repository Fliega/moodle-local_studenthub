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
 * Restore of the choice about requests for more time in a course.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_studenthub_plugin extends restore_local_plugin {
    /**
     * Course level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [new restore_path_element('local_studenthub_courseoptions', $this->get_pathfor('/courseoptions'))];
    }

    /**
     * Stores the choice in a new course, or in an existing one when its settings are overwritten.
     *
     * @param array $data
     * @return void
     */
    public function process_local_studenthub_courseoptions($data) {
        $overwrite = $this->task->setting_exists('overwrite_conf') && $this->task->get_setting_value('overwrite_conf');
        if ((int)$this->task->get_target() === backup::TARGET_NEW_COURSE || $overwrite) {
            \local_studenthub\local\extension_requests::set_course($this->task->get_courseid(), !empty($data['extensions']));
        }
    }
}
