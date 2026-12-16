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
 * The activity's main page.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use moodle_url;
use renderer_base;

/**
 * The activity page: the add form, the viewer's documents and,
 * for reviewers, everyone's documents.
 *
 * Each section is optional; the page script decides which the viewer may see.
 *
 * @package    mod_documentcompliance
 */
class view_page implements \renderable, \templatable {
    /** @var set_checklist|null The viewer's progress through the document set. */
    private ?set_checklist $checklist = null;

    /** @var array[] Links for reviewers to upload each set item for someone: name, url. */
    private array $uploadlinks = [];

    /** @var documents_table|null The viewer's own documents. */
    private ?documents_table $mydocuments = null;

    /** @var status_filter|null Reviewer's filter. */
    private ?status_filter $filter = null;

    /** @var documents_table|null Everyone's documents, for reviewers. */
    private ?documents_table $alldocuments = null;

    /**
     * Show the viewer's progress through the document set.
     *
     * @param set_checklist $checklist Their checklist.
     * @return self
     */
    public function with_checklist(set_checklist $checklist): self {
        $this->checklist = $checklist;
        return $this;
    }

    /**
     * Add a link to upload one set item on someone's behalf.
     *
     * @param string $name Set item name.
     * @param moodle_url $url Upload page.
     * @return self
     */
    public function with_upload_link(string $name, moodle_url $url): self {
        $this->uploadlinks[] = ['name' => $name, 'url' => $url->out(false)];
        return $this;
    }

    /**
     * Show the viewer's own documents.
     *
     * @param documents_table $table Their documents.
     * @return self
     */
    public function with_my_documents(documents_table $table): self {
        $this->mydocuments = $table;
        return $this;
    }

    /**
     * Show everyone's documents with a filter.
     *
     * @param status_filter $filter Filter form.
     * @param documents_table $table Filtered documents.
     * @return self
     */
    public function with_all_documents(status_filter $filter, documents_table $table): self {
        $this->filter = $filter;
        $this->alldocuments = $table;
        return $this;
    }

    /**
     * Data for the view_page template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'checklist' => $this->checklist?->export_for_template($output),
            'uploadlinks' => $this->uploadlinks,
            'hasuploadlinks' => !empty($this->uploadlinks),
            'mydocuments' => $this->mydocuments?->export_for_template($output),
            'filter' => $this->filter?->export_for_template($output),
            'alldocuments' => $this->alldocuments?->export_for_template($output),
        ];
    }
}
