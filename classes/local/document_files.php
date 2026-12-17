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
 * A document's uploaded file and its preview.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use mod_documentcompliance\task\make_preview;
use stdClass;

/**
 * Stores and removes documents' uploaded files and their preview images, in one activity's context.
 *
 * @package    mod_documentcompliance
 */
class document_files {
    /**
     * Constructor.
     *
     * @param int $contextid The activity's context id.
     */
    public function __construct(
        /** @var int The activity's context id. */
        private readonly int $contextid,
    ) {
    }

    /**
     * Move the uploaded file from the form's draft area into the document's file area, and have its preview made.
     *
     * Does nothing when the form has no draft area (the file wasn't changed).
     *
     * @param stdClass $document Document record (with id).
     * @param stdClass $data Form data with documentfile, the draft item id.
     */
    public function save(stdClass $document, stdClass $data): void {
        if (empty($data->documentfile)) {
            return;
        }
        file_save_draft_area_files(
            $data->documentfile,
            $this->contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $document->id,
            document_manager::file_options()
        );
        // The old preview shows the old file: drop it now, and make the new one off the web request.
        preview_image::delete($this->contextid, (int) $document->id);
        $task = new make_preview();
        $task->set_custom_data(['contextid' => $this->contextid, 'documentid' => (int) $document->id]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * A document's uploaded file.
     *
     * @param int $documentid Document.
     * @param string[] $path Folders of the file's path, outermost first; empty for the top folder.
     * @param string $filename File name.
     * @return \stored_file|null Null when there is no such file (folders aren't files).
     */
    public function get(int $documentid, array $path, string $filename): ?\stored_file {
        $filepath = $path ? '/' . implode('/', $path) . '/' : '/';
        $file = get_file_storage()->get_file(
            $this->contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $documentid,
            $filepath,
            $filename
        );
        return $file && !$file->is_directory() ? $file : null;
    }

    /**
     * Delete a document's uploaded file and preview.
     *
     * @param int $documentid Document.
     */
    public function delete(int $documentid): void {
        get_file_storage()->delete_area_files($this->contextid, 'mod_documentcompliance', document_manager::FILEAREA, $documentid);
        preview_image::delete($this->contextid, $documentid);
    }

    /**
     * Delete every document's uploaded file and preview in the activity.
     */
    public function delete_all(): void {
        get_file_storage()->delete_area_files($this->contextid, 'mod_documentcompliance', document_manager::FILEAREA);
        preview_image::delete($this->contextid);
    }
}
