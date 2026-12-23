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
 * One-click shortcuts to common administration tasks.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_actions extends base {
    /**
     * View.
     *
     * @return string
     */
    public function view(): string {
        return 'admin';
    }

    /**
     * Column.
     *
     * @return string
     */
    public function column(): string {
        return 'side';
    }

    /**
     * Template context.
     *
     * @param int $userid
     * @param array $layout
     * @return array
     */
    public function export(int $userid, array $layout): array {
        $system = \context_system::instance();
        $actions = [];
        $add = static function (string $key, string $url, string $icon, bool $allowed) use (&$actions) {
            if ($allowed) {
                $actions[] = ['label' => get_string('adminaction_' . $key, 'local_studenthub'), 'url' => $url, 'icon' => $icon];
            }
        };
        $category = \core_course_category::get_default();
        $add(
            'createcourse',
            (new \moodle_url('/course/edit.php', ['category' => $category->id]))->out(false),
            'plus',
            has_capability('moodle/course:create', $category->get_context(), $userid)
        );
        $add(
            'cohorts',
            (new \moodle_url('/cohort/index.php'))->out(false),
            'users',
            has_capability('moodle/cohort:view', $system, $userid)
        );
        $add(
            'exportcsv',
            (new \moodle_url('/local/studenthub/export.php', ['format' => 'csv']))->out(false),
            'download',
            has_capability('local/studenthub:exportkpis', $system, $userid)
        );
        $add(
            'exportpdf',
            (new \moodle_url('/local/studenthub/export.php', ['format' => 'pdf']))->out(false),
            'file',
            has_capability('local/studenthub:exportkpis', $system, $userid)
        );
        $add(
            'settings',
            (new \moodle_url('/admin/category.php', ['category' => 'local_studenthub']))->out(false),
            'cog',
            has_capability('moodle/site:config', $system, $userid)
        );
        return ['actions' => $actions, 'hasactions' => !empty($actions)];
    }
}
