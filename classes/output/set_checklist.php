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
 * A student's progress through the activity's document set.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\permissions;
use mod_documentcompliance\local\status;
use moodle_url;
use renderer_base;
use stdClass;

/**
 * One row per document in the set: whether it's required, the state of the student's document that counts and of
 * any renewal they have started, and the action they can take next (upload, edit, or upload a new copy).
 *
 * @package    mod_documentcompliance
 */
class set_checklist implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param stdClass[] $items Set items in display order.
     * @param stdClass[] $progress The student's documents per item id, from {@see document_manager::progress_for_user()}.
     * @param permissions $permissions The student's permissions.
     * @param int $cmid Course module id.
     */
    public function __construct(
        /** @var stdClass[] Set items in display order. */
        private readonly array $items,
        /** @var stdClass[] The student's documents per item id: current and inprogress. */
        private readonly array $progress,
        /** @var permissions The student's permissions. */
        private readonly permissions $permissions,
        /** @var int Course module id. */
        private readonly int $cmid,
    ) {
    }

    /**
     * Data for the set_checklist template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $dateformat = get_string('strftimedate', 'langconfig');
        $rows = [];
        foreach ($this->items as $item) {
            $rows[] = $this->row($item, $dateformat);
        }
        return ['rows' => $rows, 'summary' => self::summary($rows)];
    }

    /**
     * One item's row: its status, any renewal under way, and what the student can do next.
     *
     * @param stdClass $item Set item.
     * @param string $dateformat Format for the expiration date.
     * @return array
     */
    private function row(stdClass $item, string $dateformat): array {
        $current = $this->progress[(int) $item->id]->current ?? null;
        $inprogress = $this->progress[(int) $item->id]->inprogress ?? null;
        $document = $current ?? $inprogress;
        $state = $document ? document_state::for_document($document) : null;
        return [
            'name' => format_string($item->name, true, ['escape' => false]),
            'required' => !empty($item->required),
            'status' => $state ? document_state::label($state) : get_string('notsubmitted', 'mod_documentcompliance'),
            'badge' => status_badge::classes((string) $state),
            'done' => $current && $state !== status::EXPIRED,
            'expirationdate' => $document && $document->expirationdate ? userdate($document->expirationdate, $dateformat) : '',
            'actions' => $this->actions($item, $current, $inprogress),
        ] + self::renewal($current, $inprogress);
    }

    /**
     * The status of a renewal under way: a new copy submitted while the current document still counts.
     *
     * @param stdClass|null $current The student's document that counts.
     * @param stdClass|null $inprogress The document they are working on.
     * @return array renewal (status label) and renewalbadge (badge classes), both null when there is no renewal.
     */
    private static function renewal(?stdClass $current, ?stdClass $inprogress): array {
        if (!$current || !$inprogress) {
            return ['renewal' => null, 'renewalbadge' => null];
        }
        $state = document_state::for_document($inprogress);
        return ['renewal' => document_state::label($state), 'renewalbadge' => status_badge::classes($state)];
    }

    /**
     * How many of the required documents the student has provided, for the progress bar above the list.
     *
     * @param array[] $rows Checklist rows.
     * @return array|null done, total and percent; null when nothing is required.
     */
    private static function summary(array $rows): ?array {
        $required = array_filter($rows, fn($row) => $row['required']);
        if (!$required) {
            return null;
        }
        $done = count(array_filter($required, fn($row) => $row['done']));
        $total = count($required);
        return [
            'text' => get_string('requiredprogress', 'mod_documentcompliance', (object) ['done' => $done, 'total' => $total]),
            'percent' => (int) round(100 * $done / $total),
            'complete' => $done === $total,
        ];
    }

    /**
     * Links for what the student can do next with an item.
     *
     * @param stdClass $item Set item.
     * @param stdClass|null $current The student's document that counts.
     * @param stdClass|null $inprogress The document they are working on, which is a renewal if there is a current one.
     * @return array[] Each with url and label.
     */
    private function actions(stdClass $item, ?stdClass $current, ?stdClass $inprogress): array {
        $actions = [];
        if ($current) {
            $actions[] = $this->link('view_document', ['id' => $current->id], get_string('view', 'mod_documentcompliance'));
        }
        if ($inprogress) {
            $label = get_string($current ? 'viewrenewal' : 'view', 'mod_documentcompliance');
            $actions[] = $this->link('view_document', ['id' => $inprogress->id], $label);
            if ($this->permissions->can_edit($inprogress)) {
                $label = $current ? get_string('editrenewal', 'mod_documentcompliance') : get_string('edit');
                $actions[] = $this->link('edit_document', ['id' => $inprogress->id], $label);
            }
        } else if ($this->permissions->can_submit()) {
            $label = get_string($current ? 'uploadnewcopy' : 'uploaddocument', 'mod_documentcompliance');
            $actions[] = $this->link('add_document', ['id' => $this->cmid, 'itemid' => $item->id], $label) + ['primary' => true];
        }
        return $actions;
    }

    /**
     * A link to one of the plugin's pages.
     *
     * @param string $page Page name without .php.
     * @param array $params URL parameters.
     * @param string $label Link text.
     * @return array url and label.
     */
    private function link(string $page, array $params, string $label): array {
        return ['url' => (new moodle_url("/mod/documentcompliance/{$page}.php", $params))->out(false), 'label' => $label];
    }
}
