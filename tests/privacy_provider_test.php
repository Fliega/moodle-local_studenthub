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

use core_privacy\local\request\writer;
use local_studenthub\privacy\provider;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\privacy\provider::class)]
/**
 * Privacy provider.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
}
