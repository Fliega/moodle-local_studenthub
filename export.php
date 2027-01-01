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

/**
 * Downloads the Admin KPIs in a core data format (CSV, Excel, PDF, ...).
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_studenthub\local\admin_data;

require_login(null, false);
$context = context_system::instance();
require_capability('local/studenthub:exportkpis', $context);
$format = optional_param('format', 'csv', PARAM_ALPHA);
$plugins = core_plugin_manager::instance()->get_enabled_plugins('dataformat');
if (!isset($plugins[$format])) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$PAGE->set_url(new moodle_url('/local/studenthub/export.php', ['format' => $format]));
$PAGE->set_context($context);

$data = admin_data::get();
if (!$data) {
    redirect(
        new moodle_url('/local/studenthub/index.php', ['view' => 'admin']),
        get_string('kpispending', 'local_studenthub'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

// Spreadsheet programs run cells that start with these characters as formulas.
$safe = static fn($value) => is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
$rows = [
    [get_string('kpi_active', 'local_studenthub'), $data['active']],
    [get_string('kpi_activechange', 'local_studenthub'), $data['activechange'] === null ? '' : $data['activechange'] . ' %'],
    [get_string('kpi_completion', 'local_studenthub'), $data['completion'] === null ? '' : $data['completion'] . ' %'],
    [get_string('kpi_compliance', 'local_studenthub'), $data['compliance'] === null ? '' : $data['compliance'] . ' %'],
    [get_string('kpi_seats', 'local_studenthub'), $data['seats'] ?: ''],
    [get_string('kpi_seatsused', 'local_studenthub'), $data['seatsused']],
    [get_string('kpi_users', 'local_studenthub'), $data['users']],
];
foreach ($data['days'] as $day) {
    $rows[] = [get_string('kpi_dailylogins', 'local_studenthub', userdate(
        $day['day'] * DAYSECS + 12 * HOURSECS,
        get_string('strftimedate', 'langconfig'),
        'UTC'
    )), $day['value']];
}
foreach ($data['cohorts'] as $cohort) {
    $rows[] = [get_string('kpi_cohort', 'local_studenthub', $cohort['name']),
        $cohort['percent'] === null ? '' : $cohort['percent'] . ' %'];
}
$rows = array_map(static fn($row) => array_map($safe, $row), $rows);
\local_studenthub\event\kpis_exported::fire($context->id, ['format' => $format]);
\core\dataformat::download_data(
    'studenthub_kpis_' . userdate($data['time'], '%Y%m%d'),
    $format,
    [get_string('kpi_name', 'local_studenthub'), get_string('kpi_value', 'local_studenthub')],
    new ArrayIterator($rows),
    // Names of cohorts are plain text, but some formats write the cells as HTML.
    static fn($row, bool $html = false) => $html ? array_map(static fn($value) => s($value), (array)$row) : $row
);
