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
 * Tests for which activities a user reviews from the dashboard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_scope::class)]
final class dashboard_scope_test extends \advanced_testcase {
    /** @var \stdClass Activity in course A (category 1). */
    private \stdClass $a;

    /** @var \stdClass Activity in course B (category 2). */
    private \stdClass $b;

    /** @var \stdClass Course A. */
    private \stdClass $coursea;

    /** @var \core_course_category Category of course B. */
    private \core_course_category $categoryb;

    /**
     * Two courses in two categories, each with an activity.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $categorya = $generator->create_category();
        $this->categoryb = $generator->create_category();
        $this->coursea = $generator->create_course(['category' => $categorya->id, 'fullname' => 'Alpha']);
        $courseb = $generator->create_course(['category' => $this->categoryb->id, 'fullname' => 'Beta & Co']);
        $this->a = $generator->create_module('documentcompliance', ['course' => $this->coursea->id, 'name' => 'Licenses']);
        $this->b = $generator->create_module('documentcompliance', ['course' => $courseb->id, 'name' => 'EMT']);
    }

    /**
     * A site manager sees every activity, sorted by course, with plain-text names.
     */
    public function test_site_manager_sees_all(): void {
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);
        $scope = new dashboard_scope((int) $manager->id);

        $activities = $scope->activities();
        $this->assertSame([(int) $this->a->id, (int) $this->b->id], array_keys($activities));
        $this->assertSame('Beta & Co', $activities[$this->b->id]->coursename);
        $this->assertSame('EMT', $activities[$this->b->id]->name);
        $this->assertSame((int) $this->b->cmid, $activities[$this->b->id]->cmid);
        $this->assertSame(\context_module::instance($this->b->cmid)->id, $activities[$this->b->id]->contextid);
        $this->assertTrue($scope->contains((int) $this->b->id));
        $this->assertTrue($scope->can_signoff((int) $this->b->id));
        $this->assertSame((int) $manager->id, $scope->get_userid());
    }

    /**
     * A category manager sees only their category's activities.
     */
    public function test_category_manager(): void {
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_coursecat::instance($this->categoryb->id)->id);
        $this->assertSame([(int) $this->b->id], array_keys((new dashboard_scope((int) $manager->id))->activities()));
    }

    /**
     * A teacher sees only the courses they teach; a student and an outsider see nothing.
     */
    public function test_teacher_student_outsider(): void {
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->coursea, 'teacher');
        $student = $generator->create_and_enrol($this->coursea, 'student');
        $outsider = $generator->create_user();

        $scope = new dashboard_scope((int) $teacher->id);
        $this->assertSame([(int) $this->a->id], array_keys($scope->activities()));
        $this->assertFalse($scope->contains((int) $this->b->id));
        $this->assertFalse($scope->can_signoff((int) $this->b->id));
        $this->assertSame([], (new dashboard_scope((int) $student->id))->activities());
        $this->assertSame([], (new dashboard_scope((int) $outsider->id))->activities());
    }

    /**
     * An override on one activity takes it off the dashboard, or leaves it visible without sign-off.
     */
    public function test_activity_overrides(): void {
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->coursea, 'teacher');
        $second = $generator->create_module('documentcompliance', ['course' => $this->coursea->id]);
        $roleid = (int) $this->get_role_id('teacher');
        assign_capability('mod/documentcompliance:viewreport', CAP_PROHIBIT, $roleid, \context_module::instance($second->cmid)->id);
        assign_capability('mod/documentcompliance:signoff', CAP_PROHIBIT, $roleid, \context_module::instance($this->a->cmid)->id);

        $scope = new dashboard_scope((int) $teacher->id);
        $this->assertSame([(int) $this->a->id], array_keys($scope->activities()));
        $this->assertFalse($scope->can_signoff((int) $this->a->id));
    }

    /**
     * Access for the menu is remembered for the session.
     */
    public function test_has_access_is_cached(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->coursea, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->coursea, 'student');
        $this->assertTrue(dashboard_scope::has_access((int) $teacher->id));
        $this->assertFalse(dashboard_scope::has_access((int) $student->id));

        // Losing the role doesn't show until the cached answer expires.
        role_unassign($this->get_role_id('teacher'), $teacher->id, \context_course::instance($this->coursea->id)->id);
        $this->assertTrue(dashboard_scope::has_access((int) $teacher->id));
        \cache::make('mod_documentcompliance', dashboard_scope::ACCESS_CACHE)->purge();
        $this->assertFalse(dashboard_scope::has_access((int) $teacher->id));
    }

    /**
     * Id of a standard role.
     *
     * @param string $shortname Role short name.
     * @return int
     */
    private function get_role_id(string $shortname): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }
}
