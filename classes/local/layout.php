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

use local_studenthub\widgets\registry;

/**
 * Layouts: Admin blueprints per view, personal layouts per user, and how the two combine.
 *
 * Blueprints live in the plugin settings. Personal layouts are one JSON value per view in user preferences,
 * which Moodle loads into the session at login, so reading them costs no query. A personal layout is kept
 * when the Admin changes a blueprint; only a forced rollout (a higher force counter) replaces it.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class layout {
    /** @var string[] Grid columns: main spans 8 of 12 columns, side 4. */
    public const COLUMNS = ['main', 'side'];

    /** @var string[] Densities. */
    public const DENSITIES = ['airy', 'compact'];

    /** @var string[] Course views of the course grid. */
    public const COURSEVIEWS = ['cards', 'list', 'pathway'];

    /** @var int Longest shortcut label. */
    public const LABEL_MAX = 40;

    /** @var int Longest shortcut path. */
    public const URL_MAX = 200;

    /** @var int Size of a user preference value in the database. */
    public const PREF_MAX = 1333;

    /** @var string[] Widgets locked by default: the mockups show these as mandatory. */
    public const DEFAULT_LOCKED = ['student_hero', 'grading_queue', 'admin_kpis'];

    /**
     * Preference name of a view.
     *
     * @param string $view
     * @return string
     */
    public static function prefname(string $view): string {
        return 'local_studenthub_layout_' . $view;
    }

    /**
     * Default blueprint of a view, from the widget catalogue.
     *
     * @param string $view
     * @return array
     */
    public static function default_blueprint(string $view): array {
        $bp = ['main' => [], 'side' => [], 'hidden' => [], 'locked' => [], 'disabled' => []];
        foreach (registry::for_view($view) as $name => $widget) {
            $bp[$widget->column()][] = $name;
            if (in_array($name, self::DEFAULT_LOCKED, true)) {
                $bp['locked'][] = $name;
            }
        }
        return $bp;
    }

    /**
     * The Admin blueprint of a view, cleaned against the catalogue.
     *
     * @param string $view
     * @return array{main: string[], side: string[], hidden: string[], locked: string[], disabled: string[]}
     */
    public static function blueprint(string $view): array {
        $default = self::default_blueprint($view);
        $stored = json_decode((string)get_config('local_studenthub', 'blueprint_' . $view), true);
        if (!is_array($stored)) {
            return $default;
        }
        $known = array_keys(registry::for_view($view));
        $bp = ['main' => [], 'side' => []];
        $placed = [];
        foreach (self::COLUMNS as $column) {
            foreach ((array)($stored[$column] ?? []) as $name) {
                if (in_array($name, $known, true) && !isset($placed[$name])) {
                    $bp[$column][] = $name;
                    $placed[$name] = true;
                }
            }
        }
        // Widgets added in a later plugin version join in their default column.
        foreach (self::COLUMNS as $column) {
            foreach ($default[$column] as $name) {
                if (!isset($placed[$name])) {
                    $bp[$column][] = $name;
                }
            }
        }
        foreach (['hidden', 'locked', 'disabled'] as $key) {
            $bp[$key] = array_values(array_intersect((array)($stored[$key] ?? $default[$key]), $known));
        }
        // A locked widget is mandatory, so it can be neither hidden nor switched off.
        $bp['hidden'] = array_values(array_diff($bp['hidden'], $bp['locked']));
        $bp['disabled'] = array_values(array_diff($bp['disabled'], $bp['locked']));
        return $bp;
    }

    /**
     * Force counter of a view: raised when an Admin rolls a blueprint out to everyone.
     *
     * @param string $view
     * @return int
     */
    public static function force_counter(string $view): int {
        return (int)get_config('local_studenthub', 'blueprintforce_' . $view);
    }

    /**
     * Default shortcuts of a view from the settings ("Label|/path" per line).
     *
     * @param string $view
     * @return array[]
     */
    public static function default_shortcuts(string $view): array {
        $out = [];
        foreach (preg_split('/\R/', config::str('shortcuts_' . $view)) as $line) {
            [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $clean = self::clean_shortcut(['label' => $label, 'url' => $url]);
            if ($clean) {
                $out[] = $clean;
            }
        }
        return array_slice($out, 0, max(0, config::int('maxshortcuts')));
    }

    /**
     * Validates one shortcut: a short label and a path inside this site.
     *
     * @param array $shortcut
     * @return array|null
     */
    public static function clean_shortcut(array $shortcut): ?array {
        global $CFG;
        // A lone "<" would make strip_tags() drop the rest of a label such as "p<0.05".
        $label = preg_replace('/<(?=[^a-z\/!?\s])/i', '< ', fix_utf8((string)($shortcut['label'] ?? '')));
        $label = trim(clean_param($label, PARAM_TEXT));
        $url = trim((string)($shortcut['url'] ?? ''));
        if (str_starts_with($url, $CFG->wwwroot)) {
            $url = substr($url, strlen($CFG->wwwroot));
        }
        // Only paths on this site: no other hosts, no javascript: and no protocol-relative links.
        if (
            $label === '' || !str_starts_with($url, '/') || str_starts_with($url, '//') ||
                clean_param($CFG->wwwroot . $url, PARAM_LOCALURL) === '' || \core_text::strlen($url) > self::URL_MAX
        ) {
            return null;
        }
        return ['label' => \core_text::substr($label, 0, self::LABEL_MAX), 'url' => $url];
    }

    /**
     * The stored personal layout of a view, or null when the user has none or it was overruled.
     *
     * @param string $view
     * @param int $userid
     * @return array|null
     */
    public static function personal(string $view, int $userid): ?array {
        $raw = get_user_preferences(self::prefname($view), null, $userid);
        $data = $raw === null ? null : json_decode((string)$raw, true);
        if (!is_array($data) || (int)($data['force'] ?? 0) < self::force_counter($view)) {
            return null;
        }
        return $data;
    }

    /**
     * The layout to show: blueprint and personal layout combined.
     *
     * @param string $view
     * @param int $userid
     * @return array{main: string[], side: string[], hidden: string[], locked: string[], available: string[],
     *     density: string, courseview: string, shortcuts: array, personal: bool}
     */
    public static function effective(string $view, int $userid): array {
        $bp = self::blueprint($view);
        $widgets = registry::for_view($view);
        $available = [];
        foreach ($widgets as $name => $widget) {
            if (!in_array($name, $bp['disabled'], true) && $widget->available($userid)) {
                $available[] = $name;
            }
        }
        $personal = self::personal($view, $userid);
        $columns = ['main' => [], 'side' => []];
        $placed = [];
        if ($personal) {
            foreach (self::COLUMNS as $column) {
                foreach ((array)($personal[$column] ?? []) as $name) {
                    if (in_array($name, $available, true) && !isset($placed[$name])) {
                        $columns[$column][] = $name;
                        $placed[$name] = true;
                    }
                }
            }
        }
        foreach (self::COLUMNS as $column) {
            foreach ($bp[$column] as $name) {
                if (in_array($name, $available, true) && !isset($placed[$name])) {
                    $columns[$column][] = $name;
                    $placed[$name] = true;
                }
            }
        }
        $hidden = $personal ? (array)($personal['hidden'] ?? []) : $bp['hidden'];
        $hidden = array_values(array_diff(array_intersect($hidden, $available), $bp['locked']));
        $density = (string)($personal['density'] ?? config::str('defaultdensity'));
        $courseview = (string)($personal['courseview'] ?? 'cards');
        $shortcuts = $personal !== null && isset($personal['shortcuts'])
            ? array_values(array_filter(array_map([self::class, 'clean_shortcut'], (array)$personal['shortcuts'])))
            : self::default_shortcuts($view);
        return [
            'main' => $columns['main'],
            'side' => $columns['side'],
            'hidden' => $hidden,
            'locked' => array_values(array_intersect($bp['locked'], $available)),
            'available' => $available,
            'density' => in_array($density, self::DENSITIES, true) ? $density : 'airy',
            'courseview' => in_array($courseview, self::COURSEVIEWS, true) ? $courseview : 'cards',
            'shortcuts' => array_slice($shortcuts, 0, max(0, config::int('maxshortcuts'))),
            'personal' => $personal !== null,
        ];
    }

    /**
     * Validates and stores a personal layout.
     *
     * @param string $view
     * @param int $userid
     * @param array $input main, side, hidden, density, courseview, shortcuts; missing keys keep their value.
     * @return array The new effective layout.
     * @throws \invalid_parameter_exception
     */
    public static function save(string $view, int $userid, array $input): array {
        $current = self::effective($view, $userid);
        $bp = self::blueprint($view);
        $data = ['force' => self::force_counter($view)];
        $seen = [];
        foreach (self::COLUMNS as $column) {
            $list = array_key_exists($column, $input) && $input[$column] !== null ? (array)$input[$column] : $current[$column];
            $data[$column] = [];
            foreach ($list as $name) {
                if (!in_array($name, $current['available'], true) || isset($seen[$name])) {
                    throw new \invalid_parameter_exception('Unknown or repeated widget ' . clean_param(
                        (string)$name,
                        PARAM_ALPHANUMEXT
                    ));
                }
                $data[$column][] = $name;
                $seen[$name] = true;
            }
        }
        $hidden = array_key_exists('hidden', $input) && $input['hidden'] !== null ? (array)$input['hidden'] : $current['hidden'];
        foreach ($hidden as $name) {
            if (in_array($name, $bp['locked'], true)) {
                throw new \invalid_parameter_exception('Locked widgets cannot be hidden');
            }
        }
        $data['hidden'] = array_values(array_intersect($hidden, $current['available']));
        $data['density'] = (string)($input['density'] ?? $current['density']);
        $data['courseview'] = (string)($input['courseview'] ?? $current['courseview']);
        if (!in_array($data['density'], self::DENSITIES, true) || !in_array($data['courseview'], self::COURSEVIEWS, true)) {
            throw new \invalid_parameter_exception('Unknown density or course view');
        }
        $shortcuts = array_key_exists('shortcuts', $input) && $input['shortcuts'] !== null ? (array)$input['shortcuts']
            : $current['shortcuts'];
        $data['shortcuts'] = [];
        foreach ($shortcuts as $shortcut) {
            $clean = self::clean_shortcut((array)$shortcut);
            if (!$clean) {
                throw new \invalid_parameter_exception('Shortcuts must link to a page of this site');
            }
            $data['shortcuts'][] = $clean;
        }
        if (count($data['shortcuts']) > config::int('maxshortcuts')) {
            throw new \invalid_parameter_exception('Too many shortcuts');
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::PREF_MAX) {
            throw new \invalid_parameter_exception('The layout is too large to store');
        }
        set_user_preference(self::prefname($view), $json, $userid);
        \local_studenthub\event\layout_saved::fire(\context_user::instance($userid)->id, ['view' => $view], $userid);
        return self::effective($view, $userid);
    }

    /**
     * Removes the personal layout of a view.
     *
     * @param string $view
     * @param int $userid
     * @return array The blueprint layout.
     */
    public static function reset(string $view, int $userid): array {
        unset_user_preference(self::prefname($view), $userid);
        \local_studenthub\event\layout_reset::fire(\context_user::instance($userid)->id, ['view' => $view], $userid);
        return self::effective($view, $userid);
    }

    /**
     * Rolls the blueprint of a view out to everyone, replacing personal layouts on their next visit.
     *
     * @param string $view
     * @return int The new force counter.
     */
    public static function force(string $view): int {
        $counter = self::force_counter($view) + 1;
        set_config('blueprintforce_' . $view, $counter, 'local_studenthub');
        \local_studenthub\event\blueprint_forced::fire(\context_system::instance()->id, ['view' => $view, 'counter' => $counter]);
        return $counter;
    }
}
