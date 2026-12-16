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
 * The hub.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_studenthub\local\config;
use local_studenthub\local\views;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('Guests are not allowed here.');
}
$context = context_system::instance();
require_capability('local/studenthub:view', $context);

$requested = optional_param('view', '', PARAM_ALPHA);
$url = new moodle_url('/local/studenthub/index.php', $requested !== '' ? ['view' => $requested] : []);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('mydashboard');
$PAGE->set_pagetype('local-studenthub-index');
$PAGE->set_title(config::hub_label());
$PAGE->set_heading('');
$PAGE->set_primary_active_tab('local_studenthub');
$PAGE->navbar->add(config::hub_label(), new moodle_url('/local/studenthub/index.php'));
$PAGE->blocks->show_only_fake_blocks();

if (!config::enabled()) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('hubdisabled', 'local_studenthub'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$view = views::resolve($requested);
$hub = new \local_studenthub\output\hub($view, (int)$USER->id);
\local_studenthub\event\hub_viewed::fire($context->id, ['view' => $view]);

$PAGE->requires->js_call_amd('local_studenthub/hub', 'init', [$hub->js_options()]);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_studenthub/hub', $hub->export_for_template($OUTPUT));
echo $OUTPUT->footer();
