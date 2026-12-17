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
 * Ad-hoc task telling reviewers about a submitted document.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\task;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\status;

/**
 * Notifies everyone who can sign off documents in the activity that a document was submitted.
 *
 * Custom data: documentid. Each document's reviewers are notified once; the scheduled task
 * catches any submission that wasn't (for example, one made before this task existed).
 *
 * @package    mod_documentcompliance
 */
class send_submission_notification extends \core\task\adhoc_task {
    /** @var string Notification type recorded once reviewers have been told. */
    public const NOTIFICATION_TYPE = 'submission';

    /**
     * Send the notifications.
     */
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $documentid = (int) ($data->documentid ?? 0);
        $document = $DB->get_record(document_manager::TABLE, ['id' => $documentid]);
        if (!$document || $document->status !== status::SUBMITTED) {
            // Deleted, or already decided, since it was queued: nothing to tell reviewers.
            return;
        }
        $cm = get_coursemodule_from_instance('documentcompliance', $document->documentcompliance, 0, false, MUST_EXIST);
        $manager = document_manager::for_cm($cm);
        $alreadysent = $manager->notifications()->was_sent($document, self::NOTIFICATION_TYPE);
        if (empty($manager->get_activity()->notifysubmission) || $alreadysent) {
            return;
        }

        $reviewers = self::reviewers(\context_module::instance($cm->id), (int) ($data->teacherid ?? 0));
        $notifier = $manager->notifier();
        foreach ($reviewers as $reviewer) {
            $notifier->submission($document, $reviewer);
        }
        mtrace('mod_documentcompliance: told ' . count($reviewers) . ' reviewer(s) about document ' . $document->id);
        $manager->notifications()->record($document, self::NOTIFICATION_TYPE);
    }

    /**
     * Active participants who can sign off documents in the activity.
     *
     * @param \context_module $context Activity context.
     * @param int $onlyuserid Restrict to this user (tasks queued by earlier versions named one teacher), or 0.
     * @return \stdClass[]
     */
    public static function reviewers(\context_module $context, int $onlyuserid = 0): array {
        $reviewers = get_enrolled_users($context, 'mod/documentcompliance:signoff', 0, 'u.*', 'u.id', 0, 0, true);
        if ($onlyuserid) {
            $reviewers = array_intersect_key($reviewers, [$onlyuserid => true]);
        }
        return $reviewers;
    }
}
