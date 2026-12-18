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
 * Checks that an uploaded file's content matches its type.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_user;
use stored_file;

/**
 * Checks that an uploaded PDF or image really is one.
 *
 * Moodle's file picker accepts a file by its name alone, so a renamed or damaged file would be stored and only fail
 * when a reviewer opens it. PDFs and images are checked here because the plugin shows them; other accepted types
 * (word processor files) are downloaded as they are and aren't checked.
 *
 * @package    mod_documentcompliance
 */
class uploaded_file_check {
    /** @var string The bytes every PDF starts with. */
    private const PDF_SIGNATURE = '%PDF-';

    /**
     * What is wrong with the files in a file picker's draft area, if anything.
     *
     * @param int $userid The uploader, who owns the draft area.
     * @param int $draftitemid The draft area's item id.
     * @return string|null Identifier of the plugin string describing the problem: documentfilerequired when the area is
     *     empty, documentfileinvalid when a file isn't the PDF or image it claims to be. Null when the files are fine.
     */
    public static function draft_problem(int $userid, int $draftitemid): ?string {
        $files = get_file_storage()->get_area_files(
            context_user::instance($userid)->id,
            'user',
            'draft',
            $draftitemid,
            'id',
            false
        );
        if (!$files) {
            return 'documentfilerequired';
        }
        foreach ($files as $file) {
            if (!self::is_genuine($file)) {
                return 'documentfileinvalid';
            }
        }
        return null;
    }

    /**
     * Whether a file's content matches the type its name gives it.
     *
     * @param stored_file $file Uploaded file, typed by its name.
     * @return bool False for a PDF that doesn't start like one, or an image that can't be read as one.
     */
    public static function is_genuine(stored_file $file): bool {
        $mimetype = (string) $file->get_mimetype();
        if ($mimetype === 'application/pdf') {
            return self::starts_like_pdf($file);
        }
        if (str_starts_with($mimetype, 'image/')) {
            // Core reads the image's size: with GD for pictures, and by parsing the XML for SVG. GD raises a notice
            // when a file is too short to be an image; that file is reported as false, which is the answer here.
            return @$file->get_imageinfo() !== false;
        }
        return true;
    }

    /**
     * Whether a file starts with the PDF signature.
     *
     * @param stored_file $file File.
     * @return bool
     */
    private static function starts_like_pdf(stored_file $file): bool {
        $handle = $file->get_content_file_handle();
        if (!$handle) {
            return false;
        }
        $start = fread($handle, strlen(self::PDF_SIGNATURE));
        fclose($handle);
        return $start === self::PDF_SIGNATURE;
    }
}
