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

use local_studenthub\local\admin_data;

/**
 * Site notices: updates, cron, backups, maintenance mode and the hub broadcast.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_alerts extends base {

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
        $alerts = [];
        foreach (admin_data::alerts() as $alert) {
            $alerts[] = $alert + ['iswarning' => $alert['level'] === 'warning', 'isdanger' => $alert['level'] === 'danger',
                'isinfo' => $alert['level'] === 'info'];
        }
        return ['alerts' => $alerts, 'hasalerts' => !empty($alerts)];
    }
}
