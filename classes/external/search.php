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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_studenthub\local\views;
use local_studenthub\search\quick_finder;

/**
 * Hub search.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'view' => new external_value(PARAM_ALPHA, 'student, teacher or admin'),
            'query' => new external_value(PARAM_RAW, 'Search text, at least two characters'),
        ]);
    }

    /**
     * Searches.
     *
     * @param string $view
     * @param string $query
     * @return array
     */
    public static function execute(string $view, string $query): array {
        $params = self::validate_parameters(self::execute_parameters(), ['view' => $view, 'query' => $query]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studenthub:view', $context);
        if (!in_array($params['view'], views::available(), true)) {
            throw new \moodle_exception('errorview', 'local_studenthub');
        }
        $found = quick_finder::search(\core_text::substr(fix_utf8($params['query']), 0, 200), $params['view']);
        $results = array_map(static fn($r) => $r + ['icon' => $r['icon'] ?? ''], $found['results']);
        if ($found['engine'] !== 'none') {
            \local_studenthub\event\search_performed::fire($context->id, ['view' => $params['view'],
                'results' => count($results)]);
        }
        return ['results' => $results, 'engine' => $found['engine']];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'results' => new external_multiple_structure(new external_single_structure([
                'kind' => new external_value(PARAM_ALPHA, 'course, activity, discussion, event, content, user, cohort, setting'),
                'kindlabel' => new external_value(PARAM_TEXT, 'Kind as shown'),
                'title' => new external_value(PARAM_RAW, 'Title'),
                'detail' => new external_value(PARAM_RAW, 'Detail line'),
                'url' => new external_value(PARAM_URL, 'Link'),
                'icon' => new external_value(PARAM_URL, 'Icon URL or empty'),
            ])),
            'engine' => new external_value(PARAM_ALPHA, 'global, native or none'),
        ]);
    }
}
