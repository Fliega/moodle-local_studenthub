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

namespace local_studenthub;

use local_studenthub\local\config;
use local_studenthub\local\extension_requests;

/**
 * Hook callbacks: primary navigation, home page options and the settings of courses.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Adds the hub to the primary navigation. When it replaces the Dashboard, it takes the Dashboard's place and name,
     * so there is only one Dashboard link.
     *
     * @param \core\hook\navigation\primary_extend $hook
     * @return void
     */
    public static function primary_navigation(\core\hook\navigation\primary_extend $hook): void {
        if (during_initial_install() || !config::enabled() || !isloggedin() || isguestuser()) {
            return;
        }
        if (!has_capability('local/studenthub:view', \context_system::instance())) {
            return;
        }
        $primary = $hook->get_primaryview();
        $replace = config::replaces_dashboard();
        if (!$replace && !config::bool('primarynav')) {
            return;
        }
        $node = \navigation_node::create(
            config::hub_label(),
            new \moodle_url('/local/studenthub/index.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_studenthub',
            new \pix_icon('i/dashboard', '')
        );
        $node->showinflatnavigation = true;
        $dashboard = $primary->find('myhome', null);
        if ($replace && $dashboard) {
            $siblings = $dashboard->parent ? $dashboard->parent->get_children_key_list() : [];
            $next = $siblings[array_search('myhome', $siblings, true) + 1] ?? null;
            $dashboard->remove();
            $primary->add_node($node, $next);
            return;
        }
        $primary->add_node($node, $primary->find('mycourses', null) ? 'mycourses' : null);
    }

    /**
     * Sends visits of the core Dashboard (/my/) to the hub when the hub replaces it.
     *
     * Runs before any output, so a plain redirect is possible. Only /my/ itself is redirected: the page Admins
     * use to edit the default Dashboard (/my/indexsys.php) and My courses stay reachable.
     *
     * @param \core\hook\output\before_http_headers $hook
     * @return void
     */
    public static function redirect_dashboard(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;
        if (during_initial_install() || !config::replaces_dashboard() || !isloggedin() || isguestuser()) {
            return;
        }
        $path = $PAGE->has_set_url() ? $PAGE->url->get_path() : '';
        if (!preg_match('~/my/(index\.php)?$~', $path) || $PAGE->pagetype !== 'my-index') {
            return;
        }
        if (!has_capability('local/studenthub:view', \context_system::instance())) {
            return;
        }
        redirect(new \moodle_url('/local/studenthub/index.php'));
    }

    /**
     * Offers the hub as a home page, for the site default and for users who may choose their own.
     *
     * @param \core_user\hook\extend_default_homepage $hook
     * @return void
     */
    public static function default_homepage(\core_user\hook\extend_default_homepage $hook): void {
        if (!config::enabled()) {
            return;
        }
        $hook->add_option(new \core\url('/local/studenthub/index.php'), new \core\lang_string('hub', 'local_studenthub'));
    }

    /**
     * Adds the choice about requests for more time to the settings of a course.
     *
     * @param \core_course\hook\after_form_definition $hook
     * @return void
     */
    public static function course_form(\core_course\hook\after_form_definition $hook): void {
        if (!config::enabled() || !config::bool('extensionrequests')) {
            return;
        }
        $mform = $hook->mform;
        $mform->addElement('header', 'local_studenthub_header', get_string('hub', 'local_studenthub'));
        $mform->addElement('selectyesno', 'local_studenthub_extensions', get_string('courseextensions', 'local_studenthub'));
        $mform->addHelpButton('local_studenthub_extensions', 'courseextensions', 'local_studenthub');
        $courseid = (int)($hook->formwrapper->get_course()->id ?? 0);
        $mform->setDefault('local_studenthub_extensions', !$courseid || extension_requests::course_allows($courseid) ? 1 : 0);
    }

    /**
     * Stores the choice made in the settings of a course.
     *
     * Courses are also saved by imports and web services, without the field. The choice then stays as it is.
     *
     * @param \core_course\hook\after_form_submission $hook
     * @return void
     */
    public static function course_form_saved(\core_course\hook\after_form_submission $hook): void {
        $data = $hook->get_data();
        if (isset($data->local_studenthub_extensions) && !empty($data->id)) {
            extension_requests::set_course((int)$data->id, (bool)$data->local_studenthub_extensions);
        }
    }
}
