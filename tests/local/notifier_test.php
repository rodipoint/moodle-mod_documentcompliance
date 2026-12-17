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

use mod_documentcompliance\event\notification_failed;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for sending the plugin's messages.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(notifier::class)]
final class notifier_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Reviewer. */
    private \stdClass $teacher;

    /**
     * Create a course with a student and a reviewer.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => 'Ann']);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher', ['email' => 'tom@example.com']);
    }

    /**
     * An activity, its notifier and one of the student's documents.
     *
     * @param array $settings Activity settings.
     * @param array $document Document fields.
     * @return array [notifier, document, activity]
     */
    private function fixture(array $settings = [], array $document = []): array {
        $activity = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $this->course->id] + $settings);
        $doc = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document($document + [
            'documentcompliance' => $activity->id,
            'userid' => $this->student->id,
            'documentname' => 'CPR',
        ]);
        $cm = get_coursemodule_from_id('documentcompliance', $activity->cmid);
        return [new notifier($activity, $this->course, $cm), $doc, $activity];
    }

    /**
     * The expiry warning ends with what will happen to the course: nothing, a reset on the expiration date,
     * a reset on an earlier date, or a reset that has already happened.
     */
    public function test_expiry_reset_notices(): void {
        $now = 1800000000;
        $expiry = $now + 20 * DAYSECS;
        $cases = [
            [['coursecompleterenew' => 0], 1, null],
            [['coursecompleterenew' => 1], 0, null],
            [['coursecompleterenew' => 1], 1, get_string('expiryresetnotice', 'mod_documentcompliance')],
            [['coursecompleterenew' => 1, 'coursecompleterenewtime' => 5 * DAYSECS], 1, get_string(
                'expiryresetearlynotice',
                'mod_documentcompliance',
                userdate($expiry - 5 * DAYSECS, get_string('strftimedate', 'langconfig'))
            )],
        ];
        $notices = [get_string('expiryresetnotice', 'mod_documentcompliance'),
            get_string('expiredresetnotice', 'mod_documentcompliance')];
        foreach ($cases as [$settings, $required, $notice]) {
            [$notifier, $document] = $this->fixture($settings, ['expirationdate' => $expiry]);
            $document->itemrequired = $required;
            $sink = $this->redirectMessages();
            $notifier->expiry($document, $now);
            $body = $sink->get_messages()[0]->fullmessage;
            $sink->close();
            if ($notice === null) {
                foreach ($notices as $unwanted) {
                    $this->assertStringNotContainsString($unwanted, $body);
                }
            } else {
                $this->assertStringContainsString($notice, $body);
            }
        }

        // Once an early reset has happened, the warning says so.
        [$notifier, $document] = $this->fixture(['coursecompleterenew' => 1, 'coursecompleterenewtime' => 30 * DAYSECS], [
            'expirationdate' => $expiry,
        ]);
        $document->itemrequired = 1;
        $document->wasreset = 1;
        $sink = $this->redirectMessages();
        $notifier->expiry($document, $now);
        $this->assertStringContainsString($notices[1], $sink->get_messages()[0]->fullmessage);
    }

    /**
     * Reviewers get the submission message with the activity's template.
     */
    public function test_submission(): void {
        [$notifier, $document] = $this->fixture([
            'notifysubmissionsubject' => 'New: {document_name}',
            'notifysubmissionmsg' => '{student_fullname} sent {document_name}',
        ]);
        $sink = $this->redirectMessages();
        $this->assertTrue($notifier->submission($document, $this->teacher));
        $messages = $sink->get_messages();

        $this->assertCount(1, $messages);
        $this->assertSame('New: CPR', $messages[0]->subject);
        $this->assertSame(fullname($this->student) . ' sent CPR', $messages[0]->fullmessage);
        $this->assertSame((int) $this->teacher->id, (int) $messages[0]->useridto);
        $this->assertSame('submission', $messages[0]->eventtype);
        $this->assertStringContainsString('view_document.php?id=' . $document->id, $messages[0]->fullmessagehtml);
    }

    /**
     * Empty templates fall back to the default strings.
     */
    public function test_submission_default_text(): void {
        [$notifier, $document] = $this->fixture();
        $sink = $this->redirectMessages();
        $notifier->submission($document, $this->teacher);
        $message = $sink->get_messages()[0];
        $this->assertNotSame('', $message->subject);
        $this->assertStringNotContainsString('{', $message->subject);
    }

    /**
     * Decisions go to the owner, include the reviewer's comment and reply to the reviewer.
     */
    public function test_decision(): void {
        [$notifier, $document] = $this->fixture(
            ['notifyrejectedmsg' => 'Rejected: {signoff_comment} by {signoff_reviewer}'],
            ['signoffuserid' => $this->teacher->id, 'signoffcomment' => 'Blurred', 'status' => status::REJECTED]
        );
        $sink = $this->redirectMessages();
        $this->assertTrue($notifier->decision($document, false));
        $this->assertTrue($notifier->decision($document, true));
        $messages = $sink->get_messages();

        $this->assertCount(2, $messages);
        $this->assertSame((int) $this->student->id, (int) $messages[0]->useridto);
        $this->assertSame('signoffdecision', $messages[0]->eventtype);
        $this->assertSame('Rejected: Blurred by ' . fullname($this->teacher), $messages[0]->fullmessage);
        $this->assertSame(get_string('approvedmessage', 'mod_documentcompliance'), $messages[1]->fullmessage);
    }

    /**
     * Without a template the rejection message names the document and the comment.
     */
    public function test_decision_default_rejection(): void {
        [$notifier, $document] = $this->fixture([], ['signoffcomment' => 'Blurred']);
        $sink = $this->redirectMessages();
        $notifier->decision($document, false);
        $text = $sink->get_messages()[0]->fullmessage;
        $this->assertStringContainsString('CPR', $text);
        $this->assertStringContainsString('Blurred', $text);
    }

    /**
     * The expiry warning counts the days left, rounding up, and never goes below zero.
     */
    public function test_expiry(): void {
        $now = 1750000000;
        [$notifier, $document] = $this->fixture(
            ['notifyexpirysubject' => '{days_until_expiry} days', 'notifyexpirymsg' => 'Expires in {time_until_expiry}'],
            ['expirationdate' => $now + 2 * DAYSECS + 60]
        );
        $sink = $this->redirectMessages();
        $notifier->expiry($document, $now);
        $document->expirationdate = $now - DAYSECS;
        $notifier->expiry($document, $now);
        $messages = $sink->get_messages();

        $this->assertSame('3 days', $messages[0]->subject);
        $this->assertSame('expirynotification', $messages[0]->eventtype);
        $this->assertSame('0 days', $messages[1]->subject);
    }

    /**
     * The expired message has its own template and provider, and mentions a course reset only when there was one.
     */
    public function test_expired(): void {
        $now = 1750000000;
        [$notifier, $document] = $this->fixture(
            [
                'notifyexpiredsubject' => 'Gone: {document_name}',
                'notifyexpiredmsg' => 'Renew {document_name} now',
                'coursecompleterenew' => 1,
            ],
            ['expirationdate' => $now - DAYSECS]
        );
        $sink = $this->redirectMessages();
        $document->itemrequired = 0;
        $this->assertTrue($notifier->expired($document, $now));
        $document->itemrequired = 1;
        $this->assertTrue($notifier->expired($document, $now));
        [$plain, $reset] = $sink->get_messages();

        $this->assertSame('Gone: CPR', $plain->subject);
        $this->assertSame('Renew CPR now', $plain->fullmessage);
        $this->assertSame('expirednotification', $plain->eventtype);
        $this->assertStringContainsString(get_string('expiredresetnotice', 'mod_documentcompliance'), $reset->fullmessage);
    }

    /**
     * Without a custom template, the expired message uses the default wording.
     */
    public function test_expired_default_text(): void {
        [$notifier, $document] = $this->fixture([], ['expirationdate' => 1750000000 - DAYSECS]);
        $sink = $this->redirectMessages();
        $notifier->expired($document, 1750000000);
        $message = $sink->get_messages()[0];
        $this->assertStringStartsWith('EXPIRED: ', $message->subject);
        $this->assertStringContainsString('is no longer valid', $message->fullmessage);
        $this->assertStringNotContainsString('{', $message->subject . $message->fullmessage);
    }

    /**
     * A message that can't be sent is reported, not thrown.
     */
    public function test_send_failure(): void {
        [$notifier, $document] = $this->fixture();
        set_config('mod_documentcompliance_signoffdecision_disable', 1, 'message');
        $events = $this->redirectEvents();

        $this->assertFalse($notifier->decision($document, true));
        $this->assertDebuggingCalled();
        $failed = array_values(array_filter($events->get_events(), fn($e) => $e instanceof notification_failed));
        $this->assertCount(1, $failed);
        $this->assertSame((int) $document->id, (int) $failed[0]->objectid);
        $this->assertSame((int) $this->student->id, (int) $failed[0]->relateduserid);
        $this->assertSame('signoffdecision', $failed[0]->other['provider']);
        $this->assertStringContainsString('signoffdecision', $failed[0]->get_description());
        $this->assertStringContainsString('/mod/documentcompliance/view.php', $failed[0]->get_url()->out(false));
    }
}
