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
 * Tests for expiry warnings, renewal and expiry.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(expiry_processor::class)]
final class expiry_processor_test extends \advanced_testcase {
    /** @var int Frozen current time. */
    private const NOW = 1750000000;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /**
     * Create a course and a student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * An activity with a 30-day renewal window, and its processor.
     *
     * @param array $settings Activity settings.
     * @return array [processor, activity, manager]
     */
    private function processor(array $settings = []): array {
        $activity = $this->getDataGenerator()->create_module('documentcompliance', $settings + [
            'course' => $this->course->id,
            'notifyexpirytime' => 30 * DAYSECS,
        ]);
        $manager = document_manager::for_cm(get_coursemodule_from_id('documentcompliance', $activity->cmid));
        return [new expiry_processor($manager, new course_completion_reset((int) $this->course->id)), $activity, $manager];
    }

    /**
     * An approved document expiring at a given time.
     *
     * @param \stdClass $activity Activity.
     * @param int|null $expiry Expiration date.
     * @return \stdClass
     */
    private function approved(\stdClass $activity, ?int $expiry): \stdClass {
        return $this->document($activity, ['status' => status::APPROVED, 'expirationdate' => $expiry]);
    }

    /**
     * One of the student's documents.
     *
     * @param \stdClass $activity Activity.
     * @param array $fields Document fields.
     * @return \stdClass
     */
    private function document(\stdClass $activity, array $fields): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document($fields + [
            'documentcompliance' => $activity->id,
            'userid' => $this->student->id,
        ]);
    }

    /**
     * A document's current status.
     *
     * @param \stdClass $document Document.
     * @return string
     */
    private function status_of(\stdClass $document): string {
        global $DB;
        return $DB->get_field(document_manager::TABLE, 'status', ['id' => $document->id]);
    }

    /**
     * Owners are warned once when the window opens; documents outside it are left alone.
     */
    public function test_warns_once(): void {
        [$processor, $activity, $manager] = $this->processor();
        $soon = $this->approved($activity, self::NOW + 10 * DAYSECS);
        // Other students' documents, so that they don't count as replacements of the first.
        $others = [];
        foreach ([self::NOW + 60 * DAYSECS, null] as $expiry) {
            $others[] = $this->document($activity, [
                'userid' => $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id,
                'status' => status::APPROVED,
                'expirationdate' => $expiry,
            ]);
        }
        [$later, $undated] = $others;
        $sink = $this->redirectMessages();

        $this->assertSame(1, $processor->process(self::NOW));
        $this->assertSame(1, $processor->process(self::NOW));
        $this->assertSame(1, $sink->count());
        $this->assertTrue($manager->notifications()->was_sent($soon, expiry_processor::NOTIFICATION_TYPE));
        $this->assertFalse($manager->notifications()->was_sent($later, expiry_processor::NOTIFICATION_TYPE));
        foreach ([$soon, $later, $undated] as $document) {
            $this->assertSame(status::APPROVED, $this->status_of($document));
        }
    }

    /**
     * No warning when the activity turns them off.
     */
    public function test_no_warning_when_off(): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => 0]);
        $this->approved($activity, self::NOW + DAYSECS);
        $sink = $this->redirectMessages();
        $this->assertSame(1, $processor->process(self::NOW));
        $this->assertSame(0, $sink->count());
    }

    /**
     * A warning that can't be sent isn't recorded, so the next run tries again.
     */
    public function test_failed_warning_is_retried(): void {
        [$processor, $activity, $manager] = $this->processor();
        $document = $this->approved($activity, self::NOW + DAYSECS);
        set_config('mod_documentcompliance_expirynotification_disable', 1, 'message');
        $processor->process(self::NOW);
        $this->assertDebuggingCalled();
        $this->assertFalse($manager->notifications()->was_sent($document, expiry_processor::NOTIFICATION_TYPE));
    }

    /**
     * The owner gets one warning, then one message once the document has expired.
     */
    public function test_warning_then_expired_message(): void {
        [$processor, $activity, $manager] = $this->processor();
        $expiry = self::NOW + 10 * DAYSECS;
        $document = $this->approved($activity, $expiry);
        $sink = $this->redirectMessages();
        foreach ([self::NOW, $expiry, $expiry + 1, $expiry + DAYSECS] as $now) {
            $processor->process($now);
        }
        $this->assertSame(['expirynotification', 'expirednotification'], array_column($sink->get_messages(), 'eventtype'));
        $this->assertTrue($manager->notifications()->was_sent($document, expiry_processor::EXPIRED_TYPE));
    }

    /**
     * The two messages have separate switches, and a document that is already past its date gets no late warning.
     *
     * @param int $expiring The activity's notifyexpiry setting.
     * @param int $expired The activity's notifyexpired setting.
     * @param string[] $messages Messages expected for a document that has just expired.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([1, 1, ['expirednotification']])]
    #[\PHPUnit\Framework\Attributes\TestWith([0, 1, ['expirednotification']])]
    #[\PHPUnit\Framework\Attributes\TestWith([1, 0, []])]
    public function test_expired_switch(int $expiring, int $expired, array $messages): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => $expiring, 'notifyexpired' => $expired]);
        $document = $this->approved($activity, self::NOW - 1);
        $sink = $this->redirectMessages();
        $processor->process(self::NOW);
        $this->assertSame($messages, array_column($sink->get_messages(), 'eventtype'));
        $this->assertSame(status::EXPIRED, $this->status_of($document));
    }

    /**
     * When several copies run out, the owner is told once, after the last valid one.
     */
    public function test_expired_message_waits_for_last_copy(): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => 0]);
        $this->approved($activity, self::NOW + 20 * DAYSECS);
        $this->approved($activity, self::NOW - 1);
        $sink = $this->redirectMessages();
        $processor->process(self::NOW);
        $this->assertSame(0, $sink->count());
        $processor->process(self::NOW + 21 * DAYSECS);
        $this->assertSame(1, $sink->count());
    }

    /**
     * An expired message that can't be sent doesn't stop the document from expiring.
     */
    public function test_failed_expired_message(): void {
        [$processor, $activity, $manager] = $this->processor();
        $document = $this->approved($activity, self::NOW - 1);
        set_config('mod_documentcompliance_expirednotification_disable', 1, 'message');
        $processor->process(self::NOW);
        $this->assertDebuggingCalled();
        $this->assertSame(status::EXPIRED, $this->status_of($document));
        $this->assertFalse($manager->notifications()->was_sent($document, expiry_processor::EXPIRED_TYPE));
    }

    /**
     * The expired message mentions the course reset only when one happened.
     */
    public function test_expired_message_mentions_reset(): void {
        $notice = get_string('expiredresetnotice', 'mod_documentcompliance');
        foreach ([1, 0] as $renew) {
            [$processor, $activity] = $this->processor(['coursecompleterenew' => $renew]);
            $this->approved($activity, self::NOW - 1);
            $sink = $this->redirectMessages();
            $processor->process(self::NOW);
            $this->assertSame((bool) $renew, str_contains($sink->get_messages()[0]->fullmessage, $notice));
            $sink->close();
        }
    }

    /**
     * Documents past their expiration date are marked expired.
     */
    public function test_marks_expired(): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => 0]);
        $past = $this->approved($activity, self::NOW - 1);
        $future = $this->approved($activity, self::NOW + 60 * DAYSECS);
        $processor->process(self::NOW);
        $this->assertSame(status::EXPIRED, $this->status_of($past));
        $this->assertSame(status::APPROVED, $this->status_of($future));
    }

    /**
     * Record that the student completed the course.
     */
    private function complete_course(): void {
        global $DB;
        $DB->insert_record('course_completions', (object) [
            'userid' => $this->student->id,
            'course' => $this->course->id,
            'timecompleted' => self::NOW - DAYSECS,
        ]);
    }

    /**
     * Whether the student's course completion is still recorded.
     *
     * @return bool
     */
    private function course_completed(): bool {
        global $DB;
        return $DB->record_exists('course_completions', ['userid' => $this->student->id, 'course' => $this->course->id]);
    }

    /**
     * Inside the warning period the document stays valid and the course complete; the reset comes once it expires.
     */
    public function test_reset_waits_for_expiration_date(): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => 0, 'coursecompleterenew' => 1]);
        $expiry = self::NOW + 10 * DAYSECS;
        $document = $this->approved($activity, $expiry);
        $this->complete_course();

        $processor->process(self::NOW);
        $processor->process($expiry);
        $this->assertSame(status::APPROVED, $this->status_of($document));
        $this->assertTrue($this->course_completed());

        $processor->process($expiry + 1);
        $this->assertSame(status::EXPIRED, $this->status_of($document));
        $this->assertFalse($this->course_completed());
    }

    /**
     * A document the student already replaced expires quietly: no warning and no reset.
     */
    public function test_replaced_document_is_ignored(): void {
        [$processor, $activity] = $this->processor(['coursecompleterenew' => 1]);
        $expiry = self::NOW + 10 * DAYSECS;
        $old = $this->approved($activity, $expiry);
        $new = $this->approved($activity, self::NOW + YEARSECS);
        $this->complete_course();
        $sink = $this->redirectMessages();

        $processor->process(self::NOW);
        $processor->process($expiry + 1);

        $this->assertSame(0, $sink->count());
        $this->assertSame(status::EXPIRED, $this->status_of($old));
        $this->assertSame(status::APPROVED, $this->status_of($new));
        $this->assertTrue($this->course_completed());
    }

    /**
     * A replacement nobody has approved yet doesn't prevent the warning or the reset.
     */
    public function test_unapproved_replacement_does_not_count(): void {
        [$processor, $activity] = $this->processor(['coursecompleterenew' => 1]);
        $this->approved($activity, self::NOW - 1);
        $this->document($activity, ['status' => status::SUBMITTED]);
        $this->complete_course();
        $sink = $this->redirectMessages();

        $processor->process(self::NOW);

        $this->assertSame(1, $sink->count());
        $this->assertFalse($this->course_completed());
    }

    /**
     * If the newer document runs out first, the older one still covers the student, until it expires too.
     */
    public function test_older_document_outlives_newer(): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => 0, 'coursecompleterenew' => 1]);
        $this->approved($activity, self::NOW + 20 * DAYSECS);
        $this->approved($activity, self::NOW - 1);
        $this->complete_course();

        $processor->process(self::NOW);
        $this->assertTrue($this->course_completed());
        $processor->process(self::NOW + 21 * DAYSECS);
        $this->assertFalse($this->course_completed());
    }

    /**
     * Two documents for an item that expire in the same run leave the student uncovered.
     */
    public function test_both_documents_expire_together(): void {
        [$processor, $activity] = $this->processor(['notifyexpiry' => 0, 'coursecompleterenew' => 1]);
        $this->approved($activity, self::NOW - 2);
        $this->approved($activity, self::NOW - 1);
        $this->complete_course();
        $processor->process(self::NOW);
        $this->assertFalse($this->course_completed());
    }

    /**
     * A replaced document that expires doesn't reset the course, even if another item is missing.
     */
    public function test_replaced_document_with_another_item_missing(): void {
        [$processor, $activity] = $this->processor([
            'notifyexpiry' => 0,
            'coursecompleterenew' => 1,
            'items' => [['name' => 'EMT'], ['name' => 'CPR']],
        ]);
        $this->approved($activity, self::NOW - 1);
        $this->approved($activity, self::NOW + YEARSECS);
        $this->complete_course();
        $processor->process(self::NOW);
        $this->assertTrue($this->course_completed());
    }

    /**
     * Expiry makes the activity incomplete even when the course isn't reset.
     */
    public function test_expiry_updates_activity_completion(): void {
        global $DB;
        [$processor, $activity, $manager] = $this->processor([
            'coursecompleterenew' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiononapproval' => 1,
        ]);
        $this->approved($activity, self::NOW - 1);
        $manager->refresh_completion((int) $this->student->id);
        $this->complete_course();
        $where = ['userid' => $this->student->id, 'coursemoduleid' => $activity->cmid];
        $this->assertEquals(COMPLETION_COMPLETE, $DB->get_field('course_modules_completion', 'completionstate', $where));
        $this->redirectMessages();

        $processor->process(self::NOW);

        $this->assertEquals(COMPLETION_INCOMPLETE, $DB->get_field('course_modules_completion', 'completionstate', $where));
        $this->assertTrue($this->course_completed());
    }

    /**
     * Submitted documents are warned about and expire only when the activity doesn't need sign-off.
     *
     * @param int $requiresignoff Activity's requiresignoff setting.
     * @param int $messages Warnings expected.
     * @param string $status Status expected after the expiration date.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('self_certified_provider')]
    public function test_self_certified(int $requiresignoff, int $messages, string $status): void {
        [$processor, $activity] = $this->processor(['requiresignoff' => $requiresignoff, 'coursecompleterenew' => 1]);
        $expiry = self::NOW + 10 * DAYSECS;
        $document = $this->document($activity, ['status' => status::SUBMITTED, 'expirationdate' => $expiry]);
        $this->complete_course();
        $sink = $this->redirectMessages();

        $processor->process(self::NOW);
        $this->assertSame($messages, $sink->count());
        $this->assertSame(status::SUBMITTED, $this->status_of($document));

        $processor->process($expiry + 1);
        $this->assertSame($status, $this->status_of($document));
        $this->assertSame($status !== status::EXPIRED, $this->course_completed());
    }

    /**
     * Cases for test_self_certified().
     *
     * @return array
     */
    public static function self_certified_provider(): array {
        return [
            'self-certified' => [0, 1, status::EXPIRED],
            'waiting for review' => [1, 0, status::SUBMITTED],
        ];
    }

    /**
     * With a lead time, the course is reset that long before the expiration date, once, while the document stays valid.
     */
    public function test_early_reset(): void {
        [$processor, $activity] = $this->processor([
            'notifyexpiry' => 0,
            'coursecompleterenew' => 1,
            'coursecompleterenewtime' => 60 * DAYSECS,
        ]);
        $expiry = self::NOW + 90 * DAYSECS;
        $document = $this->approved($activity, $expiry);
        $this->complete_course();

        $processor->process(self::NOW);
        $this->assertTrue($this->course_completed());

        // Due 60 days ahead, which is further than the 30-day warning period.
        $processor->process($expiry - 60 * DAYSECS);
        $this->assertFalse($this->course_completed());
        $this->assertSame(status::APPROVED, $this->status_of($document));

        // The student completes the course again; neither later runs nor the expiry reset it a second time.
        $this->complete_course();
        $processor->process($expiry - DAYSECS);
        $processor->process($expiry + 1);
        $this->assertSame(status::EXPIRED, $this->status_of($document));
        $this->assertTrue($this->course_completed());
    }

    /**
     * An early reset waits until it is due, and skips a document already replaced by an accepted one.
     */
    public function test_early_reset_waits_and_skips_replaced(): void {
        [$processor, $activity] = $this->processor(['coursecompleterenew' => 1, 'coursecompleterenewtime' => 10 * DAYSECS]);
        $expiry = self::NOW + 20 * DAYSECS;
        $this->approved($activity, $expiry);
        $this->complete_course();

        $processor->process($expiry - 10 * DAYSECS - 1);
        $this->assertTrue($this->course_completed());

        $this->approved($activity, self::NOW + YEARSECS);
        $processor->process($expiry - DAYSECS);
        $processor->process($expiry + 1);
        $this->assertTrue($this->course_completed());
    }

    /**
     * An early reset needs the course reset to be on.
     */
    public function test_early_reset_needs_reset_on(): void {
        [$processor, $activity] = $this->processor(['coursecompleterenew' => 0, 'coursecompleterenewtime' => 10 * DAYSECS]);
        $expiry = self::NOW + 5 * DAYSECS;
        $this->approved($activity, $expiry);
        $this->complete_course();

        $processor->process(self::NOW);
        $processor->process($expiry + 1);
        $this->assertTrue($this->course_completed());
    }

    /**
     * The warning gives the date of an early reset, or says it has happened when it came first.
     */
    public function test_warning_mentions_early_reset(): void {
        [$processor, $activity] = $this->processor(['coursecompleterenew' => 1, 'coursecompleterenewtime' => 10 * DAYSECS]);
        $later = $this->approved($activity, self::NOW + 20 * DAYSECS);
        $sink = $this->redirectMessages();
        $processor->process(self::NOW);
        $date = userdate(self::NOW + 10 * DAYSECS, get_string('strftimedate', 'langconfig'));
        $early = get_string('expiryresetearlynotice', 'mod_documentcompliance', $date);
        $this->assertStringContainsString($early, $sink->get_messages()[0]->fullmessage);
        $sink->close();

        // Another student's document, due for its reset already when the warning goes out.
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->approved($activity, self::NOW + 5 * DAYSECS);
        $this->complete_course();
        $sink = $this->redirectMessages();
        $processor->process(self::NOW);
        $this->assertFalse($this->course_completed());
        $this->assertCount(1, $sink->get_messages());
        $done = get_string('expiredresetnotice', 'mod_documentcompliance');
        $this->assertStringContainsString($done, $sink->get_messages()[0]->fullmessage);
        $this->assertNotEquals($later->userid, $sink->get_messages()[0]->useridto);
    }

    /**
     * The warning mentions the course reset only when one will follow.
     */
    public function test_warning_mentions_reset(): void {
        $notice = get_string('expiryresetnotice', 'mod_documentcompliance');
        foreach ([1, 0] as $renew) {
            [$processor, $activity] = $this->processor(['coursecompleterenew' => $renew]);
            $this->approved($activity, self::NOW + DAYSECS);
            $sink = $this->redirectMessages();
            $processor->process(self::NOW);
            $this->assertSame((bool) $renew, str_contains($sink->get_messages()[0]->fullmessage, $notice));
            $sink->close();
        }
    }

    /**
     * An optional document expires on its date without resetting course completion.
     */
    public function test_renewal_of_optional_item_keeps_completion(): void {
        global $DB;
        [$processor, $activity] = $this->processor([
            'notifyexpiry' => 0,
            'coursecompleterenew' => 1,
            'items' => [['name' => 'EMT'], ['name' => 'Fitness', 'required' => 0]],
        ]);
        $optional = array_values(document_set::for_activity((int) $activity->id)->items())[1];
        $document = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $this->student->id,
            'itemid' => $optional->id,
            'status' => status::APPROVED,
            'expirationdate' => self::NOW + 10 * DAYSECS,
        ]);
        $DB->insert_record('course_completions', (object) [
            'userid' => $this->student->id,
            'course' => $this->course->id,
            'timecompleted' => self::NOW - DAYSECS,
        ]);

        $processor->process(self::NOW);

        $this->assertSame(status::APPROVED, $this->status_of($document));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $this->student->id]));

        $processor->process(self::NOW + 11 * DAYSECS);
        $this->assertSame(status::EXPIRED, $this->status_of($document));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $this->student->id]));
    }
}
