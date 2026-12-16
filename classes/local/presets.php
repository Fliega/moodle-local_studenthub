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
 * Sector presets: starting blueprints for universities, schools, corporate training and academies.
 *
 * Choosing a preset writes the three blueprints and the wording of completed courses. Admins can fine-tune
 * every blueprint afterwards; personal layouts of users are not touched.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presets {

    /** @var string[] Preset names. */
    public const NAMES = ['university', 'school', 'corporate', 'academy'];

    /**
     * Blueprints and settings of a preset.
     *
     * @param string $preset
     * @return array{blueprints: array, creditlabel: string, density: string}
     */
    public static function definition(string $preset): array {
        $student = layout::default_blueprint(views::STUDENT);
        $teacher = layout::default_blueprint(views::TEACHER);
        $admin = layout::default_blueprint(views::ADMIN);
        $creditlabel = 'courses';
        $density = 'airy';
        switch ($preset) {
            case 'school':
                // Younger learners: fewer numbers, no streak pressure on the side.
                $student['hidden'] = ['momentum'];
                $creditlabel = 'courses';
                break;
            case 'corporate':
                // Mandatory training first: compliance figures and alerts cannot be hidden.
                $admin['locked'] = ['admin_kpis', 'system_alerts'];
                $student['locked'] = ['student_hero', 'course_grid'];
                $creditlabel = 'trainings';
                $density = 'compact';
                break;
            case 'academy':
                $creditlabel = 'certificates';
                break;
        }
        return ['blueprints' => ['student' => $student, 'teacher' => $teacher, 'admin' => $admin],
            'creditlabel' => $creditlabel, 'density' => $density];
    }

    /**
     * Applies the selected preset. Called when the preset setting changes.
     *
     * @param string $fullname Setting name, unused.
     * @return void
     */
    public static function apply(string $fullname = ''): void {
        $preset = config::str('preset');
        if (!in_array($preset, self::NAMES, true)) {
            return;
        }
        $definition = self::definition($preset);
        foreach ($definition['blueprints'] as $view => $blueprint) {
            set_config('blueprint_' . $view, json_encode($blueprint), 'local_studenthub');
        }
        set_config('creditlabel', $definition['creditlabel'], 'local_studenthub');
        set_config('defaultdensity', $definition['density'], 'local_studenthub');
    }
}
