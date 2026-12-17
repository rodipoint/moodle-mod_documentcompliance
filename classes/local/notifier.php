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

/**
 * Sends this plugin's notifications.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use core\message\message;
use moodle_url;
use stdClass;

/**
 * Builds and sends the messages for one activity: submissions to reviewers,
 * decisions, and expiring and expired documents to their owners.
 *
 * Messages come from the support user (so mail servers accept them) with replies going
 * to the person who acted. A failure to send is reported with debugging() and a
 * notification_failed event, and never stops the action that caused it.
 *
 * @package    mod_documentcompliance
 */
class notifier {
    /**
     * Constructor.
     *
     * @param stdClass $documentcompliance Activity record, holding the message templates.
     * @param stdClass $course Course record.
     * @param \cm_info|stdClass $cm Course module.
     */
    public function __construct(
        /** @var stdClass Activity record. */
        private readonly stdClass $documentcompliance,
        /** @var stdClass Course record. */
        private readonly stdClass $course,
        /** @var \cm_info|stdClass Course module. */
        private readonly \cm_info|stdClass $cm,
    ) {
    }

    /**
     * Tell a reviewer that a document was submitted.
     *
     * @param stdClass $document Document record.
     * @param stdClass $reviewer User to notify.
     * @return bool Whether the message was sent.
     */
    public function submission(stdClass $document, stdClass $reviewer): bool {
        $owner = \core_user::get_user($document->userid, '*', MUST_EXIST);
        $tokens = message_template::tokens($reviewer, $this->course, $document, $this->cm->id);
        $subject = message_template::render(
            $this->documentcompliance->notifysubmissionsubject ?? '',
            get_string('default_notifysubmissionsubject', 'mod_documentcompliance'),
            $tokens
        );
        $body = message_template::render(
            $this->documentcompliance->notifysubmissionmsg ?? '',
            get_string('default_notifysubmissionmsg', 'mod_documentcompliance'),
            $tokens
        );
        $url = new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $document->id]);
        return $this->send('submission', $reviewer, $subject, $body, $url, $owner, $document);
    }

    /**
     * Tell a document's owner that it was approved or rejected.
     *
     * @param stdClass $document Document record, with the decision recorded on it.
     * @param bool $approved Whether it was approved.
     * @return bool Whether the message was sent.
     */
    public function decision(stdClass $document, bool $approved): bool {
        $owner = \core_user::get_user($document->userid, '*', MUST_EXIST);
        $reviewer = !empty($document->signoffuserid) ? \core_user::get_user($document->signoffuserid) : null;
        $tokens = message_template::tokens($owner, $this->course, $document, $this->cm->id, [
            '{signoff_comment}' => (string) ($document->signoffcomment ?? ''),
            '{signoff_reviewer}' => $reviewer ? fullname($reviewer) : '',
        ]);
        $kind = $approved ? 'approved' : 'rejected';
        $subject = message_template::render(
            $this->documentcompliance->{'notify' . $kind . 'subject'} ?? '',
            get_string('default_notify' . $kind . 'subject', 'mod_documentcompliance'),
            $tokens
        );
        $fallback = $approved
            ? get_string('approvedmessage', 'mod_documentcompliance')
            : get_string('rejectedmessage', 'mod_documentcompliance', (object) [
                'name' => $document->documentname,
                'comment' => (string) ($document->signoffcomment ?? ''),
            ]);
        $body = message_template::render($this->documentcompliance->{'notify' . $kind . 'msg'} ?? '', $fallback, $tokens);
        $url = new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $document->id]);
        return $this->send('signoffdecision', $owner, $subject, $body, $url, $reviewer, $document);
    }

    /**
     * Warn a document's owner that it expires soon.
     *
     * If its expiry resets the owner's course completion ({@see course_completion_reset::applies()}),
     * the message says so, whatever the teacher's template contains: when the reset will happen, or that it
     * already has when the activity resets ahead of the warning.
     *
     * @param stdClass $document Document record, with itemrequired (the required flag of its set item)
     *     and wasreset (whether it has reset the owner's course completion already).
     * @param int $now Current time.
     * @return bool Whether the message was sent.
     */
    public function expiry(stdClass $document, int $now): bool {
        $activity = $this->documentcompliance;
        if (!course_completion_reset::applies($activity, $document)) {
            return $this->expiration_message('expiry', $document, $now, null);
        }
        if (!empty($document->wasreset)) {
            return $this->expiration_message('expiry', $document, $now, 'expiredresetnotice');
        }
        if (course_completion_reset::is_early($activity)) {
            $date = userdate(course_completion_reset::due_time($activity, $document), get_string('strftimedate', 'langconfig'));
            return $this->expiration_message('expiry', $document, $now, 'expiryresetearlynotice', $date);
        }
        return $this->expiration_message('expiry', $document, $now, 'expiryresetnotice');
    }

    /**
     * Tell a document's owner that it has expired, leaving them without a valid document for its item.
     *
     * Their course completion was then reset if {@see course_completion_reset::applies()}, and the message
     * says so, whatever the teacher's template contains.
     *
     * @param stdClass $document Document record, with itemrequired (the required flag of its set item).
     * @param int $now Current time.
     * @return bool Whether the message was sent.
     */
    public function expired(stdClass $document, int $now): bool {
        $notice = course_completion_reset::applies($this->documentcompliance, $document) ? 'expiredresetnotice' : null;
        return $this->expiration_message('expired', $document, $now, $notice);
    }

    /**
     * Send a document's owner one of the messages about its expiration date.
     *
     * @param string $kind 'expiry' (expires soon) or 'expired'; names the templates and the message provider.
     * @param stdClass $document Document record.
     * @param int $now Current time.
     * @param string|null $notice Language string to add after the message, if any.
     * @param string|null $noticea Value for the notice's {$a} placeholder.
     * @return bool Whether the message was sent.
     */
    private function expiration_message(
        string $kind,
        stdClass $document,
        int $now,
        ?string $notice,
        ?string $noticea = null
    ): bool {
        $owner = \core_user::get_user($document->userid, '*', MUST_EXIST);
        $timeleft = max(0, (int) $document->expirationdate - $now);
        $days = (int) ceil($timeleft / DAYSECS);
        $tokens = message_template::tokens($owner, $this->course, $document, $this->cm->id, [
            '{days_until_expiry}' => (string) $days,
            '{time_until_expiry}' => format_time($timeleft),
        ]);
        $subject = message_template::render(
            $this->documentcompliance->{'notify' . $kind . 'subject'} ?? '',
            get_string('default_notify' . $kind . 'subject', 'mod_documentcompliance'),
            $tokens
        );
        $body = message_template::render(
            $this->documentcompliance->{'notify' . $kind . 'msg'} ?? '',
            get_string('default_notify' . $kind . 'msg', 'mod_documentcompliance'),
            $tokens
        );
        if ($notice !== null) {
            $body .= "\n\n" . get_string($notice, 'mod_documentcompliance', $noticea);
        }
        $url = new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $document->id]);
        return $this->send($kind . 'notification', $owner, $subject, $body, $url, null, $document);
    }

    /**
     * Send one message.
     *
     * @param string $provider Message provider name from db/messages.php.
     * @param stdClass $to Recipient.
     * @param string $subject Subject line.
     * @param string $body Plain-text body.
     * @param moodle_url $url Page the message is about.
     * @param stdClass|null $replyto User that replies should go to.
     * @param stdClass $document Document the message is about (for failure reporting).
     * @return bool Whether the message was sent.
     */
    private function send(
        string $provider,
        stdClass $to,
        string $subject,
        string $body,
        moodle_url $url,
        ?stdClass $replyto,
        stdClass $document
    ): bool {
        $linktext = get_string('viewdocument', 'mod_documentcompliance');

        $message = new message();
        $message->component = 'mod_documentcompliance';
        $message->name = $provider;
        $message->userfrom = \core_user::get_support_user();
        $message->userto = $to;
        if ($replyto && !empty($replyto->email)) {
            $message->replyto = $replyto->email;
            $message->replytoname = fullname($replyto);
        }
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = message_template::html($body, $url, $linktext);
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $linktext;
        $message->courseid = $this->course->id;

        try {
            if (message_send($message)) {
                return true;
            }
            $error = get_string('messagenotsent', 'mod_documentcompliance');
        } catch (\moodle_exception $e) {
            $error = $e->getMessage();
        }
        debugging('mod_documentcompliance: could not send ' . $provider . ' message for document ' . $document->id
            . ': ' . $error, DEBUG_DEVELOPER);
        \mod_documentcompliance\event\notification_failed::create([
            'objectid' => $document->id,
            'context' => \context_module::instance($this->cm->id),
            'relateduserid' => $to->id,
            'other' => ['provider' => $provider],
        ])->trigger();
        return false;
    }
}
