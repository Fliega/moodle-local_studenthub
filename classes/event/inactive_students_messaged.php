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

namespace local_studenthub\event;

/**
 * Event: inactive students messaged.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inactive_students_messaged extends base {
    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventinactivestudentsmessaged', 'local_studenthub');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "{$this->who()} sent a message to {$this->other['count']} student(s) of the course with id "
            . "'{$this->courseid}' who were inactive for at least {$this->other['days']} days.";
    }

    /**
     * URL.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/user/index.php', ['id' => $this->courseid]);
    }

    /**
     * Keys that must be present in other.
     *
     * @return string[]
     */
    protected static function required_other(): array {
        return ['count', 'days'];
    }
}
