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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\widgets\course_grid::class)]
/**
 * Dashboard replacement, navigation and the course limit.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\hook_callbacks
 * @covers     \local_studenthub\widgets\course_grid
 */
final class hooks_test extends \advanced_testcase {
    /**
     * Keys of the primary navigation for the current user.
     *
     * @return \navigation_node[]
     */
    private function primary_nodes(): array {
        global $PAGE;
        // User tours read the address of the global page while the navigation is built.
        $PAGE->set_url('/local/studenthub/index.php');
        $page = new \moodle_page();
        $page->set_url('/local/studenthub/index.php');
        $page->set_context(\context_system::instance());
        $primary = new \core\navigation\views\primary($page);
        $primary->initialise();
        $out = [];
        foreach ($primary->get_children_key_list() as $key) {
            $out[$key] = $primary->get($key);
        }
        return $out;
    }

    /**
     * With the replacement on, there is one Dashboard link and it opens the hub.
     */
    public function test_navigation(): void {
        $this->resetAfterTest();
        set_config('enabledashboard', 1);
        set_config('enablemycourses', 1);
        $this->setUser($this->getDataGenerator()->create_user());
        $nodes = $this->primary_nodes();
        $this->assertArrayNotHasKey('myhome', $nodes);
        $this->assertArrayHasKey('local_studenthub', $nodes);
        $this->assertSame(get_string('myhome'), $nodes['local_studenthub']->text);
        $keys = array_keys($nodes);
        $this->assertLessThan(array_search('mycourses', $keys), array_search('local_studenthub', $keys));

        set_config('replacedashboard', 0, 'local_studenthub');
        $nodes = $this->primary_nodes();
        $this->assertArrayHasKey('myhome', $nodes);
        $this->assertSame(get_string('hub', 'local_studenthub'), $nodes['local_studenthub']->text);
    }

    /**
     * Visits of /my/ are redirected; other pages and the disabled setting are left alone.
     */
    public function test_redirect(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $hook = new \core\hook\output\before_http_headers($PAGE->get_renderer('core'));

        $PAGE->set_url('/my/courses.php');
        $PAGE->set_pagetype('my-index');
        hook_callbacks::redirect_dashboard($hook);

        set_config('replacedashboard', 0, 'local_studenthub');
        $PAGE = new \moodle_page();
        $PAGE->set_url('/my/');
        $PAGE->set_pagetype('my-index');
        hook_callbacks::redirect_dashboard($hook);

        set_config('replacedashboard', 1, 'local_studenthub');
        $this->expectException(\moodle_exception::class);
        hook_callbacks::redirect_dashboard($hook);
    }

    /**
     * The course grid shows the configured number of courses and links to the rest.
     */
    public function test_course_limit(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        for ($i = 1; $i <= 12; $i++) {
            $gen->enrol_user($user->id, $gen->create_course(['fullname' => 'Kurs ' . $i])->id, 'student');
        }
        $this->setUser($user);
        $layout = local\layout::effective('student', (int)$user->id);
        $data = (new widgets\course_grid())->export((int)$user->id, $layout);
        $this->assertCount(10, $data['courses']);
        $this->assertTrue($data['more']);
        $this->assertStringContainsString('12', $data['allcourseslabel']);

        set_config('maxcourses', 5, 'local_studenthub');
        $this->assertCount(5, (new widgets\course_grid())->export((int)$user->id, $layout)['courses']);
        $this->assertStringStartsWith('data:image/svg+xml', $data['courses'][0]['image'], 'Generated pattern without deprecation.');
    }

    /**
     * Uninstalling removes the personal layouts and the start page choice, and leaves other preferences alone.
     */
    public function test_uninstall(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/local/studenthub/db/uninstall.php');
        $hub = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        set_user_preference('local_studenthub_layout_student', '{}', $hub);
        set_user_preference('user_home_page_preference', '/local/studenthub/index.php', $hub);
        set_user_preference('user_home_page_preference', HOMEPAGE_MYCOURSES, $other);
        set_config('defaulthomepage', '/local/studenthub/index.php');

        $this->assertTrue(xmldb_local_studenthub_uninstall());
        $this->assertFalse($DB->record_exists('user_preferences', ['userid' => $hub->id]));
        $this->assertEquals(HOMEPAGE_MYCOURSES, $DB->get_field(
            'user_preferences',
            'value',
            ['userid' => $other->id, 'name' => 'user_home_page_preference']
        ));
        $this->assertEquals(HOMEPAGE_MY, get_config('core', 'defaulthomepage'));
    }
}
