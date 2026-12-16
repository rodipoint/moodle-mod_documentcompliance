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
 * Ad-hoc task making the previews of an uploaded document.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\task;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\preview_image;

/**
 * Makes previews ahead of the first reviewer who opens the list, so that they don't wait for them.
 *
 * Custom data: contextid, documentid.
 *
 * @package    mod_documentcompliance
 */
class make_preview extends \core\task\adhoc_task {
    /**
     * Make the previews. Does nothing if the document was deleted since this was queued.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $files = get_file_storage()->get_area_files(
            (int) $data->contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            (int) $data->documentid,
            'sortorder, id',
            false
        );
        array_map(preview_image::get(...), $files);
    }
}
