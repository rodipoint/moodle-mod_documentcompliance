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
 * Reviewers' decisions and corrections.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use mod_documentcompliance\task\finalize_approval;
use stdClass;

/**
 * Reviewers' decisions on documents, and their corrections to a document's details.
 *
 * @package    mod_documentcompliance
 */
class document_review {
    /** @var document_events Triggers the document events. */
    private readonly document_events $events;

    /**
     * Constructor.
     *
     * @param document_manager $manager The activity's documents.
     */
    public function __construct(
        /** @var document_manager The activity's documents. */
        private readonly document_manager $manager,
    ) {
        $this->events = new document_events($manager->get_context());
    }

    /**
     * Correct a document's details as a reviewer. The status is unchanged.
     *
     * @param stdClass $document Document record.
     * @param stdClass $data documentname, documentid, issuedate and expirationdate (timestamps, 0 to clear).
     * @param int $reviewerid User making the correction.
     * @return stdClass The updated document.
     */
    public function correct(stdClass $document, stdClass $data, int $reviewerid): stdClass {
        global $DB;
        $owner = \core_user::get_user($document->userid, '*', MUST_EXIST);
        $document->documentname = $data->documentname;
        $document->documentid = ($data->documentid ?? '') !== '' ? $data->documentid : null;
        $document->issuedate = !empty($data->issuedate) ? (int) $data->issuedate : null;
        // The expiration date means the end of that day where the owner is.
        $document->expirationdate = !empty($data->expirationdate)
            ? validity::end_of_day((int) $data->expirationdate, $owner) : null;
        $document->timemodified = $this->manager->get_clock()->time();
        $DB->update_record(document_manager::TABLE, $document);
        $this->events->updated($document, $reviewerid);
        return $document;
    }

    /**
     * Record a reviewer's decision.
     *
     * A rejection takes effect now and the owner is told now. An approval is marked pending and
     * an ad-hoc task finalizes it (status, message, completion) so the reviewer's page stays fast.
     *
     * @param stdClass $document Document record.
     * @param bool $approve Approve (true) or reject (false).
     * @param string $comment Reviewer's comment, shown to the owner.
     * @param int $reviewerid User deciding.
     * @return stdClass The updated document.
     */
    public function decide(stdClass $document, bool $approve, string $comment, int $reviewerid): stdClass {
        global $DB;
        $now = $this->manager->get_clock()->time();
        $document->signoffdecision = $approve ? 1 : 0;
        $document->signoffcomment = $comment;
        $document->signoffuserid = $reviewerid;
        $document->signofftime = $now;
        $document->status = $approve ? status::PENDING_APPROVAL : status::REJECTED;
        $document->timemodified = $now;
        $DB->update_record(document_manager::TABLE, $document);

        if ($approve) {
            $this->events->approved($document, $reviewerid);
            $task = new finalize_approval();
            $task->set_custom_data(['documentid' => (int) $document->id]);
            \core\task\manager::queue_adhoc_task($task, true);
            return $document;
        }

        $this->events->rejected($document, $reviewerid);
        $this->manager->notifications()->record($document, 'rejected');
        if (!empty($this->manager->get_activity()->notifyrejection)) {
            $this->manager->notifier()->decision($document, false);
        }
        $this->manager->refresh_completion((int) $document->userid);
        return $document;
    }

    /**
     * Finish an approval recorded by decide(): approve it, tell the owner and update completion.
     *
     * @param stdClass $document Document in pending_approval status.
     * @return stdClass The updated document.
     */
    public function finalize_approval(stdClass $document): stdClass {
        global $DB;
        $now = $this->manager->get_clock()->time();
        $document->status = status::APPROVED;
        $document->timemodified = $now;
        $DB->update_record(document_manager::TABLE, $document);
        $this->manager->notifications()->record($document, 'approved');
        // Owners are always told about approvals; the notifyrejection setting only turns off rejection messages.
        $this->manager->notifier()->decision($document, true);
        $this->manager->refresh_completion((int) $document->userid);
        return $document;
    }
}
