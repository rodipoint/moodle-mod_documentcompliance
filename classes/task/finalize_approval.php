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
 * Ad-hoc task finishing a reviewer's approval.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\task;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\status;

/**
 * Approves a document a reviewer approved: sets its status, tells its owner and updates completion.
 *
 * Custom data: documentid. Runs outside the reviewer's request so sending mail doesn't slow it down.
 *
 * @package    mod_documentcompliance
 */
class finalize_approval extends \core\task\adhoc_task {
    /**
     * Finalize the approval.
     */
    public function execute(): void {
        global $DB;
        $documentid = (int) ($this->get_custom_data()->documentid ?? 0);
        $document = $DB->get_record(document_manager::TABLE, ['id' => $documentid]);
        if (!$document || $document->status !== status::PENDING_APPROVAL) {
            // Deleted or already finalized (for example by the scheduled task) since it was queued.
            return;
        }
        $cm = get_coursemodule_from_instance('documentcompliance', $document->documentcompliance, 0, false, MUST_EXIST);
        document_manager::for_cm($cm)->review()->finalize_approval($document);
        mtrace('mod_documentcompliance: approved document ' . $document->id);
    }
}
