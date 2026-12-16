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

use core_external\external_api;

/**
 * Search and outreach web services, and the hub page renderable.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\external\search
 * @covers     \local_studenthub\search\quick_finder
 * @covers     \local_studenthub\external\message_inactive
 * @covers     \local_studenthub\output\hub
 */
final class services_test extends \advanced_testcase {

    /**
     * Search finds own courses and activities, never other courses.
     */
    public function test_search(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $mine = $gen->create_course(['fullname' => 'Advanced Networking']);
        $other = $gen->create_course(['fullname' => 'Advanced Secrets']);
        $gen->create_module('page', ['course' => $mine->id, 'name' => 'Advanced routing lab']);
        $gen->create_module('page', ['course' => $other->id, 'name' => 'Advanced hidden lab']);
        $user = $gen->create_and_enrol($mine, 'student');
        $this->setUser($user);
        set_config('globalsearch', 0, 'local_studenthub');
        $sink = $this->redirectEvents();
        $result = external_api::call_external_function('local_studenthub_search', ['view' => 'student', 'query' => 'advanced']);
        $this->assertFalse($result['error'], json_encode($result));
        $titles = array_column($result['data']['results'], 'title');
        $this->assertContains('Advanced Networking', $titles);
        $this->assertContains('Advanced routing lab', $titles);
        $this->assertNotContains('Advanced Secrets', $titles);
        $this->assertNotContains('Advanced hidden lab', $titles);
        $this->assertSame('native', $result['data']['engine']);
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof event\search_performed);
        $this->assertCount(1, $events);
        $this->assertSame(count($titles), reset($events)->other['results']);
    }

    /**
     * Messages reach inactive students only, and only from people allowed to send them.
     */
    public function test_message_inactive(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $inactive = $gen->create_and_enrol($course, 'student');
        $active = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $DB->insert_record('user_lastaccess', ['userid' => $active->id, 'courseid' => $course->id, 'timeaccess' => time()]);
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        $result = external_api::call_external_function('local_studenthub_message_inactive',
            ['courseid' => $course->id, 'message' => 'Wie geht es Ihnen?']);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(1, $result['data']['sent']);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int)$inactive->id, (int)$messages[0]->useridto);

        $this->setUser($active);
        $result = external_api::call_external_function('local_studenthub_message_inactive',
            ['courseid' => $course->id, 'message' => 'Hallo']);
        $this->assertTrue($result['error'], 'Students cannot message other students through the hub.');
    }

    /**
     * The page context: switcher only for hybrid users, async widgets as placeholders.
     */
    public function test_hub_context(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $this->setUser($student);
        $PAGE->set_url('/local/studenthub/index.php');
        $output = $PAGE->get_renderer('core');
        $context = (new output\hub('student', (int)$student->id))->export_for_template($output);
        $this->assertFalse($context['hasswitcher']);
        $this->assertSame('student_hero', $context['main'][0]['name']);
        $this->assertNotEmpty($context['main'][0]['html']);
        $momentum = array_values(array_filter($context['side'], static fn($w) => $w['name'] === 'momentum'))[0];
        $this->assertTrue($momentum['async']);
        $this->assertSame('', $momentum['html']);
        $this->assertNotEmpty($output->render_from_template('local_studenthub/hub', $context));
    }
}
