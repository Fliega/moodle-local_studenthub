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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/webservice_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\search::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\search\quick_finder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\ask_ai::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\search\ai_helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\message_inactive::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\teacher_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\student_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\output\hub::class)]
/**
 * Search and outreach web services, and the hub page renderable.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\external\search
 * @covers     \local_studenthub\search\quick_finder
 * @covers     \local_studenthub\external\ask_ai
 * @covers     \local_studenthub\search\ai_helper
 * @covers     \local_studenthub\external\message_inactive
 * @covers     \local_studenthub\local\teacher_data
 * @covers     \local_studenthub\local\student_data
 * @covers     \local_studenthub\output\hub
 */
final class services_test extends \advanced_testcase {
    use webservice_helper;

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
        $result = $this->call_service('local_studenthub_search', ['view' => 'student', 'query' => 'advanced']);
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
        $result = $this->call_service(
            'local_studenthub_message_inactive',
            ['courseid' => $course->id, 'message' => 'Wie geht es Ihnen?']
        );
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(1, $result['data']['sent']);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int)$inactive->id, (int)$messages[0]->useridto);

        $this->setUser($active);
        $result = $this->call_service(
            'local_studenthub_message_inactive',
            ['courseid' => $course->id, 'message' => 'Hallo']
        );
        $this->assertTrue($result['error'], 'Students cannot message other students through the hub.');
    }

    /**
     * In separate groups a teacher counts and reaches the students of their own groups only.
     */
    public function test_message_inactive_separate_groups(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $own = $gen->create_group(['courseid' => $course->id]);
        $other = $gen->create_group(['courseid' => $course->id]);
        $ownstudent = $gen->create_and_enrol($course, 'student');
        $otherstudent = $gen->create_and_enrol($course, 'student');
        $assistant = $gen->create_and_enrol($course, 'teacher');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $gen->create_group_member(['groupid' => $own->id, 'userid' => $ownstudent->id]);
        $gen->create_group_member(['groupid' => $own->id, 'userid' => $assistant->id]);
        $gen->create_group_member(['groupid' => $other->id, 'userid' => $otherstudent->id]);

        $this->setUser($assistant);
        $this->assertSame(1, local\teacher_data::engagement((int)$assistant->id)['inactive']);
        // The chart covers the whole course, and the widget says so.
        $this->assertTrue(local\teacher_data::engagement((int)$assistant->id)['limited']);
        $sink = $this->redirectMessages();
        $result = $this->call_service('local_studenthub_message_inactive', ['courseid' => $course->id, 'message' => 'Hallo']);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame([(int)$ownstudent->id], array_map(static fn($m) => (int)$m->useridto, $sink->get_messages()));

        // Without a group there is nobody to reach.
        groups_remove_member($own, $assistant);
        $sink->clear();
        $result = $this->call_service('local_studenthub_message_inactive', ['courseid' => $course->id, 'message' => 'Hallo']);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(0, $result['data']['sent']);
        $this->assertCount(0, $sink->get_messages());

        // Teachers with access to all groups reach everybody.
        $this->setUser($teacher);
        $this->assertSame(2, local\teacher_data::engagement((int)$teacher->id)['inactive']);
        $this->assertFalse(local\teacher_data::engagement((int)$teacher->id)['limited']);
        $result = $this->call_service('local_studenthub_message_inactive', ['courseid' => $course->id, 'message' => 'Hallo']);
        $this->assertSame(2, $result['data']['sent']);
    }

    /**
     * Messages need the permission for bulk messages, and reach active enrolments only.
     */
    public function test_message_inactive_permission_and_enrolment(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $gen->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');

        $inactive = local\teacher_data::inactive_students((int)$course->id, 7);
        $this->assertSame([(int)$student->id], array_map('intval', array_column($inactive, 'id')));
        $this->assertSame(1, local\teacher_data::course_figures([(int)$course->id])[(int)$course->id]['inactive']);

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:bulkmessaging', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        $result = $this->call_service('local_studenthub_message_inactive', ['courseid' => $course->id, 'message' => 'Hallo']);
        $this->assertTrue($result['error']);
        $this->assertSame('nopermissions', $result['exception']->errorcode);
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame(0, local\teacher_data::engagement((int)$teacher->id)['inactive']);
    }

    /**
     * Titles found by the search for the current user.
     *
     * @param string $query
     * @return string[]
     */
    private function found(string $query): array {
        return array_column(search\quick_finder::search($query, 'student')['results'], 'title');
    }

    /**
     * Dates of a group and grading dates are found only by the people they are meant for.
     */
    public function test_search_events_of_groups_and_graders(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('globalsearch', 0, 'local_studenthub');
        set_config('livemodules', 'assign', 'local_studenthub');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $group = $gen->create_group(['courseid' => $course->id]);
        $member = $gen->create_and_enrol($course, 'student');
        $outsider = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Report']);
        $event = ['description' => '', 'format' => FORMAT_HTML, 'courseid' => $course->id, 'userid' => 0,
            'modulename' => 'assign', 'instance' => $assign->id, 'timestart' => time() + HOURSECS, 'timemodified' => time(),
            'uuid' => ''];
        $DB->insert_record('event', $event + ['name' => 'Milestone for all', 'groupid' => 0, 'eventtype' => 'due']);
        $DB->insert_record('event', $event + ['name' => 'Milestone blue', 'groupid' => $group->id, 'eventtype' => 'due']);
        $DB->insert_record('event', $event + ['name' => 'Milestone marking', 'groupid' => 0, 'eventtype' => 'gradingdue']);

        $live = static function () use ($course): array {
            return array_column(local\student_data::live_sessions([(int)$course->id], 24), 'name');
        };
        $this->setUser($outsider);
        $this->assertEqualsCanonicalizing(['Milestone for all'], $this->found('Milestone'));
        $this->assertNotContains('Milestone blue', $live());
        $this->setUser($member);
        $this->assertEqualsCanonicalizing(['Milestone for all', 'Milestone blue'], $this->found('Milestone'));
        $this->assertContains('Milestone blue', $live());
        $this->setUser($teacher);
        $this->assertEqualsCanonicalizing(
            ['Milestone for all', 'Milestone blue', 'Milestone marking'],
            $this->found('Milestone')
        );
    }

    /**
     * Discussions are found only by people who may view discussions in the forum.
     */
    public function test_search_discussions_permission(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('globalsearch', 0, 'local_studenthub');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $forum = $gen->create_module('forum', ['course' => $course->id, 'name' => 'Exchange']);
        $gen->get_plugin_generator('mod_forum')->create_discussion(['course' => $course->id, 'forum' => $forum->id,
            'userid' => $teacher->id, 'name' => 'Excursion plans']);

        $this->setUser($student);
        $this->assertSame(['Excursion plans'], $this->found('Excursion'));
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/forum:viewdiscussion', CAP_PROHIBIT, $roleid, \context_module::instance($forum->cmid));
        $this->assertSame([], $this->found('Excursion'));
    }

    /**
     * The prompt holds titles, but no excerpts and no names of people or cohorts.
     */
    public function test_ai_prompt_holds_titles_only(): void {
        $results = [];
        foreach (
            ['content' => 'Reading list', 'user' => 'Lena Example', 'cohort' => 'Scholarship holders',
                'course' => 'Statistics'] as $kind => $title
        ) {
            $results[] = ['kind' => $kind, 'kindlabel' => 'Label', 'title' => $title, 'detail' => 'Private excerpt', 'url' => ''];
        }
        $prompt = search\ai_helper::prompt('What should I read?', $results);
        $this->assertStringContainsString('[1] Label: Reading list', $prompt);
        $this->assertStringContainsString('[4] Label: Statistics', $prompt);
        $this->assertStringContainsString('What should I read?', $prompt);
        $this->assertStringNotContainsString('Private excerpt', $prompt);
        $this->assertStringNotContainsString('Lena Example', $prompt);
        $this->assertStringNotContainsString('Scholarship holders', $prompt);

        // Global search areas whose titles are names of people.
        $this->assertSame('user', search\quick_finder::area_kind('core_user-user'));
        $this->assertSame('user', search\quick_finder::area_kind('core_message-message_received'));
        $this->assertSame('content', search\quick_finder::area_kind('mod_page-activity'));
    }

    /**
     * Nothing is sent to the provider before the user has accepted the AI policy of the site.
     */
    public function test_ask_ai_needs_policy(): void {
        $this->resetAfterTest();
        set_config('aisearch', 1, 'local_studenthub');
        set_config('globalsearch', 0, 'local_studenthub');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Advanced Networking']);
        $user = $gen->create_and_enrol($course, 'student');
        $this->setUser($user);

        $prompts = [];
        $manager = $this->createStub(\core_ai\manager::class);
        $manager->method('is_action_available')->willReturn(true);
        $manager->method('process_action')->willReturnCallback(static function ($action) use (&$prompts) {
            $prompts[] = $action->get_configuration('prompttext');
            $response = new \core_ai\aiactions\responses\response_generate_text(true);
            $response->set_response_data(['generatedcontent' => 'Open [1].']);
            return $response;
        });
        \core\di::set(\core_ai\manager::class, $manager);

        $args = ['view' => 'student', 'query' => 'advanced'];
        $result = $this->call_service('local_studenthub_ask_ai', $args);
        $this->assertTrue($result['error']);
        $this->assertSame('erroraipolicy', $result['exception']->errorcode);
        $this->assertSame([], $prompts);

        \core_ai\manager::user_policy_accepted((int)$user->id, \context_system::instance()->id);
        $result = $this->call_service('local_studenthub_ask_ai', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame('Open [1].', $result['data']['text']);
        $this->assertCount(1, $prompts);
        $this->assertStringContainsString('Advanced Networking', $prompts[0]);

        // Learners do not see technical messages of the provider.
        $failure = $this->createStub(\core_ai\aiactions\responses\response_generate_text::class);
        $failure->method('get_success')->willReturn(false);
        $failure->method('get_errormessage')->willReturn('Failed to connect to ai.internal.example');
        $broken = $this->createStub(\core_ai\manager::class);
        $broken->method('is_action_available')->willReturn(true);
        $broken->method('process_action')->willReturn($failure);
        \core\di::set(\core_ai\manager::class, $broken);
        $result = $this->call_service('local_studenthub_ask_ai', $args);
        $this->assertFalse($result['data']['success']);
        $this->assertSame(get_string('erroraiunavailable', 'local_studenthub'), $result['data']['text']);

        // Administrators need the reason to repair it.
        $this->setAdminUser();
        \core_ai\manager::user_policy_accepted((int)get_admin()->id, \context_system::instance()->id);
        $result = $this->call_service('local_studenthub_ask_ai', ['view' => 'admin', 'query' => 'advanced']);
        $this->assertStringContainsString('Failed to connect to ai.internal.example', $result['data']['text']);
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

    /**
     * Results of the global search are plain text, whatever signs they contain.
     */
    public function test_global_search_texts(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/search/tests/fixtures/mock_search_engine.php');
        $CFG->enableglobalsearch = true;
        $CFG->searchengine = 'simpledb';
        set_config('globalsearch', 1, 'local_studenthub');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $this->setUser($gen->create_and_enrol($course, 'student'));
        $engine = new class extends \mock_search\engine {
            /** @var array Texts of the results. */
            public array $texts = [];

            /**
             * The stored results.
             *
             * @param \stdClass $data
             * @param mixed $usercontexts
             * @param int $limit
             * @return array
             */
            public function execute_query($data, $usercontexts, $limit = 0) {
                $docs = [];
                foreach ($this->texts as $id => [$title, $content]) {
                    $doc = new \core_search\document($id, 'mod_page', 'activity');
                    $doc->set('title', $title);
                    $doc->set('content', $content);
                    $doc->set_doc_url(new \moodle_url('/mod/page/view.php', ['id' => $id]));
                    $docs[] = $doc;
                }
                return $docs;
            }
        };
        $engine->texts = [
            1 => ['Is p<0.05 enough?', "Only with n>30,\n  A & B"],
            2 => ['@@HI_S@@Regression@@HI_E@@ in R', 'Use x <- @@HI_S@@regression@@HI_E@@(y)'],
            3 => [str_repeat('Ä', 200), ''],
        ];
        $instance = new \ReflectionProperty(\core_search\manager::class, 'instance');
        $instance->setValue(null, new \core_search\manager($engine));
        $answer = $this->call_service('local_studenthub_search', ['view' => 'student', 'query' => 'regression']);
        \core_search\manager::clear_static();
        $this->assertFalse($answer['error'], json_encode($answer));
        $this->assertSame('global', $answer['data']['engine']);
        $results = $answer['data']['results'];
        $this->assertSame(['Is p<0.05 enough?', 'Regression in R', str_repeat('Ä', 117) . '...'], array_column($results, 'title'));
        $this->assertSame(['Only with n>30, A & B', 'Use x <- regression(y)', ''], array_column($results, 'detail'));
    }
}
