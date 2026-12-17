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
 * Changes made by a document's owner.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use mod_documentcompliance\task\send_submission_notification;
use stdClass;

/**
 * Changes made by a document's owner: create, update and delete, and uploads a reviewer makes for them.
 *
 * @package    mod_documentcompliance
 */
class document_actions {
    /** @var document_events Triggers the document events. */
    private readonly document_events $events;

    /** @var document_files Stores the documents' files. */
    private readonly document_files $files;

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
        $this->files = new document_files((int) $manager->get_context()->id);
    }

    /**
     * Create a document for its owner, as a draft or submitted for review.
     *
     * @param int $userid Owner.
     * @param stdClass $item Set item the document is for.
     * @param stdClass $data Form data: documentname, documentid, issuedate, expirationdate, documentfile (draft item id).
     * @param bool $submit Submit for review (true) or keep as a draft (false).
     * @return stdClass The new document.
     */
    public function create(int $userid, stdClass $item, stdClass $data, bool $submit): stdClass {
        $document = $this->add($userid, $item, $data, ['status' => $submit ? status::SUBMITTED : status::DRAFT]);
        if ($submit) {
            $this->after_submit($document);
        }
        return $document;
    }

    /**
     * Create a document on behalf of another user, approved by the reviewer who uploaded it.
     *
     * @param int $userid Owner.
     * @param stdClass $item Set item the document is for.
     * @param stdClass $data Form data, as for create().
     * @param int $reviewerid User uploading it.
     * @return stdClass The new document.
     */
    public function create_approved(int $userid, stdClass $item, stdClass $data, int $reviewerid): stdClass {
        $document = $this->add($userid, $item, $data, [
            'status' => status::APPROVED,
            'signoffdecision' => 1,
            'signoffuserid' => $reviewerid,
            'signofftime' => $this->manager->get_clock()->time(),
        ]);
        $this->events->approved($document, $reviewerid);
        $this->manager->refresh_completion($userid);
        return $document;
    }

    /**
     * Change a draft or rejected document's details, and optionally submit it.
     *
     * Submitting clears the previous decision so a resubmitted document is reviewed afresh.
     *
     * @param stdClass $document Document record.
     * @param stdClass $data Form data, as for create().
     * @param bool $submit Submit for review (true) or keep as a draft (false).
     * @return stdClass The updated document.
     */
    public function update(stdClass $document, stdClass $data, bool $submit): stdClass {
        global $DB;
        $this->apply_details($document, $data, $this->manager->document_set()->get((int) $document->itemid));
        $document->status = $submit ? status::SUBMITTED : status::DRAFT;
        if ($submit) {
            $document->signoffdecision = null;
            $document->signoffcomment = null;
            $document->signoffuserid = null;
            $document->signofftime = null;
        }
        $document->timemodified = $this->manager->get_clock()->time();
        $DB->update_record(document_manager::TABLE, $document);
        $this->files->save($document, $data);
        if ($submit) {
            $this->after_submit($document);
        }
        return $document;
    }

    /**
     * Delete a document, its file and its notification history.
     *
     * @param stdClass $document Document record.
     * @param int $userid User deleting it.
     */
    public function delete(stdClass $document, int $userid): void {
        global $DB;
        $this->files->delete((int) $document->id);
        $DB->delete_records(notification_log::TABLE, ['documentid' => $document->id]);
        $DB->delete_records(document_manager::TABLE, ['id' => $document->id]);
        $this->events->deleted($document, $userid);
        $this->manager->refresh_completion((int) $document->userid);
    }

    /**
     * Store a new document with its details and file.
     *
     * @param int $userid Owner.
     * @param stdClass $item Set item the document is for.
     * @param stdClass $data Form data, as for create().
     * @param array $fields Status and sign-off fields.
     * @return stdClass The stored record, with every column, so events get a complete snapshot.
     */
    private function add(int $userid, stdClass $item, stdClass $data, array $fields): stdClass {
        global $DB;
        $now = $this->manager->get_clock()->time();
        $document = (object) ($fields + [
            'uniqueid' => \core\uuid::generate(),
            'documentcompliance' => $this->manager->get_activity()->id,
            'itemid' => $this->manager->document_set()->get((int) $item->id)->id,
            'userid' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $this->apply_details($document, $data, $item);
        $id = $DB->insert_record(document_manager::TABLE, $document);
        $document = $DB->get_record(document_manager::TABLE, ['id' => $id], '*', MUST_EXIST);
        $this->files->save($document, $data);
        return $document;
    }

    /**
     * Copy the owner-entered details from form data onto a document.
     *
     * The name must be one the item allows; an item without a list of names names its documents after itself.
     *
     * @param stdClass $document Document record to change.
     * @param stdClass $data Form data.
     * @param stdClass $item Set item the document is for.
     * @throws \moodle_exception If the name isn't one the item allows.
     */
    private function apply_details(stdClass $document, stdClass $data, stdClass $item): void {
        $names = document_set::names_for($item);
        $name = count($names) === 1 ? $names[0] : trim((string) ($data->documentname ?? ''));
        if (!in_array($name, $names, true)) {
            throw new \moodle_exception('invaliddocumentname', 'mod_documentcompliance');
        }
        $document->documentname = $name;
        $document->documentid = ($data->documentid ?? '') !== '' ? $data->documentid : null;
        $document->issuedate = !empty($data->issuedate) ? (int) $data->issuedate : null;
        // The expiration date means the end of that day in the timezone of whoever entered it.
        $document->expirationdate = !empty($data->expirationdate) ? validity::end_of_day((int) $data->expirationdate) : null;
    }

    /**
     * Log a submission, queue the reviewers' notification and update completion
     * (a submission completes the activity when no sign-off is required).
     *
     * @param stdClass $document Document just submitted.
     */
    private function after_submit(stdClass $document): void {
        $this->events->submitted($document);
        if (!empty($this->manager->get_activity()->notifysubmission)) {
            $task = new send_submission_notification();
            $task->set_custom_data(['documentid' => (int) $document->id]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        $this->manager->refresh_completion((int) $document->userid);
    }
}
