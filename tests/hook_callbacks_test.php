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

namespace mod_documentcompliance;

use core\hook\navigation\primary_extend;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the hook callbacks.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(hook_callbacks::class)]
final class hook_callbacks_test extends \advanced_testcase {
    /**
     * Whether the primary navigation has the dashboard for the current user.
     *
     * @return bool
     */
    private function menu_has_dashboard(): bool {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_context(\context_system::instance());
        $primary = new \core\navigation\views\primary($PAGE);
        $primary->initialise();
        return (bool) $primary->find(hook_callbacks::DASHBOARD_NODE, \navigation_node::TYPE_CUSTOM);
    }

    /**
     * Reviewers get the menu link; students, guests and visitors don't; admins can turn it off.
     */
    public function test_menu_link(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->create_module('documentcompliance', ['course' => $course->id]);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $student = $generator->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $this->assertTrue($this->menu_has_dashboard());
        $this->setUser($student);
        $this->assertFalse($this->menu_has_dashboard());
        $this->setGuestUser();
        $this->assertFalse($this->menu_has_dashboard());
        $this->setUser(null);
        $this->assertFalse($this->menu_has_dashboard());

        set_config('dashboardinmenu', 0, 'mod_documentcompliance');
        $this->setUser($teacher);
        $this->assertFalse($this->menu_has_dashboard());
    }

    /**
     * The callback is registered with core's hook manager.
     */
    public function test_registered(): void {
        $callbacks = \core\di::get(\core\hook\manager::class)->get_callbacks_for_hook(primary_extend::class);
        $this->assertContains(
            hook_callbacks::class . '::extend_primary_navigation',
            array_column($callbacks, 'callback')
        );
    }
}
