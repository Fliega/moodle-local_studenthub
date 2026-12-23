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

use local_studenthub\local\views;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\local\views::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_studenthub\observer::class)]
/**
 * Which views each kind of user gets, and cache invalidation on role changes.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_studenthub\local\views
 * @covers     \local_studenthub\observer
 */
final class views_test extends \advanced_testcase {
    /**
     * Students, teachers, hybrids and admins.
     */
    public function test_views(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $c1 = $gen->create_course();
        $c2 = $gen->create_course();
        $student = $gen->create_and_enrol($c1, 'student');
        $teacher = $gen->create_and_enrol($c1, 'editingteacher');
        $hybrid = $gen->create_and_enrol($c1, 'teacher');
        $gen->enrol_user($hybrid->id, $c2->id, 'student');
        $this->assertSame(['student'], views::available((int)$student->id));
        $this->assertSame(['teacher'], views::available((int)$teacher->id));
        $this->assertSame(['student', 'teacher'], views::available((int)$hybrid->id));
        $admin = get_admin();
        $this->assertContains('admin', views::available((int)$admin->id));

        // Enrolling the student as a teacher elsewhere purges the cached views through the observer.
        $c3 = $gen->create_course();
        $gen->enrol_user($student->id, $c3->id, 'editingteacher');
        $this->assertSame(['student', 'teacher'], views::available((int)$student->id));
    }

    /**
     * Without any course a user still gets the Student view.
     */
    public function test_no_courses(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertSame(['student'], views::available((int)$user->id));
        $this->setUser($user);
        $this->assertSame('student', views::resolve('admin'));
    }
}
