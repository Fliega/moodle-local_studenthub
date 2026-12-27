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

namespace local_studenthub\search;

use local_studenthub\local\config;

/**
 * Optional AI answer on top of the hub search, through Moodle's core AI subsystem.
 *
 * Offered only when an Admin switched it on in the hub settings and the site has an AI provider with the
 * text generation action enabled. The prompt contains the question and the titles of results the user may
 * see, nothing else, so the answer cannot point at content outside the user's permissions. Names of people and
 * cohorts are left out, and nothing is sent before the user has accepted the AI policy of the site.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_helper {
    /** @var string[] Kinds of results whose titles may be sent to the provider. */
    private const KINDS = ['course', 'activity', 'discussion', 'event', 'content', 'setting'];

    /** @var int Results looked at for the prompt. */
    private const MAX_RESULTS = 10;

    /**
     * Whether the AI toggle may be shown to the current user.
     *
     * @return bool
     */
    public static function available(): bool {
        if (!config::bool('aisearch') || !has_capability('local/studenthub:useai', \context_system::instance())) {
            return false;
        }
        try {
            $manager = \core\di::get(\core_ai\manager::class);
            return $manager->is_action_available(\core_ai\aiactions\generate_text::class);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The prompt sent to the provider.
     *
     * Items keep the number of their place in the result list.
     *
     * @param string $question
     * @param array[] $results Search results the user may see.
     * @return string
     */
    public static function prompt(string $question, array $results): string {
        $lines = [];
        foreach (array_slice($results, 0, self::MAX_RESULTS) as $i => $result) {
            if (in_array($result['kind'], self::KINDS, true)) {
                $lines[] = '[' . ($i + 1) . '] ' . $result['kindlabel'] . ': ' . $result['title'];
            }
        }
        return "You help a user find their way in a Moodle site. Answer in at most three sentences, in the language " .
            "of the question. Use only the numbered items below and refer to them as [1], [2]. If none of them fits, " .
            "say that nothing matching was found.\n\nItems:\n" . ($lines ? implode("\n", $lines) : '(none)') .
            "\n\nQuestion: " . $question;
    }

    /**
     * Asks the provider.
     *
     * @param string $question
     * @param array[] $results
     * @return array{success: bool, text: string}
     * @throws \moodle_exception When the user has not accepted the AI policy of the site.
     */
    public static function answer(string $question, array $results): array {
        global $USER;
        if (!\core_ai\manager::get_user_policy_status((int)$USER->id)) {
            throw new \moodle_exception('erroraipolicy', 'local_studenthub');
        }
        $action = new \core_ai\aiactions\generate_text(
            \context_system::instance()->id,
            (int)$USER->id,
            self::prompt($question, $results)
        );
        $response = \core\di::get(\core_ai\manager::class)->process_action($action);
        if (!$response->get_success()) {
            // The message of the provider can hold internal addresses, so only administrators see it.
            $reason = has_capability('moodle/site:config', \context_system::instance()) ? $response->get_errormessage() : '';
            return ['success' => false, 'text' => trim(get_string('erroraiunavailable', 'local_studenthub') . ' ' . $reason)];
        }
        return ['success' => true, 'text' => trim((string)($response->get_response_data()['generatedcontent'] ?? ''))];
    }
}
