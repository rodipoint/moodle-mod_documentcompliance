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
 * The dashboard's list of documents, submitted and not.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Pages through submitted documents followed by documents not submitted, as one list.
 *
 * Submitted documents are read from the database a page at a time. Those not submitted have no record, so they
 * are worked out beforehand and given as entries.
 *
 * @package    mod_documentcompliance
 */
class dashboard_listing {
    /** @var int|null Submitted documents found, counted on first use. */
    private ?int $submitted = null;

    /**
     * Constructor.
     *
     * @param dashboard_query $query Finds the submitted documents.
     * @param stdClass[] $missing Entries from {@see compliance_report::missing()}.
     */
    public function __construct(
        /** @var dashboard_query Finds the submitted documents. */
        private readonly dashboard_query $query,
        /** @var stdClass[] Documents not submitted. */
        private readonly array $missing,
    ) {
    }

    /**
     * How many submitted documents there are.
     *
     * @return int
     */
    public function count_submitted(): int {
        return $this->submitted ??= $this->query->count();
    }

    /**
     * How many documents are not submitted.
     *
     * @return int
     */
    public function count_missing(): int {
        return count($this->missing);
    }

    /**
     * How long the whole list is.
     *
     * @return int
     */
    public function count(): int {
        return $this->count_submitted() + $this->count_missing();
    }

    /**
     * The submitted documents on a page.
     *
     * @param int $page Page number, from 0.
     * @param int $perpage Lines per page.
     * @return stdClass[] Document records keyed by id.
     */
    public function submitted(int $page, int $perpage): array {
        return $this->query->page($page, $perpage);
    }

    /**
     * The documents not submitted on a page, which fill it up after the last submitted one.
     *
     * @param int $page Page number, from 0.
     * @param int $perpage Lines per page.
     * @return stdClass[] Entries.
     */
    public function missing(int $page, int $perpage): array {
        $start = max(0, $page) * $perpage - $this->count_submitted();
        $end = $start + $perpage;
        return $end <= 0 ? [] : array_slice($this->missing, max(0, $start), $end - max(0, $start));
    }
}
