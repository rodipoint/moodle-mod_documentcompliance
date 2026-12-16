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
 * The Document Compliance dashboard page.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\dashboard_listing;
use mod_documentcompliance\local\dashboard_query;
use mod_documentcompliance\local\dashboard_scope;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\report;
use mod_documentcompliance\local\status;
use moodle_url;
use renderer_base;
use stdClass;

/**
 * Filter form, one page of documents with bulk approval, then the downloads.
 *
 * @package    mod_documentcompliance
 */
class dashboard_page implements \renderable, \templatable {
    /** @var string Group name tying the select-all box to the row boxes (core/checkbox-toggleall). */
    public const TOGGLE_GROUP = 'mod-documentcompliance-dashboard';

    /** @var int Columns in the template's table. */
    private const COLUMNS = 7;

    /** @var int Size of student pictures, in pixels. */
    private const PICTURE_SIZE = 35;

    /**
     * Constructor.
     *
     * @param dashboard_scope $scope The reviewer's activities.
     * @param dashboard_filter $filter Current filter.
     * @param array $students User id => name of the students to choose from.
     * @param dashboard_listing $listing What the filter finds.
     * @param int $page Page of the list to show, from 0.
     * @param moodle_url $pageurl This page with the filter, for forms and downloads.
     */
    public function __construct(
        /** @var dashboard_scope The reviewer's activities. */
        private readonly dashboard_scope $scope,
        /** @var dashboard_filter Current filter. */
        private readonly dashboard_filter $filter,
        /** @var array<int, string> User id => name. */
        private readonly array $students,
        /** @var dashboard_listing What the filter finds. */
        private readonly dashboard_listing $listing,
        /** @var int Page of the list to show. */
        private readonly int $page,
        /** @var moodle_url This page with the filter. */
        private readonly moodle_url $pageurl,
    ) {
    }

    /**
     * Data for the dashboard_page template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $rows = $this->with_pictures([...$this->submitted_rows(), ...$this->missing_rows()], $output);
        $total = $this->listing->count();
        $pagingbar = new \paging_bar($total, $this->page, dashboard_query::PER_PAGE, $this->pageurl);
        $hasfiles = $this->listing->count_submitted() > 0;
        return [
            'filter' => $this->filter_data(),
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'canapprove' => (bool) array_filter(array_column($rows, 'selectable')),
            'totals' => $this->totals(),
            'formurl' => $this->pageurl->out(false),
            'sesskey' => sesskey(),
            'togglegroup' => self::TOGGLE_GROUP,
            'pagingbar' => $output->render($pagingbar),
            'downloads' => $total ? (new downloads($this->pageurl, $hasfiles))->export_for_template($output) : null,
        ];
    }

    /**
     * The filter form's choices.
     *
     * @return array
     */
    private function filter_data(): array {
        $courses = [[
            'id' => 0,
            'name' => get_string('allcourses', 'mod_documentcompliance'),
            'selected' => !$this->filter->courseid,
        ]];
        $activities = [[
            'id' => 0,
            'name' => get_string('allactivities', 'mod_documentcompliance'),
            'selected' => !$this->filter->activityid,
        ]];
        foreach ($this->scope->activities() as $activity) {
            $courses[$activity->course] ??= [
                'id' => $activity->course,
                'name' => $activity->coursename,
                'selected' => $activity->course === $this->filter->courseid,
            ];
            $activities[] = [
                'id' => $activity->id,
                'name' => $activity->coursename . ': ' . $activity->name,
                'selected' => $activity->id === $this->filter->activityid,
            ];
        }
        $students = [[
            'id' => 0,
            'name' => get_string('allstudents', 'mod_documentcompliance'),
            'selected' => !$this->filter->userid,
        ]];
        foreach ($this->students as $id => $name) {
            $students[] = ['id' => $id, 'name' => $name, 'selected' => $id === $this->filter->userid];
        }
        $statuses = [];
        foreach (document_state::all() as $value) {
            $statuses[] = [
                'value' => $value,
                'label' => document_state::label($value),
                'checked' => in_array($value, $this->filter->statuses, true),
            ];
        }
        $statuses[] = [
            'value' => dashboard_filter::NOT_SUBMITTED,
            'label' => get_string('notsubmitted', 'mod_documentcompliance'),
            'checked' => $this->filter->notsubmitted,
        ];
        return [
            'action' => (new moodle_url('/mod/documentcompliance/dashboard.php'))->out(false),
            'courses' => array_values($courses),
            'activities' => $activities,
            'statuses' => $statuses,
            'students' => $students,
            'images' => $this->filter->images,
        ];
    }

    /**
     * How many documents of each kind the filter finds, for the kinds it shows.
     *
     * @return string[]
     */
    private function totals(): array {
        $totals = [];
        if ($this->filter->statuses) {
            $totals[] = get_string('recordscount', 'mod_documentcompliance', $this->listing->count_submitted());
        }
        if ($this->filter->notsubmitted) {
            $totals[] = get_string('reportmissingcount', 'mod_documentcompliance', $this->listing->count_missing());
        }
        return $totals;
    }

    /**
     * Table rows for the submitted documents on this page.
     *
     * @return array[]
     */
    private function submitted_rows(): array {
        $documents = $this->listing->submitted($this->page, dashboard_query::PER_PAGE);
        $reportrows = report::rows_for($documents, $this->scope->activities());
        $rows = [];
        foreach ($documents as $document) {
            $row = $reportrows[$document->id];
            $url = (new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $document->id]))->out(false);
            $activity = $this->scope->activities()[(int) $document->documentcompliance];
            $rows[] = self::row($row, $activity, (int) $document->userid, document_state::of($document)) + [
                'id' => (int) $document->id,
                'lastmodified' => userdate($document->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                'reviewurl' => $url,
                'preview' => $this->filter->images
                    ? document_preview::data($activity->contextid, (int) $document->id, $url, self::COLUMNS) : null,
                'selectable' => $document->status === status::SUBMITTED && $this->scope->can_signoff($activity->id),
                'selectlabel' => get_string(
                    'selectdocument',
                    'mod_documentcompliance',
                    $row['student'] . ': ' . $row['documentname']
                ),
            ];
        }
        return $rows;
    }

    /**
     * Table rows for the documents not submitted on this page. There is nothing to open or approve.
     *
     * @return array[]
     */
    private function missing_rows(): array {
        $entries = $this->listing->missing($this->page, dashboard_query::PER_PAGE);
        return array_map(function (stdClass $entry): array {
            $activity = $this->scope->activities()[$entry->activityid];
            return self::row($entry->cells, $activity, $entry->userid, dashboard_filter::NOT_SUBMITTED) + [
                'id' => 0,
                'lastmodified' => '',
                'reviewurl' => null,
                'preview' => null,
                'selectable' => false,
                'selectlabel' => '',
            ];
        }, $entries);
    }

    /**
     * What both kinds of row have in common.
     *
     * @param string[] $cells Report row.
     * @param stdClass $activity The document's activity, from the scope.
     * @param int $userid Student.
     * @param string $status Status, or dashboard_filter::NOT_SUBMITTED.
     * @return array
     */
    private static function row(array $cells, stdClass $activity, int $userid, string $status): array {
        $keys = ['course', 'activity', 'student', 'requirement', 'status'];
        $profile = new moodle_url('/user/view.php', ['id' => $userid, 'course' => $activity->course]);
        return array_intersect_key($cells, array_flip($keys)) + [
            // Most documents are named after their requirement, which needn't be said twice.
            'documentname' => $cells['documentname'] === $cells['requirement'] ? '' : $cells['documentname'],
            'userid' => $userid,
            'studenturl' => $profile->out(false),
            'activityurl' => (new moodle_url('/mod/documentcompliance/view.php', ['id' => $activity->cmid]))->out(false),
            'badge' => status_badge::classes($status),
        ];
    }

    /**
     * Add each student's picture to their rows, reading all the students in one query.
     *
     * @param array[] $rows Table rows.
     * @param renderer_base $output Renderer.
     * @return array[]
     */
    private function with_pictures(array $rows, renderer_base $output): array {
        global $DB;
        $fields = \core_user\fields::for_userpic()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_list('user', 'id', array_unique(array_column($rows, 'userid')), '', $fields);
        // The name is beside the picture, so the picture needs neither a link nor a description.
        $options = ['size' => self::PICTURE_SIZE, 'link' => false, 'alttext' => false];
        return array_map(fn($row) => $row + [
            'picture' => isset($users[$row['userid']]) ? $output->user_picture($users[$row['userid']], $options) : '',
        ], $rows);
    }
}
