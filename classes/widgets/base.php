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

namespace local_studenthub\widgets;

/**
 * Shared parts of the widgets.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base implements widget_interface {
    /**
     * Short name from the class name.
     *
     * @return string
     */
    public function name(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function template(): string {
        return 'local_studenthub/widget_' . $this->name();
    }

    /**
     * Title shown on the card and in the customize drawer.
     *
     * @return string
     */
    public function title(): string {
        return get_string('widget_' . $this->name(), 'local_studenthub');
    }

    /**
     * Light widgets render with the page.
     *
     * @return bool
     */
    public function async(): bool {
        return false;
    }

    /**
     * Nothing urgent by default.
     *
     * @param int $userid
     * @return bool
     */
    public function urgent(int $userid): bool {
        return false;
    }

    /**
     * Available by default.
     *
     * @param int $userid
     * @return bool
     */
    public function available(int $userid): bool {
        return true;
    }
}
