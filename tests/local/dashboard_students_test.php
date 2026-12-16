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

namespace mod_documentcompliance\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the dashboard's choice of students.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_students::class)]
final class dashboard_students_test extends \advanced_testcase {
    /**
     * Each reviewer is offered the students of their own courses only, once each and by name, without reviewers.
     */
    public function test_names(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $first = $generator->create_course();
        $second = $generator->create_course();
        $unused = $generator->create_course();
        foreach ([$first, $second] as $course) {
            $generator->create_module('documentcompliance', ['course' => $course->id]);
        }
        $user = fn(string $name) => $generator->create_user(['firstname' => $name, 'lastname' => 'Lee']);
        [$zoe, $ann, $bob, $teacher] = array_map($user, ['Zoe', 'Ann', 'Bob', 'Terry']);
        $generator->enrol_user($zoe->id, $first->id, 'student');
        $generator->enrol_user($ann->id, $first->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $generator->enrol_user($ann->id, $second->id, 'student');
        $generator->enrol_user($bob->id, $second->id, 'student');
        $generator->enrol_user($user('Nobody')->id, $unused->id, 'student');
        $generator->enrol_user($teacher->id, $first->id, 'teacher');
        $names = fn(int $userid) => (new dashboard_students(new dashboard_scope($userid)))->names();

        $this->assertSame([(int) $ann->id => 'Ann Lee', (int) $zoe->id => 'Zoe Lee'], $names((int) $teacher->id));
        $this->assertSame(['Ann Lee', 'Bob Lee', 'Zoe Lee'], array_values($names((int) get_admin()->id)));
        $this->assertSame([], $names((int) $bob->id));

        // Someone who teaches one course and studies in another is a student to the second one's reviewers.
        $generator->enrol_user($teacher->id, $second->id, 'student');
        $this->assertContains('Terry Lee', $names((int) get_admin()->id));
        $this->assertNotContains('Terry Lee', $names((int) $teacher->id));

        delete_user($zoe);
        $this->assertNotContains('Zoe Lee', $names((int) $teacher->id));
    }
}
