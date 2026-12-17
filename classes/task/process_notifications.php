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
 * Daily scheduled task: expiry handling, plus anything the ad-hoc tasks missed.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\task;

use core\clock;
use mod_documentcompliance\local\course_completion_reset;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\expiry_processor;
use mod_documentcompliance\local\status;

/**
 * For each activity: queue reviewer notifications for submissions that were never notified,
 * finish approvals still pending, then warn about and expire old documents.
 *
 * @package    mod_documentcompliance
 */
class process_notifications extends \core\task\scheduled_task {
    /**
     * Name shown to admins.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('notificationtask', 'mod_documentcompliance');
    }

    /**
     * Run the task.
     */
    public function execute(): void {
        global $DB;
        $now = \core\di::get(clock::class)->time();
        $activities = $DB->get_records('documentcompliance', null, 'id');
        foreach ($activities as $activity) {
            $cm = get_coursemodule_from_instance('documentcompliance', $activity->id, $activity->course);
            if (!$cm) {
                // The activity is being deleted.
                continue;
            }
            $manager = document_manager::for_cm($cm);
            $queued = $this->queue_missed_submissions($manager);
            $approved = $this->finalize_pending_approvals($manager);
            $expiring = (new expiry_processor($manager, new course_completion_reset((int) $cm->course)))->process($now);
            if ($queued || $approved || $expiring) {
                mtrace("mod_documentcompliance: activity {$activity->id}: {$queued} submission(s) queued, "
                    . "{$approved} approval(s) finalized, {$expiring} expiring document(s) handled");
            }
        }
    }

    /**
     * Queue reviewer notifications for submitted documents whose reviewers were never told.
     *
     * @param document_manager $manager The activity's document manager.
     * @return int How many were queued.
     */
    private function queue_missed_submissions(document_manager $manager): int {
        global $DB;
        if (empty($manager->get_activity()->notifysubmission)) {
            return 0;
        }
        $sql = 'SELECT d.id
                  FROM {' . document_manager::TABLE . '} d
                 WHERE d.documentcompliance = :documentcompliance AND d.status = :submitted
                       AND NOT EXISTS (SELECT 1 FROM {documentcompliance_notifications} n
                                        WHERE n.documentid = d.id AND n.notificationtype = :type)';
        $ids = $DB->get_fieldset_sql($sql, [
            'documentcompliance' => $manager->get_activity()->id,
            'submitted' => status::SUBMITTED,
            'type' => send_submission_notification::NOTIFICATION_TYPE,
        ]);
        foreach ($ids as $id) {
            $task = new send_submission_notification();
            $task->set_custom_data(['documentid' => (int) $id]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        return count($ids);
    }

    /**
     * Finish approvals whose ad-hoc task hasn't run (or ran before this version).
     *
     * @param document_manager $manager The activity's document manager.
     * @return int How many were finalized.
     */
    private function finalize_pending_approvals(document_manager $manager): int {
        $pending = $manager->queries()->find([status::PENDING_APPROVAL]);
        foreach ($pending as $document) {
            $manager->review()->finalize_approval($document);
        }
        return count($pending);
    }
}
