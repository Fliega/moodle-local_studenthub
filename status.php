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
 * Setup status of the hub and rollout of blueprints to everyone.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_studenthub\local\config;
use local_studenthub\local\layout;
use local_studenthub\local\views;

admin_externalpage_setup('local_studenthub_status');
$context = context_system::instance();

$force = optional_param('force', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
if ($force !== '' && in_array($force, views::ALL, true)) {
    if ($confirm && confirm_sesskey()) {
        layout::force($force);
        redirect(
            $PAGE->url,
            get_string('rolledout', 'local_studenthub', get_string('view_' . $force, 'local_studenthub')),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('rolloutconfirm', 'local_studenthub', get_string('view_' . $force, 'local_studenthub')),
        new moodle_url($PAGE->url, ['force' => $force, 'confirm' => 1, 'sesskey' => sesskey()]),
        $PAGE->url
    );
    echo $OUTPUT->footer();
    exit;
}

$checks = [];
$add = static function (string $key, bool $ok, string $detail, ?moodle_url $fix = null, bool $warn = false) use (&$checks) {
    $checks[] = ['label' => get_string('check_' . $key, 'local_studenthub'), 'detail' => $detail, 'ok' => $ok,
        'warn' => !$ok && $warn, 'bad' => !$ok && !$warn,
        'state' => get_string($ok ? 'state_ok' : ($warn ? 'state_check' : 'state_off'), 'local_studenthub'),
        'fixurl' => $fix ? $fix->out(false) : ''];
};
$add(
    'enabled',
    config::enabled(),
    get_string(config::enabled() ? 'check_enabled_yes' : 'check_enabled_no', 'local_studenthub'),
    new moodle_url('/admin/settings.php', ['section' => 'local_studenthub_general'])
);
$home = (string)($CFG->defaulthomepage ?? '');
$replace = config::replaces_dashboard();
$add(
    'homepage',
    $home === '/local/studenthub/index.php' || ($replace && (int)$home === HOMEPAGE_MY),
    get_string($replace ? 'check_homepage_replace' : 'check_homepage_detail', 'local_studenthub'),
    new moodle_url('/admin/search.php', ['query' => 'defaulthomepage']),
    true
);
if ($replace) {
    $add('dashboard', !empty($CFG->enabledashboard), get_string(!empty($CFG->enabledashboard) ? 'check_dashboard_yes'
        : 'check_dashboard_no', 'local_studenthub'), new moodle_url('/admin/search.php', ['query' => 'enabledashboard']));
}
$lastcron = (int)get_config('tool_task', 'lastcronstart');
$add(
    'cron',
    $lastcron > time() - HOURSECS,
    $lastcron ? get_string(
        'check_cron_detail',
        'local_studenthub',
        format_time(time() - $lastcron)
    ) : get_string('alertcronnever', 'local_studenthub'),
    new moodle_url('/admin/tool/task/scheduledtasks.php')
);
$kpis = \cache::make('local_studenthub', 'admin_kpis')->get(\local_studenthub\local\admin_data::KEY);
$add(
    'kpis',
    is_array($kpis),
    is_array($kpis) ? get_string(
        'check_kpis_detail',
        'local_studenthub',
        userdate($kpis['time'], get_string('strftimedatetimeshort', 'langconfig'))
    ) : get_string('kpispending', 'local_studenthub'),
    null,
    true
);
$logstore = in_array('logstore_standard', explode(',', (string)get_config('tool_log', 'enabled_stores')), true);
$add(
    'logstore',
    $logstore,
    get_string($logstore ? 'check_logstore_yes' : 'check_logstore_no', 'local_studenthub'),
    new moodle_url('/admin/settings.php', ['section' => 'managelogging']),
    true
);
$global = \local_studenthub\search\quick_finder::global_search_ready();
$add('search', true, get_string(
    $global && config::bool('globalsearch') ? 'check_search_global' : 'check_search_native',
    'local_studenthub'
), new moodle_url('/admin/settings.php', ['section' => 'local_studenthub_search']));
$ai = \local_studenthub\search\ai_helper::available();
$add('ai', $ai || !config::bool('aisearch'), get_string($ai ? 'check_ai_yes' : (config::bool('aisearch') ? 'check_ai_noprovider'
    : 'check_ai_off'), 'local_studenthub'), new moodle_url('/admin/search.php', ['query' => 'AI providers']), true);
$add('completion', !empty($CFG->enablecompletion), get_string(!empty($CFG->enablecompletion) ? 'check_completion_yes'
    : 'check_completion_no', 'local_studenthub'), new moodle_url('/admin/search.php', ['query' => 'enablecompletion']));

$rollout = [];
foreach (views::ALL as $view) {
    $bp = layout::blueprint($view);
    $rollout[] = ['view' => $view, 'label' => get_string('view_' . $view, 'local_studenthub'),
        'widgets' => count($bp['main']) + count($bp['side']) - count($bp['disabled']),
        'locked' => count($bp['locked']), 'counter' => layout::force_counter($view),
        'url' => (new moodle_url($PAGE->url, ['force' => $view]))->out(false)];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_studenthub/status', ['checks' => $checks, 'rollout' => $rollout,
    'blueprintsurl' => (new moodle_url('/admin/settings.php', ['section' => 'local_studenthub_blueprints']))->out(false)]);
echo $OUTPUT->footer();
