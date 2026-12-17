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
 * Document events.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_module;
use mod_documentcompliance\event\document_approved;
use mod_documentcompliance\event\document_deleted;
use mod_documentcompliance\event\document_rejected;
use mod_documentcompliance\event\document_submitted;
use mod_documentcompliance\event\document_updated;
use stdClass;

/**
 * Triggers the plugin's document events, each with a snapshot of the document.
 *
 * @package    mod_documentcompliance
 */
class document_events {
    /**
     * Constructor.
     *
     * @param context_module $context The activity's context.
     */
    public function __construct(
        /** @var context_module The activity's context. */
        private readonly context_module $context,
    ) {
    }

    /**
     * A document was submitted by its owner.
     *
     * @param stdClass $document Document record.
     */
    public function submitted(stdClass $document): void {
        $this->trigger(document_submitted::class, $document, (int) $document->userid);
    }

    /**
     * A document was approved, or uploaded already approved.
     *
     * @param stdClass $document Document record.
     * @param int $userid Reviewer.
     */
    public function approved(stdClass $document, int $userid): void {
        $this->trigger(document_approved::class, $document, $userid);
    }

    /**
     * A document was rejected.
     *
     * @param stdClass $document Document record.
     * @param int $userid Reviewer.
     */
    public function rejected(stdClass $document, int $userid): void {
        $this->trigger(document_rejected::class, $document, $userid);
    }

    /**
     * A reviewer corrected a document's details.
     *
     * @param stdClass $document Document record.
     * @param int $userid Reviewer.
     */
    public function updated(stdClass $document, int $userid): void {
        $this->trigger(document_updated::class, $document, $userid);
    }

    /**
     * A document was deleted.
     *
     * @param stdClass $document Document record, as it was before deletion.
     * @param int $userid User who deleted it.
     */
    public function deleted(stdClass $document, int $userid): void {
        $this->trigger(document_deleted::class, $document, $userid);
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
        $event->add_record_snapshot(document_manager::TABLE, $document);
        $event->trigger();
    }
}
