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
use mod_documentcompliance\event\document_deleted;
use mod_documentcompliance\event\document_rejected;
use mod_documentcompliance\event\document_submitted;
use mod_documentcompliance\event\document_updated;
use mod_documentcompliance\task\finalize_approval;
use mod_documentcompliance\task\send_submission_notification;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the document manager.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_manager::class)]
#[CoversClass(document_queries::class)]
#[CoversClass(document_actions::class)]
#[CoversClass(document_review::class)]
#[CoversClass(document_events::class)]
#[CoversClass(document_files::class)]
#[CoversClass(notification_log::class)]
final class document_manager_test extends \advanced_testcase {
    /** @var int Frozen current time. */
    private const NOW = 1750000000;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Non-editing teacher (reviewer). */
    private \stdClass $teacher;

    /** @var \stdClass Required set item with a single name. */
    private \stdClass $firstaid;

    /** @var \stdClass Optional set item with a choice of accepted names. */
    private \stdClass $emt;

    /**
     * Create a course with completion, an activity, a student and a reviewer; freeze the clock.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $this->activity = $generator->create_module('documentcompliance', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiononapproval' => 1,
            'items' => [
                ['name' => 'First aid'],
                ['name' => 'EMT', 'acceptednames' => "EMT-B\nEMT-P", 'required' => 0],
            ],
        ]);
        [$this->firstaid, $this->emt] = array_values(document_set::for_activity((int) $this->activity->id)->items());
        $this->student = $generator->create_and_enrol($this->course, 'student', ['timezone' => 'Europe/London']);
        $this->teacher = $generator->create_and_enrol($this->course, 'teacher');
    }

    /**
     * Manager for an activity.
     *
     * @param \stdClass|null $activity Activity; the default one when null.
     * @return document_manager
     */
    private function manager(?\stdClass $activity = null): document_manager {
        $activity = $activity ?? $this->activity;
        return document_manager::for_cm(get_coursemodule_from_id('documentcompliance', $activity->cmid));
    }

    /**
     * Plugin data generator.
     *
     * @return \mod_documentcompliance_generator
     */
    private function plugin_generator(): \mod_documentcompliance_generator {
        return $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance');
    }

    /**
     * Form data with a file in the current user's draft area.
     *
     * @param array $overrides Values to change.
     * @return \stdClass
     */
    private function form_data(array $overrides = []): \stdClass {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'license.pdf',
        ], 'license');
        return (object) ($overrides + [
            'documentname' => 'First aid',
            'documentid' => 'FA-1',
            'issuedate' => self::NOW - DAYSECS,
            'expirationdate' => self::NOW + YEARSECS,
            'documentfile' => $draftid,
        ]);
    }

    /**
     * Files in a document's file area.
     *
     * @param \stdClass $document Document.
     * @return \stored_file[]
     */
    private function files(\stdClass $document): array {
        return get_file_storage()->get_area_files(
            \context_module::instance($this->activity->cmid)->id,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $document->id,
            'id',
            false
        );
    }

    /**
     * Number of ad-hoc tasks of a class waiting to run.
     *
     * @param string $classname Task class.
     * @return int
     */
    private function queued(string $classname): int {
        return count(\core\task\manager::get_adhoc_tasks($classname));
    }

    /**
     * The user's completion state of the activity.
     *
     * @param int $userid User.
     * @return int
     */
    private function completion_state(int $userid): int {
        $cm = get_fast_modinfo($this->course)->get_cm($this->activity->cmid);
        return (int) (new \completion_info($this->course))->get_data($cm, false, $userid)->completionstate;
    }

    /**
     * A draft is saved with its file and no event or notification.
     */
    public function test_create_draft(): void {
        $this->setUser($this->student);
        $sink = $this->redirectEvents();
        $data = $this->form_data(['documentid' => '']);
        $document = $this->manager()->actions()->create((int) $this->student->id, $this->firstaid, $data, false);
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame(status::DRAFT, $document->status);
        $this->assertNull($document->documentid);
        $this->assertSame(self::NOW, (int) $document->timecreated);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $document->uniqueid);
        $this->assertCount(1, $this->files($document));
        $this->assertSame([], array_filter($events, fn($e) => $e instanceof document_submitted));
        $this->assertSame(0, $this->queued(send_submission_notification::class));
    }

    /**
     * A submission saves the expiry as the end of the day, logs it and queues the reviewers' notification.
     */
    public function test_create_submitted(): void {
        $this->setUser($this->student);
        $sink = $this->redirectEvents();
        $document = $this->manager()->actions()->create((int) $this->student->id, $this->firstaid, $this->form_data(), true);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof document_submitted));
        $sink->close();

        $this->assertSame(status::SUBMITTED, $document->status);
        $this->assertSame(validity::end_of_day(self::NOW + YEARSECS), (int) $document->expirationdate);
        $this->assertCount(1, $events);
        $this->assertSame((int) $document->id, (int) $events[0]->objectid);
        $this->assertSame((int) $this->student->id, (int) $events[0]->relateduserid);
        $this->assertSame(1, $this->queued(send_submission_notification::class));
    }

    /**
     * No reviewer notification is queued when the activity turns them off.
     */
    public function test_create_submitted_without_notification(): void {
        $activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $this->course->id,
            'notifysubmission' => 0,
        ]);
        $this->setUser($this->student);
        $items = document_set::for_activity((int) $activity->id)->items();
        $this->manager($activity)->actions()->create((int) $this->student->id, reset($items), $this->form_data(), true);
        $this->assertSame(0, $this->queued(send_submission_notification::class));
    }

    /**
     * A reviewer's upload for a student is approved by that reviewer and completes the activity.
     */
    public function test_create_approved(): void {
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        $document = $this->manager()->actions()->create_approved(
            (int) $this->student->id,
            $this->firstaid,
            $this->form_data(),
            (int) $this->teacher->id
        );
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof document_approved));
        $sink->close();

        $this->assertSame(status::APPROVED, $document->status);
        $this->assertSame((int) $this->student->id, (int) $document->userid);
        $this->assertSame((int) $this->teacher->id, (int) $document->signoffuserid);
        $this->assertSame(self::NOW, (int) $document->signofftime);
        $this->assertCount(1, $this->files($document));
        $this->assertCount(1, $events);
        $this->assertSame((int) $this->teacher->id, (int) $events[0]->userid);
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state((int) $this->student->id));
    }

    /**
     * Resubmitting a rejected document clears the old decision.
     */
    public function test_update_resubmit_clears_decision(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'itemid' => $this->emt->id,
            'documentname' => 'EMT-B',
            'status' => status::REJECTED,
            'signoffdecision' => 0,
            'signoffcomment' => 'Blurred',
            'signoffuserid' => $this->teacher->id,
            'signofftime' => self::NOW - 10,
        ]);
        $this->setUser($this->student);
        $updated = $this->manager()->actions()->update($document, $this->form_data(['documentname' => 'EMT-P']), true);

        $this->assertSame(status::SUBMITTED, $updated->status);
        $this->assertSame('EMT-P', $updated->documentname);
        $this->assertNull($updated->signoffcomment);
        $this->assertNull($updated->signoffuserid);
        $this->assertCount(1, $this->files($updated));
    }

    /**
     * Saving as a draft keeps the old decision visible.
     */
    public function test_update_draft_keeps_decision(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'status' => status::REJECTED,
            'signoffcomment' => 'Blurred',
        ]);
        $this->setUser($this->student);
        $updated = $this->manager()->actions()->update($document, $this->form_data(['documentfile' => 0]), false);
        $this->assertSame(status::DRAFT, $updated->status);
        $this->assertSame('Blurred', $updated->signoffcomment);
        $this->assertCount(0, $this->files($updated));
    }

    /**
     * A reviewer's correction keeps the status, uses the owner's timezone and is logged.
     */
    public function test_correct(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'status' => status::APPROVED,
        ]);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        $corrected = $this->manager()->review()->correct($document, (object) [
            'documentname' => 'Corrected',
            'documentid' => '',
            'issuedate' => 0,
            'expirationdate' => self::NOW,
        ], (int) $this->teacher->id);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof document_updated));
        $sink->close();

        $this->assertSame(status::APPROVED, $corrected->status);
        $this->assertSame('Corrected', $corrected->documentname);
        $this->assertNull($corrected->documentid);
        $this->assertNull($corrected->issuedate);
        $this->assertSame(validity::end_of_day(self::NOW, $this->student), (int) $corrected->expirationdate);
        $this->assertCount(1, $events);
    }

    /**
     * Approval is recorded as pending and finalized by an ad-hoc task.
     */
    public function test_decide_approve(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
        ]);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        $messages = $this->redirectMessages();
        $decided = $this->manager()->review()->decide($document, true, 'Fine', (int) $this->teacher->id);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof document_approved));
        $sink->close();

        $this->assertSame(status::PENDING_APPROVAL, $decided->status);
        $this->assertSame(1, (int) $decided->signoffdecision);
        $this->assertSame('Fine', $decided->signoffcomment);
        $this->assertCount(1, $events);
        $this->assertSame(0, $messages->count());
        $this->assertSame(1, $this->queued(finalize_approval::class));
    }

    /**
     * Rejection takes effect now and tells the owner.
     */
    public function test_decide_reject(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
        ]);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        $messages = $this->redirectMessages();
        $manager = $this->manager();
        $decided = $manager->review()->decide($document, false, 'Expired license', (int) $this->teacher->id);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof document_rejected));
        $sink->close();

        $this->assertSame(status::REJECTED, $decided->status);
        $this->assertCount(1, $events);
        $this->assertTrue($manager->notifications()->was_sent($decided, 'rejected'));
        $this->assertSame(1, $messages->count());
        $message = $messages->get_messages()[0];
        $this->assertSame((int) $this->student->id, (int) $message->useridto);
        $this->assertSame('signoffdecision', $message->eventtype);
        $this->assertSame(0, $this->queued(finalize_approval::class));
    }

    /**
     * No rejection message is sent when the activity turns them off.
     */
    public function test_decide_reject_silently(): void {
        $activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $this->course->id,
            'notifyrejection' => 0,
        ]);
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $this->student->id,
        ]);
        $messages = $this->redirectMessages();
        $this->manager($activity)->review()->decide($document, false, 'No', (int) $this->teacher->id);
        $this->assertSame(0, $messages->count());
    }

    /**
     * Finalizing approves the document, tells the owner and completes the activity.
     */
    public function test_finalize_approval(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'status' => status::PENDING_APPROVAL,
            'signoffuserid' => $this->teacher->id,
        ]);
        $messages = $this->redirectMessages();
        $manager = $this->manager();
        $approved = $manager->review()->finalize_approval($document);

        $this->assertSame(status::APPROVED, $approved->status);
        $this->assertTrue($manager->notifications()->was_sent($approved, 'approved'));
        $this->assertSame(1, $messages->count());
        $this->assertSame(COMPLETION_COMPLETE, $this->completion_state((int) $this->student->id));
    }

    /**
     * Deleting removes the record, its file and its notifications, and is logged.
     */
    public function test_delete(): void {
        global $DB;
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
        ]);
        $this->plugin_generator()->create_document_file($document);
        $manager = $this->manager();
        $manager->notifications()->record($document, 'submission');

        $sink = $this->redirectEvents();
        $manager->actions()->delete($document, (int) $this->student->id);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof document_deleted));
        $sink->close();

        $this->assertFalse($DB->record_exists(document_manager::TABLE, ['id' => $document->id]));
        $this->assertFalse($DB->record_exists('documentcompliance_notifications', ['documentid' => $document->id]));
        $this->assertCount(0, $this->files($document));
        $this->assertCount(1, $events);
    }

    /**
     * get() refuses documents of other activities.
     */
    public function test_get_other_activity(): void {
        $other = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $this->course->id]);
        $document = $this->plugin_generator()->create_document(
            ['documentcompliance' => $other->id, 'userid' => $this->student->id]
        );
        $this->assertSame((int) $document->id, (int) $this->manager($other)->queries()->get((int) $document->id)->id);
        $this->expectException(\dml_missing_record_exception::class);
        $this->manager()->queries()->get((int) $document->id);
    }

    /**
     * The query helpers.
     */
    public function test_queries(): void {
        $generator = $this->plugin_generator();
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $old = $generator->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'status' => status::EXPIRED,
            'expirationdate' => self::NOW - DAYSECS,
        ]);
        $new = $generator->create_document(['documentcompliance' => $this->activity->id, 'userid' => $this->student->id]);
        $theirs = $generator->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $other->id,
            'status' => status::APPROVED,
        ]);
        $manager = $this->manager();

        $queries = $manager->queries();
        $this->assertSame([(int) $new->id, (int) $old->id], array_keys($queries->get_for_user((int) $this->student->id)));
        $this->assertSame([], $manager->queries()->find([]));
        $this->assertEqualsCanonicalizing(
            [$new->id, $theirs->id],
            array_keys($manager->queries()->find([status::SUBMITTED, status::APPROVED]))
        );
        $this->assertSame([(int) $theirs->id], array_keys($manager->queries()->find([status::APPROVED], (int) $other->id)));
        $this->assertSame([], $manager->queries()->find([status::APPROVED], (int) $this->student->id));

        $this->assertEqualsCanonicalizing([$this->student->id, $other->id], array_keys($queries->owners([$old, $new, $theirs])));
        $this->assertSame([], $manager->queries()->owners([]));

        $this->assertEqualsCanonicalizing([(int) $new->id, (int) $theirs->id], $manager->queries()->latest_ids());
        $this->assertTrue($manager->queries()->is_latest($new));
        $this->assertFalse($manager->queries()->is_latest($old));

        $this->assertFalse($manager->queries()->can_start_new((int) $this->student->id, (int) $this->firstaid->id));
        $this->assertTrue($manager->queries()->can_start_new((int) $this->student->id, (int) $this->emt->id));
        $this->assertTrue($manager->queries()->can_start_new((int) $other->id, (int) $this->firstaid->id));
        $this->assertSame($this->activity->id, $manager->get_activity()->id);
        $this->assertSame(1, document_manager::file_options()['maxfiles']);
    }

    /**
     * A self-certified document can be replaced while it's still valid; a draft replacement then blocks another.
     */
    public function test_can_start_new_when_self_certified(): void {
        global $DB;
        $DB->set_field('documentcompliance', 'requiresignoff', 0, ['id' => $this->activity->id]);
        $base = [
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'itemid' => $this->firstaid->id,
        ];
        $manager = $this->manager();
        $this->plugin_generator()->create_document($base + ['status' => status::SUBMITTED]);
        $this->assertTrue($manager->queries()->can_start_new((int) $this->student->id, (int) $this->firstaid->id));
        $this->plugin_generator()->create_document($base + ['status' => status::DRAFT]);
        $this->assertFalse($manager->queries()->can_start_new((int) $this->student->id, (int) $this->firstaid->id));
    }

    /**
     * Notifications are recorded per document and type.
     */
    public function test_record_notification(): void {
        $document = $this->plugin_generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
        ]);
        $manager = $this->manager();
        $this->assertFalse($manager->notifications()->was_sent($document, 'expiry'));
        $manager->notifications()->record($document, 'expiry');
        $this->assertTrue($manager->notifications()->was_sent($document, 'expiry'));
        $this->assertFalse($manager->notifications()->was_sent($document, 'submission'));
    }

    /**
     * Each set item keeps its own latest document.
     */
    public function test_latest_per_item(): void {
        $generator = $this->plugin_generator();
        $base = ['documentcompliance' => $this->activity->id, 'userid' => $this->student->id];
        $firstaid = $generator->create_document($base + ['itemid' => $this->firstaid->id, 'status' => status::APPROVED]);
        $oldemt = $generator->create_document($base + ['itemid' => $this->emt->id, 'status' => status::REJECTED]);
        $newemt = $generator->create_document($base + ['itemid' => $this->emt->id]);
        $manager = $this->manager();

        // A newer EMT document does not make the First aid one stale.
        $this->assertTrue($manager->queries()->is_latest($firstaid));
        $this->assertFalse($manager->queries()->is_latest($oldemt));
        $this->assertTrue($manager->queries()->is_latest($newemt));
        $progress = $manager->queries()->progress_for_user((int) $this->student->id);
        $this->assertEqualsCanonicalizing([(int) $this->firstaid->id, (int) $this->emt->id], array_keys($progress));
        $this->assertSame($firstaid->id, $progress[$this->firstaid->id]->current->id);
        $this->assertNull($progress[$this->firstaid->id]->inprogress);
        $this->assertNull($progress[$this->emt->id]->current);
        $this->assertSame($newemt->id, $progress[$this->emt->id]->inprogress->id);
        $this->assertSame([], $manager->queries()->progress_for_user((int) $this->teacher->id));

        $this->assertTrue($manager->queries()->can_start_new((int) $this->student->id, (int) $this->firstaid->id));
    }

    /**
     * A renewal in progress sits beside the document that still counts, and takes its place once approved.
     */
    public function test_progress_through_a_renewal(): void {
        global $DB;
        $base = [
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
            'itemid' => $this->firstaid->id,
        ];
        $old = $this->plugin_generator()->create_document(
            $base + ['status' => status::APPROVED, 'expirationdate' => self::NOW + DAYSECS]
        );
        $new = $this->plugin_generator()->create_document($base + ['status' => status::SUBMITTED]);
        $manager = $this->manager();
        $progress = $manager->queries()->progress_for_user((int) $this->student->id)[$this->firstaid->id];
        $this->assertSame([$old->id, $new->id], [$progress->current->id, $progress->inprogress->id]);
        $this->assertSame(document_state::EXPIRING, $manager->queries()->state_of($old));
        $this->assertSame([(int) $old->id], array_keys($manager->queries()->find([document_state::EXPIRING])));

        $DB->set_field(document_manager::TABLE, 'status', status::APPROVED, ['id' => $new->id]);
        $progress = $manager->queries()->progress_for_user((int) $this->student->id)[$this->firstaid->id];
        $this->assertSame($new->id, $progress->current->id);
        $this->assertNull($progress->inprogress);
        $this->assertSame(document_state::REPLACED, $manager->queries()->state_of($old));
        $replaced = $manager->queries()->find([document_state::REPLACED], (int) $this->student->id);
        $this->assertSame([(int) $old->id], array_keys($replaced));
    }

    /**
     * An item with a choice of names takes the chosen one; one with a single name ignores what was sent.
     */
    public function test_create_document_names(): void {
        $this->setUser($this->student);
        $manager = $this->manager();
        $actions = $manager->actions();
        $emt = $actions->create((int) $this->student->id, $this->emt, $this->form_data(['documentname' => ' EMT-P ']), false);
        $this->assertSame('EMT-P', $emt->documentname);
        $this->assertSame((int) $this->emt->id, (int) $emt->itemid);

        $firstaid = $actions->create((int) $this->student->id, $this->firstaid, $this->form_data(['documentname' => 'X']), false);
        $this->assertSame('First aid', $firstaid->documentname);
    }

    /**
     * A name outside the item's accepted names is refused.
     */
    public function test_create_refuses_unlisted_name(): void {
        $this->setUser($this->student);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invaliddocumentname', 'mod_documentcompliance'));
        $data = $this->form_data(['documentname' => 'Paramedic']);
        $this->manager()->actions()->create((int) $this->student->id, $this->emt, $data, true);
    }

    /**
     * An item belonging to another activity is refused, so a document can't be filed against it.
     */
    public function test_create_refuses_other_activity_item(): void {
        $other = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $this->course->id]);
        $items = document_set::for_activity((int) $other->id)->items();
        $this->setUser($this->student);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invaliditem', 'mod_documentcompliance'));
        $this->manager()->actions()->create((int) $this->student->id, reset($items), $this->form_data(), true);
    }
}
