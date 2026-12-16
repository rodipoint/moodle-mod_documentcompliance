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
 * A document's image, under its row in a table.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\preview_image;
use stored_file;

/**
 * Data for the document_preview template: the first of a document's files that a browser can show.
 *
 * Without Ghostscript on the server, PDFs are drawn by the mod_documentcompliance/pdfviewer module's initPreviews().
 *
 * @package    mod_documentcompliance
 */
class document_preview {
    /** @var int Most pixels an image is shown high; also in styles.css and amd/src/pdfviewer.js. */
    private const MAX_HEIGHT = 384;

    /** @var int Most pixels an image is shown wide. */
    private const MAX_WIDTH = 768;

    /** @var string[] Images that every browser shows, for when there is no preview. */
    private const BROWSER_IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/svg+xml'];

    /**
     * Template data for a document.
     *
     * @param int $contextid Its activity's context.
     * @param int $documentid Document id.
     * @param string $link Page opened by clicking the image.
     * @param int $colspan Columns in the table.
     * @return array|null Null if it has no files.
     */
    public static function data(int $contextid, int $documentid, string $link, int $colspan): ?array {
        $files = get_file_storage()->get_area_files(
            $contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $documentid,
            'sortorder, id',
            false
        );
        if (!$files) {
            return null;
        }
        $data = ['link' => $link, 'colspan' => $colspan, 'isimage' => false, 'ispdf' => false, 'note' => null];
        foreach ($files as $file) {
            $shown = self::shown($file);
            if ($shown) {
                return $shown + ['filename' => $file->get_filename()] + $data;
            }
        }
        $names = implode(', ', array_map(fn($file) => $file->get_filename(), $files));
        return ['note' => get_string('reportnoimage', 'mod_documentcompliance', $names)] + $data;
    }

    /**
     * How to show a file: by its preview if the server can make one, or else the file itself if a browser can show it.
     *
     * @param stored_file $file Uploaded file.
     * @return array|null Template data, or null if it can't be shown.
     */
    private static function shown(stored_file $file): ?array {
        if (preview_image::supports($file)) {
            [$width, $height] = self::shown_size(preview_image::size($file) ?? [0, 0]);
            return ['url' => preview_image::url($file), 'isimage' => true, 'width' => $width, 'height' => $height];
        }
        $url = document_page::file_url($file, false);
        if (in_array($file->get_mimetype(), self::BROWSER_IMAGES, true)) {
            return ['url' => $url, 'isimage' => true, 'width' => null, 'height' => null];
        }
        return $file->get_mimetype() === 'application/pdf' ? ['url' => $url, 'ispdf' => true] : null;
    }

    /**
     * The size an image is shown at, so that the page can leave room for it before it arrives.
     *
     * @param int[] $size Width and height of the image, or zeros if not known yet.
     * @return array Width and height, or nulls.
     */
    private static function shown_size(array $size): array {
        [$width, $height] = $size;
        if (!$width || !$height) {
            return [null, null];
        }
        $scale = min(1, self::MAX_HEIGHT / $height, self::MAX_WIDTH / $width);
        return [(int) round($width * $scale), (int) round($height * $scale)];
    }
}
