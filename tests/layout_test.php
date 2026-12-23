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

use local_studenthub\local\layout;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/webservice_helper.php');

/**
 * Blueprints, personal layouts and the layout web services.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\local\layout
 * @covers     \local_studenthub\external\save_layout
 * @covers     \local_studenthub\external\reset_layout
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\layout::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\save_layout::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\external\reset_layout::class)]
final class layout_test extends \advanced_testcase {
    use webservice_helper;

    /**
     * A student enrolled in one course.
     *
     * @return \stdClass
     */
    private function student(): \stdClass {
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        return $user;
    }

    /**
     * Partial saves through the AJAX path keep the other values; the preference survives a reload.
     */
    public function test_save_through_ajax(): void {
        $this->resetAfterTest();
        $user = $this->student();
        $sink = $this->redirectEvents();
        $result = $this->call_service(
            'local_studenthub_save_layout',
            ['view' => 'student', 'main' => ['course_grid', 'student_hero'], 'hidden' => ['student_tabs']]
        );
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(['course_grid', 'student_hero'], $result['data']['main']);
        $this->assertSame(['momentum', 'student_tabs'], $result['data']['side']);

        $result = $this->call_service('local_studenthub_save_layout', ['view' => 'student', 'density' => 'compact']);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(['course_grid', 'student_hero'], $result['data']['main'], 'Omitted keys keep their value.');
        $this->assertSame(['student_tabs'], $result['data']['hidden']);
        $this->assertSame('compact', $result['data']['density']);

        // Reload: the value comes from the user preference.
        \cache::make('local_studenthub', 'views')->purge();
        $layout = layout::effective('student', (int)$user->id);
        $this->assertSame('compact', $layout['density']);
        $this->assertTrue($layout['personal']);

        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof event\layout_saved);
        $this->assertCount(2, $events);
        $event = reset($events);
        $this->assertSame((int)$user->id, (int)$event->relateduserid);
        $this->assertSame('student', $event->other['view']);
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(\moodle_url::class, $event->get_url());
    }

    /**
     * Locked widgets cannot be hidden, unknown widgets and foreign links are refused.
     */
    public function test_validation(): void {
        $this->resetAfterTest();
        $this->student();
        foreach (
            [['hidden' => ['student_hero']], ['main' => ['grading_queue']],
                ['shortcuts' => [['label' => 'Evil', 'url' => 'https://evil.example.com/']]]] as $bad
        ) {
            $result = $this->call_service('local_studenthub_save_layout', ['view' => 'student'] + $bad);
            $this->assertTrue($result['error'], json_encode($bad));
        }
        $result = $this->call_service('local_studenthub_save_layout', ['view' => 'admin', 'density' => 'compact']);
        $this->assertTrue($result['error'], 'A student has no Admin view.');
    }

    /**
     * Reset and forced rollout bring back the blueprint.
     */
    public function test_reset_and_rollout(): void {
        $this->resetAfterTest();
        $user = $this->student();
        layout::save('student', (int)$user->id, ['main' => ['course_grid', 'student_hero']]);
        $result = $this->call_service('local_studenthub_reset_layout', ['view' => 'student']);
        $this->assertFalse($result['error']);
        $this->assertSame(['student_hero', 'course_grid'], $result['data']['main']);
        $this->assertNull(get_user_preferences('local_studenthub_layout_student'));

        layout::save('student', (int)$user->id, ['main' => ['course_grid', 'student_hero']]);
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        layout::force('student');
        $this->assertCount(1, array_filter($sink->get_events(), static fn($e) => $e instanceof event\blueprint_forced));
        $this->assertFalse(layout::effective('student', (int)$user->id)['personal']);
    }

    /**
     * The blueprint setting writes and reads the Admin's choices.
     */
    public function test_blueprint_setting(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new admin\setting_blueprint('teacher', 'Teacher', '');
        $error = $setting->write_setting([
            'grading_queue' => ['column' => 'main', 'order' => 2, 'locked' => 1],
            'course_insights' => ['column' => 'main', 'order' => 1],
            'engagement' => ['column' => 'off', 'order' => 3],
            'live_sessions' => ['column' => 'side', 'order' => 4, 'hidden' => 1],
        ]);
        $this->assertSame('', $error);
        $bp = layout::blueprint('teacher');
        $this->assertSame(['course_insights', 'grading_queue'], $bp['main']);
        $this->assertSame(['engagement'], $bp['disabled']);
        $this->assertSame(['live_sessions'], $bp['hidden']);
        $this->assertNotSame('', $setting->write_setting(['grading_queue' => ['column' => 'off', 'locked' => 1]]));
        $this->assertStringContainsString('grading_queue', $setting->output_html($setting->get_setting()));
    }
}
