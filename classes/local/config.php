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

namespace local_studenthub\local;

/**
 * Plugin settings with their defaults.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class config {
    /** @var array Defaults of every setting. */
    public const DEFAULTS = [
        'enabled' => 1,
        'primarynav' => 1,
        'replacedashboard' => 1,
        'maxcourses' => 10,
        'preset' => 'university',
        'defaultdensity' => 'airy',
        'minutesperactivity' => 12,
        'livemodules' => 'bigbluebuttonbn,zoom,msteams,googlemeet,jitsi',
        'livewindowhours' => 24,
        'inactivedays' => 7,
        'compliancetag' => 'compliance',
        'compliancetarget' => 90,
        'completiontarget' => 75,
        'seats' => 0,
        'creditlabel' => 'courses',
        'broadcast' => '',
        'broadcastlevel' => 'info',
        'aisearch' => 0,
        'globalsearch' => 1,
        'shortcuts_student' => '',
        'shortcuts_teacher' => '',
        'shortcuts_admin' => '',
        'maxshortcuts' => 4,
        'extensionrequests' => 1,
        'requestdays' => 90,
    ];

    /**
     * A setting or its default.
     *
     * @param string $name
     * @return mixed
     */
    public static function get(string $name) {
        $value = get_config('local_studenthub', $name);
        return $value === false || $value === null ? (self::DEFAULTS[$name] ?? null) : $value;
    }

    /**
     * Integer setting.
     *
     * @param string $name
     * @return int
     */
    public static function int(string $name): int {
        return (int)self::get($name);
    }

    /**
     * Boolean setting.
     *
     * @param string $name
     * @return bool
     */
    public static function bool(string $name): bool {
        return !empty(self::get($name));
    }

    /**
     * String setting.
     *
     * @param string $name
     * @return string
     */
    public static function str(string $name): string {
        return trim((string)self::get($name));
    }

    /**
     * Comma or newline separated list.
     *
     * @param string $name
     * @return string[]
     */
    public static function list(string $name): array {
        return array_values(array_filter(array_map('trim', preg_split('/[,\n]/', self::str($name)))));
    }

    /**
     * Whether the hub replaces the Dashboard: /my/ leads to the hub and the navigation shows one Dashboard.
     *
     * @return bool
     */
    public static function replaces_dashboard(): bool {
        return self::enabled() && self::bool('replacedashboard');
    }

    /**
     * Name of the hub in navigation, title and breadcrumb: "Dashboard" when it replaces the core Dashboard.
     *
     * @return string
     */
    public static function hub_label(): string {
        return self::replaces_dashboard() ? get_string('myhome') : get_string('hub', 'local_studenthub');
    }

    /**
     * Whether the hub is switched on.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return self::bool('enabled');
    }
}
