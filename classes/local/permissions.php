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
 * Who may do what with a document.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_module;
use stdClass;

/**
 * Permission rules for documents in one activity, for one user.
 *
 * Pages call these instead of combining capability checks themselves, so every page applies
 * the same rules. Each check returns false rather than throwing; pages turn false into
 * a required_capability_exception or moodle_exception as appropriate.
 *
 * @package    mod_documentcompliance
 */
final class permissions {
    /**
     * Constructor.
     *
     * @param context_module $context The activity's context.
     * @param int $userid The user whose permissions are checked.
     */
    public function __construct(
        /** @var context_module The activity's context. */
        private readonly context_module $context,
        /** @var int The user whose permissions are checked. */
        private readonly int $userid,
    ) {
    }

    /**
     * Whether the user owns a document.
     *
     * @param stdClass $document Document record.
     * @return bool
     */
    public function is_owner(stdClass $document): bool {
        return (int) $document->userid === $this->userid;
    }

    /**
     * Whether the user may see a document and its file: its owner, or anyone who can view reports.
     *
     * @param stdClass $document Document record.
     * @return bool
     */
    public function can_view(stdClass $document): bool {
        return $this->is_owner($document) || $this->has('viewreport');
    }

    /**
     * Whether the user may change a document's details: only its owner, and only before it is submitted
     * or after it is rejected.
     *
     * @param stdClass $document Document record.
     * @return bool
     */
    public function can_edit(stdClass $document): bool {
        return $this->is_owner($document) && $this->has('submit')
            && in_array($document->status, status::editable(), true);
    }

    /**
     * Whether the user may delete a document.
     *
     * Owners may delete their own unapproved documents. Reviewers and managers may delete
     * someone else's unapproved document only if it is that person's latest one, so the history
     * of earlier attempts is kept.
     *
     * @param stdClass $document Document record.
     * @param bool $islatest Whether it is the owner's latest document in this activity.
     * @return bool
     */
    public function can_delete(stdClass $document, bool $islatest): bool {
        if (!in_array($document->status, status::deletable(), true)) {
            return false;
        }
        if ($this->is_owner($document)) {
            return $this->has('submit');
        }
        return $islatest && $this->can_review();
    }

    /**
     * Whether the user may approve or reject a document now.
     *
     * @param stdClass $document Document record.
     * @return bool
     */
    public function can_decide(stdClass $document): bool {
        return $this->has('signoff') && in_array($document->status, status::awaiting_decision(), true);
    }

    /**
     * Whether the user may review other people's documents: correct their details, upload on their behalf
     * (which approves the upload) or delete them.
     *
     * @return bool
     */
    public function can_review(): bool {
        return $this->has('signoff') || $this->has('manage');
    }

    /**
     * Whether the user may see everyone's documents and the report.
     *
     * @return bool
     */
    public function can_view_report(): bool {
        return $this->has('viewreport');
    }

    /**
     * Whether the user may submit their own documents.
     *
     * @return bool
     */
    public function can_submit(): bool {
        return $this->has('submit');
    }

    /**
     * Check one of this plugin's capabilities in the activity context.
     *
     * @param string $name Capability name without the 'mod/documentcompliance:' prefix.
     * @return bool
     */
    private function has(string $name): bool {
        return has_capability('mod/documentcompliance:' . $name, $this->context, $this->userid);
    }
}
