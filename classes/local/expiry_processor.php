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
 * Expiry handling for one activity: warnings, renewal and marking documents expired.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Warns about documents close to their expiration date and expires those past it.
 *
 * Covers valid documents: approved ones, and submitted ones when the activity doesn't require sign-off
 * (see {@see status::accepted()}).
 * - The owner is warned once (if notifyexpiry is on) about a document in the expiring state. It stays valid
 *   meanwhile, so they have time to renew it. Replaced documents get no warning ({@see document_state}).
 * - Past its expiration date a document is marked expired and the activity's completion is recalculated.
 *   If the owner has no other valid document for its item, they are told once (if notifyexpired is on), and
 *   their completion of the whole course is reset if coursecompleterenew is on and the item is required.
 * - With a lead time (coursecompleterenewtime), that reset happens that long before the expiration date instead,
 *   while the document is still valid, unless it has already been replaced. Each document resets the course once.
 * - A document first processed after its expiration date gets only the second message.
 *
 * @package    mod_documentcompliance
 */
class expiry_processor {
    /** @var string Notification type recorded when an expiry warning is sent. */
    public const NOTIFICATION_TYPE = 'expiry';

    /** @var string Notification type recorded when the owner is told a document has expired. */
    public const EXPIRED_TYPE = 'expired';

    /** @var string Recorded when a document's owner has their course completion reset, so it happens only once. */
    public const RESET_TYPE = 'reset';

    /**
     * Constructor.
     *
     * @param document_manager $manager The activity's document manager.
     * @param course_completion_reset $reset Resets a user's course completion.
     */
    public function __construct(
        /** @var document_manager The activity's document manager. */
        private readonly document_manager $manager,
        /** @var course_completion_reset Resets a user's course completion. */
        private readonly course_completion_reset $reset,
    ) {
    }

    /**
     * Process the activity's accepted documents.
     *
     * @param int $now Current time.
     * @return int How many documents were in their warning period or past their expiration date.
     */
    public function process(int $now): int {
        $activity = $this->manager->get_activity();
        $documents = $this->expiring($now);
        foreach ($documents as $document) {
            if ((int) $document->expirationdate < $now) {
                $this->expire($document, $now);
                continue;
            }
            $this->reset_early($document, $now);
            $warn = !empty($activity->notifyexpiry) && empty($document->warned)
                && $document->state === document_state::EXPIRING;
            if ($warn && $this->manager->notifier()->expiry($document, $now)) {
                $this->manager->notifications()->record($document, self::NOTIFICATION_TYPE);
            }
        }
        return count($documents);
    }

    /**
     * Valid documents in their warning period or past their expiration date, soonest first.
     *
     * @param int $now Current time.
     * @return stdClass[] Documents with their state, plus itemrequired (whether the item counts towards
     *     completion), warned (whether the owner was warned) and wasreset (whether it reset the owner's course).
     */
    private function expiring(int $now): array {
        global $DB;
        $activity = $this->manager->get_activity();
        [$statussql, $params] = $DB->get_in_or_equal(
            status::accepted(!empty($activity->requiresignoff)),
            SQL_PARAMS_NAMED,
            'accepted'
        );
        [$documentsql, $params] = document_state::sql(
            "d.documentcompliance = :documentcompliance AND d.status {$statussql}
             AND d.expirationdate > 0 AND d.expirationdate <= :windowend",
            $params + ['documentcompliance' => $activity->id, 'windowend' => $now + $this->lookahead()],
            $now,
            document_state::all()
        );
        $sql = "SELECT x.*, i.required AS itemrequired,
                       CASE WHEN EXISTS (SELECT 1 FROM {documentcompliance_notifications} n
                                          WHERE n.documentid = x.id AND n.notificationtype = :type)
                            THEN 1 ELSE 0 END AS warned,
                       CASE WHEN EXISTS (SELECT 1 FROM {documentcompliance_notifications} r
                                          WHERE r.documentid = x.id AND r.notificationtype = :resettype)
                            THEN 1 ELSE 0 END AS wasreset
                  FROM ({$documentsql}) x
                  JOIN {" . document_set::TABLE . '} i ON i.id = x.itemid
              ORDER BY x.expirationdate ASC, x.id ASC';
        return $DB->get_records_sql($sql, $params + ['type' => self::NOTIFICATION_TYPE, 'resettype' => self::RESET_TYPE]);
    }

    /**
     * How far ahead of now documents need attention: the warning period, or the reset lead time if longer.
     *
     * @return int Seconds.
     */
    private function lookahead(): int {
        $activity = $this->manager->get_activity();
        $leadtime = course_completion_reset::is_early($activity) ? (int) $activity->coursecompleterenewtime : 0;
        return max((int) $activity->notifyexpirytime, $leadtime);
    }

    /**
     * Reset the owner's course completion ahead of a still-valid document's expiration date, when the activity
     * asks for that and the reset is due.
     *
     * A document already replaced by an accepted one is left alone: its owner stays covered after it expires.
     *
     * @param stdClass $document Valid document, with itemrequired and wasreset.
     * @param int $now Current time.
     */
    private function reset_early(stdClass $document, int $now): void {
        $activity = $this->manager->get_activity();
        $due = course_completion_reset::is_early($activity) && empty($document->wasreset)
            && $document->state !== document_state::REPLACED
            && course_completion_reset::applies($activity, $document)
            && course_completion_reset::due_time($activity, $document) <= $now;
        if (!$due) {
            return;
        }
        $userid = (int) $document->userid;
        $this->reset->reset($userid);
        $this->manager->notifications()->record($document, self::RESET_TYPE);
        $document->wasreset = 1;
        // The document still counts, so this marks the activity complete again; the rest of the course waits.
        $this->manager->refresh_completion($userid);
    }

    /**
     * Mark a document expired, update its owner's completion and tell them if it leaves them without a valid one.
     *
     * The status changes first, so that what is left tells whether the owner is still covered, even when
     * several of their documents for the item expire in the same run.
     * The owner's completion of the whole course is reset too when {@see course_completion_reset::applies()}
     * and they have no other valid document for the item.
     *
     * @param stdClass $document Document past its expiration date, with itemrequired.
     * @param int $now Current time.
     */
    private function expire(stdClass $document, int $now): void {
        global $DB;
        $DB->update_record(document_manager::TABLE, (object) [
            'id' => $document->id,
            'status' => status::EXPIRED,
            'timemodified' => $now,
        ]);
        $activity = $this->manager->get_activity();
        $userid = (int) $document->userid;
        $provided = $this->manager->document_set()->provided_ids($userid, !empty($activity->requiresignoff));
        $uncovered = !in_array((int) $document->itemid, $provided, true);
        // An early reset re-registered the owner already; doing it again would undo the course they completed since.
        if ($uncovered && empty($document->wasreset) && course_completion_reset::applies($activity, $document)) {
            $this->reset->reset($userid);
            $this->manager->notifications()->record($document, self::RESET_TYPE);
        }
        $this->manager->refresh_completion($userid);
        if ($uncovered && !empty($activity->notifyexpired) && $this->manager->notifier()->expired($document, $now)) {
            $this->manager->notifications()->record($document, self::EXPIRED_TYPE);
        }
    }
}
