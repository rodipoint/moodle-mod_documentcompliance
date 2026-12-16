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
 * - A document first processed after its expiration date gets only the second message.
 *
 * @package    mod_documentcompliance
 */
class expiry_processor {
    /** @var string Notification type recorded when an expiry warning is sent. */
    public const NOTIFICATION_TYPE = 'expiry';

    /** @var string Notification type recorded when the owner is told a document has expired. */
    public const EXPIRED_TYPE = 'expired';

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
            $resets = !empty($activity->coursecompleterenew) && !empty($document->itemrequired);
            if ((int) $document->expirationdate < $now) {
                $this->expire($document, $now, $resets);
                continue;
            }
            $warn = !empty($activity->notifyexpiry) && empty($document->warned)
                && $document->state === document_state::EXPIRING;
            if ($warn && $this->manager->notifier()->expiry($document, $now, $resets)) {
                $this->manager->record_notification($document, self::NOTIFICATION_TYPE);
            }
        }
        return count($documents);
    }

    /**
     * Valid documents in their warning period or past their expiration date, soonest first.
     *
     * @param int $now Current time.
     * @return stdClass[] Documents with their state, plus itemrequired (whether the item counts towards
     *     completion) and warned (whether the owner was warned).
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
            $params + ['documentcompliance' => $activity->id, 'windowend' => $now + (int) $activity->notifyexpirytime],
            $now,
            document_state::all()
        );
        $sql = "SELECT x.*, i.required AS itemrequired,
                       CASE WHEN EXISTS (SELECT 1 FROM {documentcompliance_notifications} n
                                          WHERE n.documentid = x.id AND n.notificationtype = :type)
                            THEN 1 ELSE 0 END AS warned
                  FROM ({$documentsql}) x
                  JOIN {" . document_set::TABLE . '} i ON i.id = x.itemid
              ORDER BY x.expirationdate ASC, x.id ASC';
        return $DB->get_records_sql($sql, $params + ['type' => self::NOTIFICATION_TYPE]);
    }

    /**
     * Mark a document expired, update its owner's completion and tell them if it leaves them without a valid one.
     *
     * The status changes first, so that what is left tells whether the owner is still covered, even when
     * several of their documents for the item expire in the same run.
     *
     * @param stdClass $document Document past its expiration date.
     * @param int $now Current time.
     * @param bool $resets Whether to reset the owner's completion of the whole course if they have no other
     *     valid document for the item.
     */
    private function expire(stdClass $document, int $now, bool $resets): void {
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
        if ($uncovered && $resets) {
            $this->reset->reset($userid);
        }
        $this->manager->refresh_completion($userid);
        if ($uncovered && !empty($activity->notifyexpired) && $this->manager->notifier()->expired($document, $now, $resets)) {
            $this->manager->record_notification($document, self::EXPIRED_TYPE);
        }
    }
}
