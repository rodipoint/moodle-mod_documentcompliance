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
 * The activity report page.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\dashboard_listing;
use mod_documentcompliance\local\dashboard_query;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\report;
use moodle_url;
use renderer_base;
use stdClass;

/**
 * One activity's documents: the filter, a page of the list, then the downloads.
 *
 * @package    mod_documentcompliance
 */
class report_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param status_filter $filter Filter form.
     * @param dashboard_listing $listing What the filter finds.
     * @param stdClass $activity Activity: id, name and coursename (plain text) and contextid.
     * @param bool $images Whether to show each document under its row.
     * @param int $page Page of the list to show, from 0.
     * @param moodle_url $pageurl This page with the filter.
     */
    public function __construct(
        /** @var status_filter Filter form. */
        private readonly status_filter $filter,
        /** @var dashboard_listing What the filter finds. */
        private readonly dashboard_listing $listing,
        /** @var stdClass Activity. */
        private readonly stdClass $activity,
        /** @var bool Whether to show each document under its row. */
        private readonly bool $images,
        /** @var int Page of the list to show. */
        private readonly int $page,
        /** @var moodle_url This page with the filter. */
        private readonly moodle_url $pageurl,
    ) {
    }

    /**
     * Data for the report_page template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $rows = $this->rows();
        $total = $this->listing->count();
        $pagingbar = new \paging_bar($total, $this->page, dashboard_query::PER_PAGE, $this->pageurl);
        return [
            'filter' => $this->filter->export_for_template($output),
            'columns' => array_values(report::columns()),
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'count' => $this->listing->count_submitted(),
            'missingcount' => $this->listing->count_missing(),
            'pagingbar' => $output->render($pagingbar),
            'downloads' => $total ? (new downloads($this->pageurl))->export_for_template($output) : null,
        ];
    }

    /**
     * Table rows for this page: submitted documents, then those not submitted, which have nothing to open.
     *
     * @return array[]
     */
    private function rows(): array {
        $documents = $this->listing->submitted($this->page, dashboard_query::PER_PAGE);
        $colspan = count(report::columns()) + 1;
        $rows = [];
        foreach (report::rows_for($documents, [$this->activity->id => $this->activity]) as $id => $cells) {
            $url = (new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $id]))->out(false);
            $rows[] = [
                'url' => $url,
                'cells' => self::cells($cells, document_state::of($documents[$id])),
                'preview' => $this->images
                    ? document_preview::data($this->activity->contextid, (int) $id, $url, $colspan) : null,
            ];
        }
        foreach ($this->listing->missing($this->page, dashboard_query::PER_PAGE) as $entry) {
            $cells = self::cells($entry->cells, dashboard_filter::NOT_SUBMITTED);
            $rows[] = ['url' => null, 'cells' => $cells, 'preview' => null];
        }
        return $rows;
    }

    /**
     * A row's cells for the template, with the status as a badge.
     *
     * @param string[] $cells Column key => text.
     * @param string $status Status, or dashboard_filter::NOT_SUBMITTED.
     * @return array[] Each with text and badge (classes, or null for plain text).
     */
    private static function cells(array $cells, string $status): array {
        $data = [];
        foreach ($cells as $key => $text) {
            $data[] = ['text' => $text, 'badge' => $key === 'status' ? status_badge::classes($status) : null];
        }
        return $data;
    }
}
