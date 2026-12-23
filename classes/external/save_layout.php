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
use local_studenthub\local\layout;
use local_studenthub\local\views;

/**
 * Saves the personal layout of one view. Parameters left out keep their current value.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_layout extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $names = fn(string $desc) => new external_multiple_structure(
            new external_value(PARAM_ALPHANUMEXT, 'Widget name'),
            $desc,
            VALUE_DEFAULT,
            null,
            NULL_ALLOWED
        );
        return new external_function_parameters([
            'view' => new external_value(PARAM_ALPHA, 'student, teacher or admin'),
            'main' => $names('Widgets of the main column in order, null to keep'),
            'side' => $names('Widgets of the side column in order, null to keep'),
            'hidden' => $names('Hidden widgets, null to keep'),
            'density' => new external_value(PARAM_ALPHA, 'airy or compact, null to keep', VALUE_DEFAULT, null, NULL_ALLOWED),
            'courseview' => new external_value(
                PARAM_ALPHA,
                'cards, list or pathway, null to keep',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
            'shortcuts' => new external_multiple_structure(new external_single_structure([
                'label' => new external_value(PARAM_TEXT, 'Label'),
                'url' => new external_value(PARAM_RAW, 'Path on this site, starting with /'),
            ]), 'Pinned shortcuts, null to keep', VALUE_DEFAULT, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Saves.
     *
     * @param string $view
     * @param array|null $main
     * @param array|null $side
     * @param array|null $hidden
     * @param string|null $density
     * @param string|null $courseview
     * @param array|null $shortcuts
     * @return array
     */
    public static function execute(
        string $view,
        ?array $main = null,
        ?array $side = null,
        ?array $hidden = null,
        ?string $density = null,
        ?string $courseview = null,
        ?array $shortcuts = null
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'view',
            'main',
            'side',
            'hidden',
            'density',
            'courseview',
            'shortcuts'
        ));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studenthub:view', $context);
        if (!in_array($params['view'], views::available(), true)) {
            throw new \moodle_exception('errorview', 'local_studenthub');
        }
        $input = array_filter($params, static fn($v) => $v !== null);
        unset($input['view']);
        $result = layout::save($params['view'], (int)$USER->id, $input);
        return self::summary($result);
    }

    /**
     * The layout as returned to the browser.
     *
     * @param array $layout
     * @return array
     */
    public static function summary(array $layout): array {
        return ['main' => $layout['main'], 'side' => $layout['side'], 'hidden' => $layout['hidden'],
            'density' => $layout['density'], 'courseview' => $layout['courseview'], 'shortcuts' => $layout['shortcuts'],
            'personal' => $layout['personal']];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $list = new external_multiple_structure(new external_value(PARAM_ALPHANUMEXT, 'Widget name'));
        return new external_single_structure([
            'main' => $list,
            'side' => clone $list,
            'hidden' => clone $list,
            'density' => new external_value(PARAM_ALPHA, 'Density'),
            'courseview' => new external_value(PARAM_ALPHA, 'Course view'),
            'shortcuts' => new external_multiple_structure(new external_single_structure([
                'label' => new external_value(PARAM_TEXT, 'Label'),
                'url' => new external_value(PARAM_RAW, 'Path'),
            ])),
            'personal' => new external_value(PARAM_BOOL, 'Whether a personal layout is stored'),
        ]);
    }
}
