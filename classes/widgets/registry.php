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

use local_studenthub\local\views;

/**
 * The widget catalogue.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {

    /** @var string[] Widget classes, grouped by view in default order. */
    public const CLASSES = [
        student_hero::class, course_grid::class, momentum::class, student_tabs::class,
        grading_queue::class, course_insights::class, engagement::class, live_sessions::class,
        admin_kpis::class, cohort_analytics::class, admin_actions::class, system_alerts::class,
    ];

    /** @var widget_interface[]|null Instances by name. */
    private static ?array $instances = null;

    /**
     * Every widget, by name.
     *
     * @return widget_interface[]
     */
    public static function all(): array {
        if (self::$instances === null) {
            self::$instances = [];
            foreach (self::CLASSES as $class) {
                $widget = new $class();
                self::$instances[$widget->name()] = $widget;
            }
        }
        return self::$instances;
    }

    /**
     * Widgets of a view, in catalogue order.
     *
     * @param string $view
     * @return widget_interface[]
     */
    public static function for_view(string $view): array {
        if (!in_array($view, views::ALL, true)) {
            throw new \coding_exception('Unknown view ' . $view);
        }
        return array_filter(self::all(), static fn(widget_interface $w) => $w->view() === $view);
    }

    /**
     * One widget.
     *
     * @param string $name
     * @return widget_interface|null
     */
    public static function get(string $name): ?widget_interface {
        return self::all()[$name] ?? null;
    }
}
