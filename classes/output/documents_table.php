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
 * A table of documents with their actions.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\permissions;
use moodle_url;
use renderer_base;
use stdClass;

/**
 * Lists documents with view, edit and delete links the viewer is allowed to use.
 *
 * Given the owners, it lists several people's documents and adds the reference and owner columns used by reviewers.
 *
 * @package    mod_documentcompliance
 */
class documents_table implements \renderable, \templatable {
    /** @var int Characters of the unique reference shown in the table. */
    private const REFERENCE_LENGTH = 8;

    /**
     * Constructor.
     *
     * @param stdClass[] $documents Documents to list.
     * @param permissions $permissions The viewer's permissions.
     * @param int[] $latestids Ids of each owner's latest document per set item (for delete rules).
     * @param stdClass[] $items The activity's set items, keyed by id, to name each document's requirement.
     * @param stdClass[]|null $owners Owner id => user when the documents belong to several people
     *     (adds the owner columns); null for the viewer's own documents.
     */
    public function __construct(
        /** @var stdClass[] Documents to list. */
        private readonly array $documents,
        /** @var permissions The viewer's permissions. */
        private readonly permissions $permissions,
        /** @var int[] Ids of each owner's latest document per set item. */
        private readonly array $latestids,
        /** @var stdClass[] Set items keyed by id. */
        private readonly array $items,
        /** @var array<int, stdClass>|null Owner id => user, or null for the viewer's own documents. */
        private readonly ?array $owners = null,
    ) {
    }

    /**
     * Data for the documents_table template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $dateformat = get_string('strftimedate', 'langconfig');
        $rows = [];
        foreach ($this->documents as $document) {
            $owner = $this->owners[$document->userid] ?? null;
            $state = document_state::for_document($document);
            $rows[] = [
                'reference' => \core_text::substr((string) $document->uniqueid, 0, self::REFERENCE_LENGTH),
                'owner' => $owner ? fullname($owner) : '',
                'requirement' => $this->requirement($document),
                'documentname' => $document->documentname,
                'status' => document_state::label($state),
                'badge' => status_badge::classes($state),
                'issuedate' => $document->issuedate ? userdate($document->issuedate, $dateformat) : '-',
                'expirationdate' => $document->expirationdate ? userdate($document->expirationdate, $dateformat) : '-',
                'actions' => $this->actions($document),
            ];
        }
        return [
            'everyone' => $this->owners !== null,
            'hasrows' => !empty($rows),
            'rows' => $rows,
        ];
    }

    /**
     * Links for the actions the viewer may take on a document.
     *
     * @param stdClass $document Document record.
     * @return array[] Each with url and label, and danger for one that deletes.
     */
    private function actions(stdClass $document): array {
        $actions = [[
            'url' => (new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $document->id]))->out(false),
            'label' => get_string('view', 'mod_documentcompliance'),
        ]];
        if ($this->permissions->can_edit($document)) {
            $actions[] = [
                'url' => (new moodle_url('/mod/documentcompliance/edit_document.php', ['id' => $document->id]))->out(false),
                'label' => get_string('edit'),
            ];
        }
        $islatest = in_array((int) $document->id, $this->latestids, true);
        if ($this->permissions->can_delete($document, $islatest)) {
            $actions[] = [
                'url' => (new moodle_url('/mod/documentcompliance/delete_document.php', ['id' => $document->id]))->out(false),
                'label' => get_string('delete'),
                'danger' => true,
            ];
        }
        return $actions;
    }

    /**
     * The name of the set item a document is for.
     *
     * @param stdClass $document Document record.
     * @return string
     */
    private function requirement(stdClass $document): string {
        $item = $this->items[(int) $document->itemid] ?? null;
        return $item ? format_string($item->name, true, ['escape' => false]) : '';
    }
}
