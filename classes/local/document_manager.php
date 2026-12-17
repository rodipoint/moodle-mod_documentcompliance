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
 * Entry point to one activity's documents.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_module;
use core\clock;
use stdClass;

/**
 * One activity's documents: loads them, and hands out the classes that look them up and change them.
 *
 * All changes to documents go through {@see document_actions} and {@see document_review}, so the status rules,
 * files, events, notifications and completion stay consistent whichever page made the change.
 * Callers check permissions first (see {@see permissions}); these classes don't.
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
     * The activity's context.
     *
     * @return context_module
     */
    public function get_context(): context_module {
        return $this->context;
    }

    /**
     * The source of the current time.
     *
     * @return clock
     */
    public function get_clock(): clock {
        return $this->clock;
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
     * Lookups across the activity's documents.
     *
     * @return document_queries
     */
    public function queries(): document_queries {
        return new document_queries($this->documentcompliance, $this->clock);
    }

    /**
     * Changes made by a document's owner, or uploads made for them.
     *
     * @return document_actions
     */
    public function actions(): document_actions {
        return new document_actions($this);
    }

    /**
     * Reviewers' decisions and corrections.
     *
     * @return document_review
     */
    public function review(): document_review {
        return new document_review($this);
    }

    /**
     * The record of which messages were sent about the activity's documents.
     *
     * @return notification_log
     */
    public function notifications(): notification_log {
        return new notification_log((int) $this->documentcompliance->id, $this->clock);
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
}
