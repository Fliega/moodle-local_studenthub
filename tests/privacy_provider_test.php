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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_studenthub\local\extension_requests;
use local_studenthub\privacy\provider;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\privacy\provider::class)]
/**
 * Privacy provider.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\privacy\provider
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Layouts and the last view are exported as user preferences.
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        set_user_preference('local_studenthub_layout_student', json_encode(['main' => ['course_grid'], 'side' => [],
            'hidden' => [], 'density' => 'compact',
            'shortcuts' => [['label' => 'Bibliothek', 'url' => '/mod/url/view.php?id=3']]]));
        set_user_preference('local_studenthub_lastview', 'student');
        provider::export_user_preferences((int)$user->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('local_studenthub');
        $this->assertObjectHasProperty('local_studenthub_layout_student', $prefs);
        $this->assertStringContainsString('Bibliothek', $prefs->local_studenthub_layout_student->description);
        $this->assertSame('student', $prefs->local_studenthub_lastview->value);
    }

    /**
     * Requests for more time: found, exported without the explanation for the teacher, and deleted.
     */
    public function test_requests(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        [$ann, $ben, $teacher] = [$generator->create_user(), $generator->create_user(), $generator->create_user()];
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($assign->cmid);
        foreach ([$ann, $ben] as $user) {
            $DB->insert_record(extension_requests::TABLE, ['courseid' => $course->id, 'assignid' => $assign->id,
                'userid' => $user->id, 'status' => extension_requests::APPROVED, 'requesteddate' => time(), 'granteddate' => time(),
                'reason' => 'Ill', 'deciderid' => $teacher->id, 'timecreated' => time(), 'timemodified' => time()]);
        }
        foreach ([$ann, $teacher] as $user) {
            $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$user->id)->get_contextids());
        }
        $list = new userlist($context, 'local_studenthub');
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing([$ann->id, $ben->id, $teacher->id], $list->get_userids());

        $path = [get_string('pluginname', 'local_studenthub')];
        provider::export_user_data(new approved_contextlist($ann, 'local_studenthub', [$context->id]));
        $data = writer::with_context($context)->get_data($path);
        $this->assertSame('Ill', $data->requests[0]['reason']);
        writer::reset();
        provider::export_user_data(new approved_contextlist($teacher, 'local_studenthub', [$context->id]));
        $data = writer::with_context($context)->get_data($path);
        $this->assertCount(2, $data->answered);
        $this->assertArrayNotHasKey('reason', $data->answered[0]);

        provider::delete_data_for_user(new approved_contextlist($teacher, 'local_studenthub', [$context->id]));
        $this->assertSame(2, $DB->count_records(extension_requests::TABLE, ['deciderid' => 0]));
        provider::delete_data_for_users(new approved_userlist($context, 'local_studenthub', [$ann->id]));
        $this->assertEquals([$ben->id], $DB->get_fieldset_select(extension_requests::TABLE, 'userid', '1 = 1'));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(extension_requests::TABLE));
    }
}
