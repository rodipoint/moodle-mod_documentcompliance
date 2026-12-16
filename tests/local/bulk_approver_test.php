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

use mod_documentcompliance\event\document_approved;
use mod_documentcompliance\task\finalize_approval;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for approving documents in bulk from the dashboard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(bulk_approver::class)]
final class bulk_approver_test extends \advanced_testcase {
    /**
     * Only submitted documents in the reviewer's own activities, where they may sign off, are approved.
     */
    public function test_approve(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $mine = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $nosignoff = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $theirs = $generator->create_module('documentcompliance', ['course' => $othercourse->id]);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $student = $generator->create_and_enrol($course, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/documentcompliance:signoff', CAP_PROHIBIT, $roleid, \context_module::instance($nosignoff->cmid)->id);

        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $make = fn(\stdClass $activity, string $state) => $plugingenerator->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $student->id,
            'status' => $state,
        ]);
        $ok = $make($mine, status::SUBMITTED);
        $draft = $make($mine, status::DRAFT);
        $rejected = $make($mine, status::REJECTED);
        $blocked = $make($nosignoff, status::SUBMITTED);
        $foreign = $make($theirs, status::SUBMITTED);

        $sink = $this->redirectEvents();
        $approver = new bulk_approver(new dashboard_scope((int) $teacher->id));
        $count = $approver->approve([$ok->id, $ok->id, $draft->id, $rejected->id, $blocked->id, $foreign->id, 0, 999999]);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof document_approved);
        $sink->close();

        $this->assertSame(1, $count);
        $this->assertCount(1, $events);
        $stored = $DB->get_record(document_manager::TABLE, ['id' => $ok->id]);
        $this->assertSame(status::PENDING_APPROVAL, $stored->status);
        $this->assertSame((int) $teacher->id, (int) $stored->signoffuserid);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(finalize_approval::class));
        foreach ([$draft, $rejected, $blocked, $foreign] as $untouched) {
            $this->assertSame($untouched->status, $DB->get_field(document_manager::TABLE, 'status', ['id' => $untouched->id]));
        }
        $this->assertSame(0, $approver->approve([]));
    }
}
