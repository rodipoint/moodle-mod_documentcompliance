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

namespace mod_documentcompliance\task;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\status;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the plugin's ad-hoc and scheduled tasks.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(send_submission_notification::class)]
#[CoversClass(finalize_approval::class)]
#[CoversClass(process_notifications::class)]
final class tasks_test extends \advanced_testcase {
    /** @var int Frozen current time. */
    private const NOW = 1750000000;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Reviewer. */
    private \stdClass $teacher;

    /**
     * Course with an activity, a student, an active reviewer and a suspended reviewer.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->activity = $generator->create_module('documentcompliance', ['course' => $this->course->id]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'teacher');
        $generator->create_and_enrol($this->course, 'teacher', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
    }

    /**
     * A document in the default activity.
     *
     * @param array $fields Fields to set.
     * @return \stdClass
     */
    private function document(array $fields = []): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document($fields + [
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
        ]);
    }

    /**
     * Queue an ad-hoc task for a document.
     *
     * @param string $classname Task class.
     * @param array $data Custom data.
     */
    private function queue(string $classname, array $data): void {
        $task = new $classname();
        $task->set_custom_data($data);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Active reviewers are told once about a submission; students and suspended reviewers are not.
     */
    public function test_submission_notification(): void {
        $document = $this->document();
        $sink = $this->redirectMessages();
        $this->queue(send_submission_notification::class, ['documentid' => $document->id]);
        $this->queue(send_submission_notification::class, ['documentid' => $document->id]);
        ob_start();
        $this->runAdhocTasks(send_submission_notification::class);
        ob_end_clean();

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int) $this->teacher->id, (int) $messages[0]->useridto);
    }

    /**
     * Nothing is sent for missing, unsubmitted or silenced documents.
     */
    public function test_submission_notification_skips(): void {
        global $DB;
        $draft = $this->document(['status' => status::DRAFT]);
        $silent = $this->document();
        $DB->set_field('documentcompliance', 'notifysubmission', 0, ['id' => $this->activity->id]);
        $sink = $this->redirectMessages();
        foreach ([$draft->id, $silent->id, -1] as $id) {
            $this->queue(send_submission_notification::class, ['documentid' => $id]);
        }
        ob_start();
        $this->runAdhocTasks(send_submission_notification::class);
        ob_end_clean();
        $this->assertSame(0, $sink->count());
    }

    /**
     * Tasks from earlier versions named one teacher; only that teacher is told.
     */
    public function test_reviewers_restricted_to_one(): void {
        $context = \context_module::instance($this->activity->cmid);
        $this->assertCount(1, send_submission_notification::reviewers($context));
        $this->assertSame([], send_submission_notification::reviewers($context, (int) $this->student->id));
        $this->assertSame(
            [(int) $this->teacher->id],
            array_keys(send_submission_notification::reviewers($context, (int) $this->teacher->id))
        );
    }

    /**
     * The ad-hoc task finalizes pending approvals and ignores anything else.
     */
    public function test_finalize_approval(): void {
        global $DB;
        $pending = $this->document(['status' => status::PENDING_APPROVAL]);
        $rejected = $this->document(['status' => status::REJECTED]);
        $sink = $this->redirectMessages();
        foreach ([$pending->id, $rejected->id, -1] as $id) {
            $this->queue(finalize_approval::class, ['documentid' => $id]);
        }
        ob_start();
        $this->runAdhocTasks(finalize_approval::class);
        ob_end_clean();

        $this->assertSame(status::APPROVED, $DB->get_field(document_manager::TABLE, 'status', ['id' => $pending->id]));
        $this->assertSame(status::REJECTED, $DB->get_field(document_manager::TABLE, 'status', ['id' => $rejected->id]));
        $this->assertSame(1, $sink->count());
    }

    /**
     * The scheduled task queues missed submissions, finalizes approvals and handles expiry.
     */
    public function test_process_notifications(): void {
        global $DB;
        $missed = $this->document();
        $pending = $this->document(['status' => status::PENDING_APPROVAL]);
        $old = $this->document(['status' => status::APPROVED, 'expirationdate' => self::NOW - 1]);
        $this->redirectMessages();

        $task = new process_notifications();
        $this->assertNotSame('', $task->get_name());
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('1 submission(s) queued', $output);
        $queued = \core\task\manager::get_adhoc_tasks(send_submission_notification::class);
        $this->assertCount(1, $queued);
        $this->assertSame((int) $missed->id, (int) reset($queued)->get_custom_data()->documentid);
        $this->assertSame(status::APPROVED, $DB->get_field(document_manager::TABLE, 'status', ['id' => $pending->id]));
        $this->assertSame(status::EXPIRED, $DB->get_field(document_manager::TABLE, 'status', ['id' => $old->id]));
    }

    /**
     * With submission notices off, nothing is queued; activities without a course module are skipped.
     */
    public function test_process_notifications_quiet(): void {
        global $DB;
        $this->document();
        $DB->set_field('documentcompliance', 'notifysubmission', 0, ['id' => $this->activity->id]);
        $DB->insert_record('documentcompliance', (object) [
            'course' => $this->course->id,
            'name' => 'Orphan',
            'timecreated' => self::NOW,
            'timemodified' => self::NOW,
        ]);
        ob_start();
        (new process_notifications())->execute();
        $output = ob_get_clean();
        $this->assertSame('', $output);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(send_submission_notification::class));
    }
}
