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
 * One page of the documents a filter finds.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\dashboard_listing;
use mod_documentcompliance\local\dashboard_query;
use moodle_url;
use renderer_base;

/**
 * One page of what a filter finds, with the paging bar and downloads that go under it.
 *
 * Used by the report and the dashboard, which list the same way.
 *
 * @package    mod_documentcompliance
 */
class listing_page {
    /**
     * Constructor.
     *
     * @param dashboard_listing $listing What the filter finds.
     * @param int $page Page to show, from 0.
     * @param moodle_url $url The page with its filter, for paging, forms and downloads.
     */
    public function __construct(
        /** @var dashboard_listing What the filter finds. */
        private readonly dashboard_listing $listing,
        /** @var int Page to show, from 0. */
        private readonly int $page,
        /** @var moodle_url The page with its filter. */
        private readonly moodle_url $url,
    ) {
    }

    /**
     * The page with its filter.
     *
     * @return moodle_url
     */
    public function get_url(): moodle_url {
        return $this->url;
    }

    /**
     * The submitted documents on this page.
     *
     * @return \stdClass[] Document records keyed by id.
     */
    public function documents(): array {
        return $this->listing->submitted($this->page, dashboard_query::PER_PAGE);
    }

    /**
     * The documents not submitted on this page, which follow the submitted ones.
     *
     * @return \stdClass[] Entries, as {@see dashboard_listing::missing()} gives them.
     */
    public function missing(): array {
        return $this->listing->missing($this->page, dashboard_query::PER_PAGE);
    }

    /**
     * How many submitted documents the filter finds, on all pages.
     *
     * @return int
     */
    public function count_submitted(): int {
        return $this->listing->count_submitted();
    }

    /**
     * How many documents not submitted the filter finds, on all pages.
     *
     * @return int
     */
    public function count_missing(): int {
        return $this->listing->count_missing();
    }

    /**
     * The paging bar, and the downloads when the filter finds anything.
     *
     * @param renderer_base $output Renderer.
     * @param moodle_url|null $filesurl Where to post the request for the uploaded files, or null not to offer them.
     * @return array With pagingbar (HTML) and downloads (template data, or null).
     */
    public function navigation(renderer_base $output, ?moodle_url $filesurl = null): array {
        $total = $this->listing->count();
        $pagingbar = new \paging_bar($total, $this->page, dashboard_query::PER_PAGE, $this->url);
        return [
            'pagingbar' => $output->render($pagingbar),
            'downloads' => $total ? (new downloads($this->url, $filesurl))->export_for_template($output) : null,
        ];
    }
}
