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

namespace local_studenthub\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_studenthub\local\layout;
use local_studenthub\local\views;
use local_studenthub\widgets\registry;

/**
 * Returns the template context of a widget that loads after the first paint.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class load_widget extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'view' => new external_value(PARAM_ALPHA, 'student, teacher or admin'),
            'name' => new external_value(PARAM_ALPHANUMEXT, 'Widget name'),
        ]);
    }

    /**
     * Loads.
     *
     * @param string $view
     * @param string $name
     * @return array
     */
    public static function execute(string $view, string $name): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['view' => $view, 'name' => $name]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studenthub:view', $context);
        if (!\local_studenthub\local\config::enabled() || !in_array($params['view'], views::available(), true)) {
            throw new \moodle_exception('errorview', 'local_studenthub');
        }
        $widget = registry::get($params['name']);
        $current = layout::effective($params['view'], (int)$USER->id);
        if (!$widget || $widget->view() !== $params['view'] || !in_array($params['name'], $current['available'], true)) {
            throw new \moodle_exception('errorwidget', 'local_studenthub');
        }
        $data = $widget->export((int)$USER->id, $current);
        return ['template' => $widget->template(), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'template' => new external_value(PARAM_RAW, 'Template name'),
            'data' => new external_value(PARAM_RAW, 'Template context as JSON'),
        ]);
    }
}
