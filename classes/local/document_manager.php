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
 * Creates, changes and deletes the documents of one activity.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_module;
use core\clock;
use mod_documentcompliance\event\document_approved;
use mod_documentcompliance\event\document_deleted;
use mod_documentcompliance\event\document_rejected;
use mod_documentcompliance\event\document_submitted;
use mod_documentcompliance\event\document_updated;
use mod_documentcompliance\task\finalize_approval;
use mod_documentcompliance\task\make_preview;
use mod_documentcompliance\task\send_submission_notification;
use stdClass;

/**
 * All changes to documents go through here, so the status rules, files, events,
 * notifications and completion stay consistent whichever page made the change.
 *
 * Callers check permissions first (see {@see permissions}); this class does not.
 *
 * @package    mod_documentcompliance
 */
class document_manager {
    /** @var string Database table holding documents. */
    public const TABLE = 'documentcompliance_documents';

    /** @var string File area holding each document's uploaded file, keyed by document id. */
    public const FILEAREA = 'document';

    /** @var context_module The activity's context. */
    private readonly context_module $context;

    /** @var document_set|null The activity's document set, loaded on first use. */
    private ?document_set $set = null;

    /**
     * Constructor.
     *
     * @param stdClass $documentcompliance Activity record.
     * @param \cm_info|stdClass $cm Course module.
     * @param stdClass $course Course record.
     * @param clock $clock Source of the current time.
     */
    public function __construct(
        /** @var stdClass Activity record. */
        private readonly stdClass $documentcompliance,
        /** @var \cm_info|stdClass Course module. */
        private readonly \cm_info|stdClass $cm,
        /** @var stdClass Course record. */
        private readonly stdClass $course,
        /** @var clock Source of the current time. */
        private readonly clock $clock,
    ) {
        $this->context = context_module::instance($cm->id);
    }

    /**
     * Manager for the activity a course module belongs to.
     *
     * @param \cm_info|stdClass $cm Course module.
     * @return self
     */
    public static function for_cm(\cm_info|stdClass $cm): self {
        global $DB;
        $documentcompliance = $DB->get_record('documentcompliance', ['id' => $cm->instance], '*', MUST_EXIST);
        $course = get_course($cm->course);
        return new self($documentcompliance, $cm, $course, \core\di::get(clock::class));
    }

    /**
     * File options for the document upload, shared by the form and file saving.
     *
     * @return array
     */
    public static function file_options(): array {
        global $CFG;
        return ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => $CFG->maxbytes, 'accepted_types' => ['image', 'pdf', 'document']];
    }

    /**
     * The activity record.
     *
     * @return stdClass
     */
    public function get_activity(): stdClass {
        return $this->documentcompliance;
    }

    /**
     * The documents this activity asks for.
     *
     * @return document_set
     */
    public function document_set(): document_set {
        if ($this->set === null) {
            $this->set = new document_set((int) $this->documentcompliance->id, $this->clock);
        }
        return $this->set;
    }

    /**
     * Load one of this activity's documents.
     *
     * @param int $id Document id.
     * @return stdClass
     * @throws \dml_missing_record_exception If it doesn't exist or belongs to another activity.
     */
    public function get(int $id): stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'documentcompliance' => $this->documentcompliance->id], '*', MUST_EXIST);
    }

    /**
     * A user's documents in this activity, newest expiry first, with documents that never expire before the rest.
     *
     * @param int $userid Owner.
     * @return stdClass[] Documents with their state.
     */
    public function get_for_user(int $userid): array {
        return $this->select(
            'd.userid = :userid',
            ['userid' => $userid],
            document_state::all(),
            // Databases disagree on where NULL sorts (PostgreSQL first, MySQL and MariaDB last), so say it outright.
            'CASE WHEN s.expirationdate IS NULL THEN 0 ELSE 1 END, s.expirationdate DESC, s.issuedate DESC, '
                . 's.timemodified DESC, s.id DESC'
        );
    }

    /**
     * Documents in this activity in one of the given states, optionally for one user.
     *
     * @param string[] $states States to include; none returns nothing.
     * @param int $userid Owner to restrict to, or 0 for everyone.
     * @return stdClass[] Documents with their state, ordered by owner, newest first.
     */
    public function find(array $states, int $userid = 0): array {
        return $this->select(
            $userid ? 'd.userid = :userid' : '1 = 1',
            $userid ? ['userid' => $userid] : [],
            $states,
            's.userid ASC, s.timecreated DESC, s.id DESC'
        );
    }

    /**
     * The state a document is shown in.
     *
     * @param stdClass $document One of this activity's documents.
     * @return string
     */
    public function state_of(stdClass $document): string {
        $found = $this->select('d.id = :id', ['id' => $document->id], document_state::all(), 's.id');
        return document_state::of($found[$document->id] ?? $document);
    }

    /**
     * Read documents of this activity with their state.
     *
     * @param string $where More conditions on the documents table, aliased d.
     * @param array $params Named parameters of $where.
     * @param string[] $states States to include.
     * @param string $orderby Order, on columns of s.
     * @return stdClass[]
     */
    private function select(string $where, array $params, array $states, string $orderby): array {
        global $DB;
        if (!$states) {
            return [];
        }
        [$sql, $params] = document_state::sql(
            "d.documentcompliance = :documentcompliance AND {$where}",
            $params + ['documentcompliance' => $this->documentcompliance->id],
            $this->clock->time(),
            $states
        );
        return $DB->get_records_sql("{$sql} ORDER BY {$orderby}", $params);
    }

    /**
     * The owners of a set of documents.
     *
     * @param stdClass[] $documents Documents.
     * @return array<int, stdClass> User id => user record.
     */
    public function owners(array $documents): array {
        global $DB;
        $userids = array_unique(array_map(fn(stdClass $document): int => (int) $document->userid, $documents));
        return $userids ? $DB->get_records_list('user', 'id', $userids) : [];
    }

    /**
     * The ids of the latest document of each user for each set item.
     *
     * @return int[]
     */
    public function latest_ids(): array {
        global $DB;
        $sql = 'SELECT MAX(d.id)
                  FROM {' . self::TABLE . '} d
                 WHERE d.documentcompliance = :documentcompliance
              GROUP BY d.userid, d.itemid';
        return array_map('intval', $DB->get_fieldset_sql($sql, ['documentcompliance' => $this->documentcompliance->id]));
    }

    /**
     * Whether a document is its owner's latest (most recently created) one for its set item.
     *
     * @param stdClass $document Document record.
     * @return bool
     */
    public function is_latest(stdClass $document): bool {
        global $DB;
        $params = [
            'documentcompliance' => $this->documentcompliance->id,
            'userid' => $document->userid,
            'itemid' => $document->itemid,
            'id' => $document->id,
        ];
        return !$DB->record_exists_select(
            self::TABLE,
            "documentcompliance = :documentcompliance AND userid = :userid AND itemid = :itemid AND id > :id",
            $params
        );
    }

    /**
     * Where a user stands with each set item: the document that counts, and one they are still working on.
     *
     * @param int $userid Owner.
     * @return stdClass[] Item id => object with current and inprogress, each a document with its state or null.
     *     Items the user has no document for are left out.
     */
    public function progress_for_user(int $userid): array {
        $inprogress = status::in_progress(!empty($this->documentcompliance->requiresignoff));
        $documents = $this->get_for_user($userid);
        ksort($documents);
        $progress = [];
        foreach ($documents as $document) {
            $progress[(int) $document->itemid] ??= (object) ['current' => null, 'inprogress' => null];
            if (in_array($document->status, $inprogress, true)) {
                $progress[(int) $document->itemid]->inprogress = $document;
            } else if ($document->state !== document_state::REPLACED) {
                $progress[(int) $document->itemid]->current = $document;
            }
        }
        return $progress;
    }

    /**
     * Whether a user may start a new document for a set item: not while another of theirs for it is in progress.
     * A self-certified document isn't in progress, so it can be renewed.
     *
     * @param int $userid Owner.
     * @param int $itemid Set item.
     * @return bool
     */
    public function can_start_new(int $userid, int $itemid): bool {
        global $DB;
        [$statussql, $params] = $DB->get_in_or_equal(
            status::in_progress(!empty($this->documentcompliance->requiresignoff)),
            SQL_PARAMS_NAMED,
            'status'
        );
        $params += ['documentcompliance' => $this->documentcompliance->id, 'userid' => $userid, 'itemid' => $itemid];
        return !$DB->record_exists_select(
            self::TABLE,
            "documentcompliance = :documentcompliance AND userid = :userid AND itemid = :itemid AND status {$statussql}",
            $params
        );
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
        $now = $this->clock->time();
        $document = (object) [
            'uniqueid' => \core\uuid::generate(),
            'documentcompliance' => $this->documentcompliance->id,
            'itemid' => $this->document_set()->get((int) $item->id)->id,
            'userid' => $userid,
            'status' => $submit ? status::SUBMITTED : status::DRAFT,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $this->apply_details($document, $data, $item);
        $document = $this->insert($document);
        $this->save_file($document, $data);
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
        $now = $this->clock->time();
        $document = (object) [
            'uniqueid' => \core\uuid::generate(),
            'documentcompliance' => $this->documentcompliance->id,
            'itemid' => $this->document_set()->get((int) $item->id)->id,
            'userid' => $userid,
            'status' => status::APPROVED,
            'signoffdecision' => 1,
            'signoffuserid' => $reviewerid,
            'signofftime' => $now,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $this->apply_details($document, $data, $item);
        $document = $this->insert($document);
        $this->save_file($document, $data);
        $this->trigger(document_approved::class, $document, $reviewerid);
        $this->refresh_completion($userid);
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
        $this->apply_details($document, $data, $this->document_set()->get((int) $document->itemid));
        $document->status = $submit ? status::SUBMITTED : status::DRAFT;
        if ($submit) {
            $document->signoffdecision = null;
            $document->signoffcomment = null;
            $document->signoffuserid = null;
            $document->signofftime = null;
        }
        $document->timemodified = $this->clock->time();
        $DB->update_record(self::TABLE, $document);
        $this->save_file($document, $data);
        if ($submit) {
            $this->after_submit($document);
        }
        return $document;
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
        $document->timemodified = $this->clock->time();
        $DB->update_record(self::TABLE, $document);
        $this->trigger(document_updated::class, $document, $reviewerid);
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
        $now = $this->clock->time();
        $document->signoffdecision = $approve ? 1 : 0;
        $document->signoffcomment = $comment;
        $document->signoffuserid = $reviewerid;
        $document->signofftime = $now;
        $document->status = $approve ? status::PENDING_APPROVAL : status::REJECTED;
        $document->timemodified = $now;
        $DB->update_record(self::TABLE, $document);

        if ($approve) {
            $this->trigger(document_approved::class, $document, $reviewerid);
            $task = new finalize_approval();
            $task->set_custom_data(['documentid' => (int) $document->id]);
            \core\task\manager::queue_adhoc_task($task, true);
            return $document;
        }

        $this->trigger(document_rejected::class, $document, $reviewerid);
        $this->record_notification($document, 'rejected');
        if (!empty($this->documentcompliance->notifyrejection)) {
            $this->notifier()->decision($document, false);
        }
        $this->refresh_completion((int) $document->userid);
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
        $now = $this->clock->time();
        $document->status = status::APPROVED;
        $document->timemodified = $now;
        $DB->update_record(self::TABLE, $document);
        $this->record_notification($document, 'approved');
        // Owners are always told about approvals; the notifyrejection setting only turns off rejection messages.
        $this->notifier()->decision($document, true);
        $this->refresh_completion((int) $document->userid);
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
        get_file_storage()->delete_area_files($this->context->id, 'mod_documentcompliance', self::FILEAREA, $document->id);
        preview_image::delete($this->context->id, (int) $document->id);
        $DB->delete_records('documentcompliance_notifications', ['documentid' => $document->id]);
        $DB->delete_records(self::TABLE, ['id' => $document->id]);
        $this->trigger(document_deleted::class, $document, $userid);
        $this->refresh_completion((int) $document->userid);
    }

    /**
     * Record that a notification about a document was sent, so it isn't sent again.
     *
     * @param stdClass $document Document record.
     * @param string $type Notification type: submission, approved, rejected, expiry or expired.
     */
    public function record_notification(stdClass $document, string $type): void {
        global $DB;
        $now = $this->clock->time();
        $DB->insert_record('documentcompliance_notifications', (object) [
            'documentcompliance' => $this->documentcompliance->id,
            'documentid' => $document->id,
            'userid' => $document->userid,
            'notificationtype' => $type,
            'notificationtime' => $now,
            'timecreated' => $now,
        ]);
    }

    /**
     * Whether a notification of this type was already recorded for a document.
     *
     * @param stdClass $document Document record.
     * @param string $type Notification type.
     * @return bool
     */
    public function was_notified(stdClass $document, string $type): bool {
        global $DB;
        return $DB->record_exists('documentcompliance_notifications', ['documentid' => $document->id, 'notificationtype' => $type]);
    }

    /**
     * The notifier for this activity.
     *
     * @return notifier
     */
    public function notifier(): notifier {
        return new notifier($this->documentcompliance, $this->course, $this->cm);
    }

    /**
     * Ask Moodle to recalculate a user's completion of this activity (see custom_completion).
     *
     * @param int $userid User.
     */
    public function refresh_completion(int $userid): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($this->course);
        if ($completion->is_enabled($this->cm)) {
            $completion->update_state($this->cm, COMPLETION_UNKNOWN, $userid);
        }
    }

    /**
     * Insert a new document and return the full stored record, so events get a complete snapshot
     * and callers see every column, including those left at their defaults.
     *
     * @param stdClass $document New document without id.
     * @return stdClass The stored record.
     */
    private function insert(stdClass $document): stdClass {
        global $DB;
        $id = $DB->insert_record(self::TABLE, $document);
        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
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
     * Move the uploaded file from the form's draft area into the document's file area, and have its preview made.
     *
     * @param stdClass $document Document record (with id).
     * @param stdClass $data Form data with documentfile, the draft item id.
     */
    private function save_file(stdClass $document, stdClass $data): void {
        if (!empty($data->documentfile)) {
            file_save_draft_area_files(
                $data->documentfile,
                $this->context->id,
                'mod_documentcompliance',
                self::FILEAREA,
                $document->id,
                self::file_options()
            );
            preview_image::delete($this->context->id, (int) $document->id);
            $task = new make_preview();
            $task->set_custom_data(['contextid' => (int) $this->context->id, 'documentid' => (int) $document->id]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
    }

    /**
     * Log a submission, queue the reviewers' notification and update completion
     * (a submission completes the activity when no sign-off is required).
     *
     * @param stdClass $document Document just submitted.
     */
    private function after_submit(stdClass $document): void {
        $this->trigger(document_submitted::class, $document, (int) $document->userid);
        if (!empty($this->documentcompliance->notifysubmission)) {
            $task = new send_submission_notification();
            $task->set_custom_data(['documentid' => (int) $document->id]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        $this->refresh_completion((int) $document->userid);
    }

    /**
     * Trigger one of this plugin's document events.
     *
     * @param string $eventclass Event class name.
     * @param stdClass $document Document the event is about.
     * @param int $userid User who acted.
     */
    private function trigger(string $eventclass, stdClass $document, int $userid): void {
        $event = $eventclass::create([
            'objectid' => $document->id,
            'context' => $this->context,
            'userid' => $userid,
            'relateduserid' => $document->userid,
            'other' => ['status' => $document->status],
        ]);
        $event->add_record_snapshot(self::TABLE, $document);
        $event->trigger();
    }
}
