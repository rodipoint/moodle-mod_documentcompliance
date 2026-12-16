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
 * Document status values and the rules that depend on them.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

/**
 * The lifecycle states of a submitted document.
 *
 * A document is created as a draft or submitted; a reviewer approves it (which passes through
 * pending_approval until the scheduled task finalizes it) or rejects it; approved documents expire.
 * The values are stored in documentcompliance_documents.status and in backups, so don't rename them.
 *
 * @package    mod_documentcompliance
 */
final class status {
    /** @var string Saved but not yet sent for review. */
    public const DRAFT = 'draft';

    /** @var string Sent for review. */
    public const SUBMITTED = 'submitted';

    /** @var string Approved by a reviewer, waiting for the scheduled task to finalize it. */
    public const PENDING_APPROVAL = 'pending_approval';

    /** @var string Approved and valid. */
    public const APPROVED = 'approved';

    /** @var string Rejected by a reviewer; the owner can correct and resubmit it. */
    public const REJECTED = 'rejected';

    /** @var string Past its expiration date. */
    public const EXPIRED = 'expired';

    /**
     * Every status, in lifecycle order.
     *
     * @return string[]
     */
    public static function all(): array {
        return [self::DRAFT, self::SUBMITTED, self::PENDING_APPROVAL, self::APPROVED, self::REJECTED, self::EXPIRED];
    }

    /**
     * Statuses in which the owner may still change the document.
     *
     * @return string[]
     */
    public static function editable(): array {
        return [self::DRAFT, self::REJECTED];
    }

    /**
     * Statuses in which a document may be deleted (it has not been approved).
     *
     * @return string[]
     */
    public static function deletable(): array {
        return [self::DRAFT, self::SUBMITTED, self::REJECTED];
    }

    /**
     * Statuses in which a reviewer may record a sign-off decision.
     *
     * @return string[]
     */
    public static function awaiting_decision(): array {
        return [self::DRAFT, self::SUBMITTED, self::REJECTED];
    }

    /**
     * Statuses of a document that counts as provided: approved, or just submitted when the activity doesn't
     * require sign-off, because the student certified it themselves.
     *
     * @param bool $requiresignoff Whether the activity requires sign-off.
     * @return string[]
     */
    public static function accepted(bool $requiresignoff): array {
        return $requiresignoff ? [self::APPROVED] : [self::APPROVED, self::SUBMITTED];
    }

    /**
     * Statuses that stop the owner starting another document, because one is already in progress.
     *
     * @param bool $requiresignoff Whether the activity requires sign-off. If not, a submitted document is
     *     finished, so its owner may upload its replacement before it expires.
     * @return string[]
     */
    public static function in_progress(bool $requiresignoff = true): array {
        $statuses = [self::DRAFT, self::SUBMITTED, self::PENDING_APPROVAL, self::REJECTED];
        return array_values(array_diff($statuses, self::accepted($requiresignoff)));
    }

    /**
     * Whether a value is a known status.
     *
     * @param string $status Value to check.
     * @return bool
     */
    public static function is_valid(string $status): bool {
        return in_array($status, self::all(), true);
    }

    /**
     * The localized name of a status.
     *
     * @param string $status One of the status constants.
     * @return string
     */
    public static function label(string $status): string {
        if (!self::is_valid($status)) {
            return $status;
        }
        return get_string('status_' . $status, 'mod_documentcompliance');
    }
}
