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
 * Settings of local_studenthub, grouped in the order an Admin sets the hub up.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_studenthub\local\config;

if ($hassiteconfig) {
    $c = 'local_studenthub';
    $d = config::DEFAULTS;
    $str = static fn(string $id, $a = null) => new lang_string($id, $c, $a);
    $ADMIN->add('localplugins', new admin_category('local_studenthub', $str('pluginname')));

    // 1. General.
    $page = new admin_settingpage('local_studenthub_general', $str('settings_general'));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_heading("$c/generalintro", '', $str('settings_general_intro')));
        $page->add(new admin_setting_configcheckbox("$c/enabled", $str('enabled'), $str('enabled_help'), $d['enabled']));
        $page->add(new admin_setting_configcheckbox(
            "$c/replacedashboard",
            $str('replacedashboard'),
            $str('replacedashboard_help'),
            $d['replacedashboard']
        ));
        $page->add(new admin_setting_configcheckbox(
            "$c/primarynav",
            $str('primarynav'),
            $str('primarynav_help'),
            $d['primarynav']
        ));
        $page->hide_if("$c/primarynav", "$c/replacedashboard", 'checked');
        $preset = new admin_setting_configselect(
            "$c/preset",
            $str('preset'),
            $str('preset_help'),
            $d['preset'],
            array_combine(\local_studenthub\local\presets::NAMES, array_map(
                static fn($p) => $str('preset_' . $p),
                \local_studenthub\local\presets::NAMES
            ))
        );
        $preset->set_updatedcallback('\local_studenthub\local\presets::apply');
        $page->add($preset);
        $page->add(new admin_setting_configselect(
            "$c/defaultdensity",
            $str('defaultdensity'),
            $str('defaultdensity_help'),
            $d['defaultdensity'],
            ['airy' => $str('density_airy'), 'compact' => $str('density_compact')]
        ));
        $page->add(new admin_setting_configtextarea(
            "$c/broadcast",
            $str('broadcast'),
            $str('broadcast_help'),
            $d['broadcast'],
            PARAM_RAW_TRIMMED,
            60,
            3
        ));
        $page->add(new admin_setting_configselect(
            "$c/broadcastlevel",
            $str('broadcastlevel'),
            $str('broadcastlevel_help'),
            $d['broadcastlevel'],
            ['info' => $str('level_info'), 'success' => $str('level_success'),
            'warning' => $str('level_warning'),
            'danger' => $str('level_danger')]
        ));
    }
    $ADMIN->add('local_studenthub', $page);

    // 2. Blueprints and shortcuts.
    $page = new admin_settingpage('local_studenthub_blueprints', $str('settings_blueprints'));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_heading("$c/blueprintsintro", '', $str(
            'settings_blueprints_intro',
            (new moodle_url('/local/studenthub/status.php'))->out(false)
        )));
        foreach (\local_studenthub\local\views::ALL as $view) {
            $page->add(new \local_studenthub\admin\setting_blueprint($view, $str('blueprint_' . $view), $str('blueprint_help')));
            $page->add(new admin_setting_configtextarea(
                "$c/shortcuts_$view",
                $str('shortcuts_' . $view),
                $str('shortcuts_help'),
                $d['shortcuts_' . $view],
                PARAM_RAW_TRIMMED,
                60,
                4
            ));
        }
        $page->add(new admin_setting_configtext(
            "$c/maxshortcuts",
            $str('maxshortcuts'),
            $str('maxshortcuts_help'),
            $d['maxshortcuts'],
            PARAM_INT,
            4
        ));
    }
    $ADMIN->add('local_studenthub', $page);

    // 3. Data of the widgets.
    $page = new admin_settingpage('local_studenthub_data', $str('settings_data'));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_configtext(
            "$c/maxcourses",
            $str('maxcourses'),
            $str('maxcourses_help'),
            $d['maxcourses'],
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext(
            "$c/minutesperactivity",
            $str('minutesperactivity'),
            $str('minutesperactivity_help'),
            $d['minutesperactivity'],
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configselect(
            "$c/creditlabel",
            $str('creditlabel'),
            $str('creditlabel_help'),
            $d['creditlabel'],
            ['courses' => $str('creditlabel_courses'), 'trainings' => $str('creditlabel_trainings'),
            'certificates' => $str('creditlabel_certificates')]
        ));
        $page->add(new admin_setting_configtext(
            "$c/livemodules",
            $str('livemodules'),
            $str('livemodules_help'),
            $d['livemodules'],
            PARAM_RAW_TRIMMED,
            50
        ));
        $page->add(new admin_setting_configtext(
            "$c/livewindowhours",
            $str('livewindowhours'),
            $str('livewindowhours_help'),
            $d['livewindowhours'],
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext(
            "$c/inactivedays",
            $str('inactivedays'),
            $str('inactivedays_help'),
            $d['inactivedays'],
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext(
            "$c/completiontarget",
            $str('completiontarget'),
            $str('completiontarget_help'),
            $d['completiontarget'],
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext(
            "$c/compliancetag",
            $str('compliancetag'),
            $str('compliancetag_help'),
            $d['compliancetag'],
            PARAM_TAG,
            20
        ));
        $page->add(new admin_setting_configtext(
            "$c/compliancetarget",
            $str('compliancetarget'),
            $str('compliancetarget_help'),
            $d['compliancetarget'],
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext("$c/seats", $str('seats'), $str('seats_help'), $d['seats'], PARAM_INT, 8));
    }
    $ADMIN->add('local_studenthub', $page);

    // 4. Requests for more time.
    $page = new admin_settingpage('local_studenthub_extensions', $str('settings_extensions'));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_configcheckbox(
            "$c/extensionrequests",
            $str('extensionrequests'),
            $str('extensionrequests_help'),
            $d['extensionrequests']
        ));
        $page->add(new admin_setting_configtext(
            "$c/requestdays",
            $str('requestdays'),
            $str('requestdays_help'),
            $d['requestdays'],
            PARAM_INT,
            4
        ));
    }
    $ADMIN->add('local_studenthub', $page);

    // 5. Search.
    $page = new admin_settingpage('local_studenthub_search', $str('settings_search'));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_configcheckbox(
            "$c/globalsearch",
            $str('globalsearch'),
            $str('globalsearch_help'),
            $d['globalsearch']
        ));
        $page->add(new admin_setting_configcheckbox("$c/aisearch", $str('aisearch'), $str('aisearch_help'), $d['aisearch']));
    }
    $ADMIN->add('local_studenthub', $page);

    // 6. Status and rollout.
    $ADMIN->add('local_studenthub', new admin_externalpage(
        'local_studenthub_status',
        $str('status'),
        new moodle_url('/local/studenthub/status.php'),
        'moodle/site:config'
    ));
}
