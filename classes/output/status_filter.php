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
 * Filter for documents by status and owner.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\document_state;
use moodle_url;
use renderer_base;

/**
 * A GET form with a checkbox per document state and a choice of owner.
 *
 * @package    mod_documentcompliance
 */
class status_filter implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param moodle_url $action Page the form submits to; its parameters become hidden fields.
     * @param string[] $selected States currently shown.
     * @param array $students User id => name.
     * @param int $studentid Selected owner, or 0 for everyone.
     * @param dashboard_filter|null $report Report filter, to also offer documents not submitted and images.
     */
    public function __construct(
        /** @var moodle_url Page the form submits to. */
        private readonly moodle_url $action,
        /** @var string[] States currently shown. */
        private readonly array $selected,
        /** @var array<int, string> User id => name. */
        private readonly array $students,
        /** @var int Selected owner, or 0 for everyone. */
        private readonly int $studentid,
        /** @var dashboard_filter|null Report filter, to also offer documents not submitted and images. */
        private readonly ?dashboard_filter $report = null,
    ) {
    }

    /**
     * Data for the status_filter template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $hidden = [];
        foreach ($this->action->params() as $name => $value) {
            $hidden[] = ['name' => $name, 'value' => $value];
        }
        $statuses = [];
        foreach (document_state::all() as $value) {
            $statuses[] = [
                'value' => $value,
                'label' => document_state::label($value),
                'checked' => in_array($value, $this->selected, true),
            ];
        }
        if ($this->report) {
            $statuses[] = [
                'value' => dashboard_filter::NOT_SUBMITTED,
                'label' => get_string('notsubmitted', 'mod_documentcompliance'),
                'checked' => $this->report->notsubmitted,
            ];
        }
        $students = [[
            'id' => 0,
            'name' => get_string('allstudents', 'mod_documentcompliance'),
            'selected' => $this->studentid === 0,
        ]];
        foreach ($this->students as $id => $name) {
            $students[] = ['id' => $id, 'name' => $name, 'selected' => $id === $this->studentid];
        }
        return [
            'action' => $this->action->out_omit_querystring(),
            'hidden' => $hidden,
            'statuses' => $statuses,
            'students' => $students,
            'offerimages' => $this->report !== null,
            'images' => (bool) $this->report?->images,
            'uniqid' => \html_writer::random_id('documentcompliance-filter'),
        ];
    }
}
