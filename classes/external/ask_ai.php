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
use local_studenthub\local\views;
use local_studenthub\search\ai_helper;
use local_studenthub\search\quick_finder;

/**
 * AI answer grounded in the user's own search results.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask_ai extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'view' => new external_value(PARAM_ALPHA, 'student, teacher or admin'),
            'query' => new external_value(PARAM_RAW, 'Question'),
        ]);
    }

    /**
     * Answers.
     *
     * @param string $view
     * @param string $query
     * @return array
     */
    public static function execute(string $view, string $query): array {
        $params = self::validate_parameters(self::execute_parameters(), ['view' => $view, 'query' => $query]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studenthub:useai', $context);
        if (!ai_helper::available() || !in_array($params['view'], views::available(), true)) {
            throw new \moodle_exception('erroraiunavailable', 'local_studenthub');
        }
        $question = \core_text::substr(trim(fix_utf8($params['query'])), 0, 300);
        $results = quick_finder::search($question, $params['view'])['results'];
        $answer = ai_helper::answer($question, $results);
        \local_studenthub\event\ai_answer_requested::fire($context->id, ['view' => $params['view'],
            'sources' => count($results), 'success' => $answer['success'] ? 1 : 0]);
        return ['success' => $answer['success'], 'text' => $answer['text']];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the provider answered'),
            'text' => new external_value(PARAM_RAW, 'Answer, or the error message'),
        ]);
    }
}
