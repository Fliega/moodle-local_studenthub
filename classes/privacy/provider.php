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

namespace local_studenthub\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider.
 *
 * The hub keeps no tables. It stores the user's layouts and last view in user preferences; everything else
 * is cached aggregates that expire within hours. The optional AI search sends the question and result titles
 * to the site's core AI provider, which core_ai declares and logs.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (\local_studenthub\local\views::ALL as $view) {
            $collection->add_user_preference('local_studenthub_layout_' . $view, 'privacy:metadata:preference:layout');
        }
        $collection->add_user_preference('local_studenthub_lastview', 'privacy:metadata:preference:lastview');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        return $collection;
    }

    /**
     * Exports the preferences of a user.
     *
     * @param int $userid
     * @return void
     */
    public static function export_user_preferences(int $userid) {
        foreach (\local_studenthub\local\views::ALL as $view) {
            $value = get_user_preferences('local_studenthub_layout_' . $view, null, $userid);
            if ($value === null) {
                continue;
            }
            $data = json_decode((string)$value, true) ?: [];
            $description = get_string('privacy:export:layout', 'local_studenthub', (object)[
                'view' => get_string('view_' . $view, 'local_studenthub'),
                'order' => implode(', ', array_merge((array)($data['main'] ?? []), (array)($data['side'] ?? []))),
                'hidden' => implode(', ', (array)($data['hidden'] ?? [])) ?: '-',
                'density' => (string)($data['density'] ?? ''),
                'shortcuts' => implode(', ', array_map(
                    static fn($s) => ($s['label'] ?? '') . ' (' . ($s['url'] ?? '') . ')',
                    (array)($data['shortcuts'] ?? [])
                )) ?: '-',
            ]);
            writer::export_user_preference('local_studenthub', 'local_studenthub_layout_' . $view, $value, $description);
        }
        $last = get_user_preferences('local_studenthub_lastview', null, $userid);
        if ($last !== null) {
            writer::export_user_preference(
                'local_studenthub',
                'local_studenthub_lastview',
                $last,
                get_string('privacy:metadata:preference:lastview', 'local_studenthub')
            );
        }
    }
}
