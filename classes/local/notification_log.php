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
 * Record of the messages sent about documents.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use core\clock;
use stdClass;

/**
 * The record of which messages were sent about one activity's documents, so none is sent twice.
 *
 * @package    mod_documentcompliance
 */
class notification_log {
    /** @var string Database table holding the record. */
    public const TABLE = 'documentcompliance_notifications';

    /**
     * Constructor.
     *
     * @param int $documentcomplianceid Activity id.
     * @param clock $clock Source of the current time.
     */
    public function __construct(
        /** @var int Activity id. */
        private readonly int $documentcomplianceid,
        /** @var clock Source of the current time. */
        private readonly clock $clock,
    ) {
    }

    /**
     * Record that a message about a document was sent.
     *
     * @param stdClass $document Document record.
     * @param string $type Message type: submission, approved, rejected, expiry or expired; or reset, when the
     *     document reset its owner's course completion (no message of its own).
     */
    public function record(stdClass $document, string $type): void {
        global $DB;
        $now = $this->clock->time();
        $DB->insert_record(self::TABLE, (object) [
            'documentcompliance' => $this->documentcomplianceid,
            'documentid' => $document->id,
            'userid' => $document->userid,
            'notificationtype' => $type,
            'notificationtime' => $now,
            'timecreated' => $now,
        ]);
    }

    /**
     * Whether a message of this type was already sent about a document.
     *
     * @param stdClass $document Document record.
     * @param string $type Message type.
     * @return bool
     */
    public function was_sent(stdClass $document, string $type): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['documentid' => $document->id, 'notificationtype' => $type]);
    }
}
