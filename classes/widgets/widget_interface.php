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
 * A hub widget.
 *
 * Widgets are rendered with one Mustache template each. Light widgets are rendered on the server with the
 * first paint; widgets marked async show a placeholder and are filled through local_studenthub_load_widget,
 * which renders the same template in the browser.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface widget_interface {
    /**
     * Short name, unique across all views: lower-case letters and underscores.
     *
     * @return string
     */
    public function name(): string;

    /**
     * The view the widget belongs to: student, teacher or admin.
     *
     * @return string
     */
    public function view(): string;

    /**
     * Default column: main (8 of 12 columns) or side (4 of 12).
     *
     * @return string
     */
    public function column(): string;

    /**
     * Whether the widget loads after the first paint.
     *
     * @return bool
     */
    public function async(): bool;

    /**
     * Whether the widget can work on this site and for this user (for example badges switched on).
     *
     * @param int $userid
     * @return bool
     */
    public function available(int $userid): bool;

    /**
     * Whether the widget has something that must not be missed. It is then shown even if the user has hidden it.
     *
     * @param int $userid
     * @return bool
     */
    public function urgent(int $userid): bool;

    /**
     * Template context.
     *
     * @param int $userid
     * @param array $layout The user's effective layout, for settings such as the course view.
     * @return array
     */
    public function export(int $userid, array $layout): array;
}
