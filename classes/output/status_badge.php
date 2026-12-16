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
 * The color a document's status is shown in.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\status;

/**
 * Badge classes for document states, from the theme, so that they follow the site's colors.
 *
 * The badge always holds the status in words too; color alone must not carry it.
 *
 * @package    mod_documentcompliance
 */
class status_badge {
    /** @var string Classes for anything without a color of its own, such as a document not submitted. */
    private const PLAIN = 'text-bg-light border';

    /** @var array<string, string> Status => badge classes. */
    private const CLASSES = [
        status::DRAFT => 'text-bg-secondary',
        status::SUBMITTED => 'text-bg-info',
        status::PENDING_APPROVAL => 'text-bg-primary',
        status::APPROVED => 'text-bg-success',
        status::REJECTED => 'text-bg-danger',
        status::EXPIRED => 'text-bg-warning',
        document_state::EXPIRING => 'text-bg-light border border-warning',
        document_state::REPLACED => 'text-bg-light border border-secondary',
    ];

    /**
     * Badge classes for a status.
     *
     * @param string $status State from document_state::all(), or anything else for a plain badge.
     * @return string
     */
    public static function classes(string $status): string {
        return self::CLASSES[$status] ?? self::PLAIN;
    }
}
