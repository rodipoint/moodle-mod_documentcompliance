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
 * A small, stored picture of an uploaded document.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use moodle_url;
use stored_file;

/**
 * Keeps one JPEG per uploaded file, shown in lists of documents and printed in the PDF report.
 *
 * Originals can be phone photos of several megabytes, and drawing a PDF takes a good part of a second, so neither is
 * repeated for every view. A preview is made when its document is uploaded, or else the first time it is needed.
 * It shows the same personal data as the original: serve it with the same checks and delete it at the same time.
 *
 * @package    mod_documentcompliance
 */
class preview_image {
    /** @var string File area holding previews, keyed by document id like the originals. */
    public const FILEAREA = 'preview';

    /** @var int Longest side in pixels: sharp on a high-density screen, and readable when printed on a full page. */
    public const MAX_SIDE = 1400;

    /** @var array<string, int> Types PHP may be able to read => its flag for each. Other images are shown as they are. */
    private const IMAGE_TYPES = [
        'image/jpeg' => IMG_JPG,
        'image/png' => IMG_PNG,
        'image/gif' => IMG_GIF,
        'image/webp' => IMG_WEBP,
        'image/bmp' => IMG_BMP,
    ];

    /**
     * Whether this server can make previews of a file's type.
     *
     * @param stored_file $file Uploaded file.
     * @return bool
     */
    public static function supports(stored_file $file): bool {
        $mimetype = (string) $file->get_mimetype();
        if ($mimetype === 'application/pdf') {
            return document_image::can_draw_pdfs();
        }
        return (bool) (imagetypes() & (self::IMAGE_TYPES[$mimetype] ?? 0));
    }

    /**
     * The preview of a file, made now if there is none yet.
     *
     * @param stored_file $file Uploaded file.
     * @return stored_file|null Null if no preview can be made of it.
     */
    public static function get(stored_file $file): ?stored_file {
        return self::find($file) ?? (self::supports($file) ? self::create($file) : null);
    }

    /**
     * The width and height of a file's preview, if it has been made.
     *
     * @param stored_file $file Uploaded file.
     * @return int[]|null
     */
    public static function size(stored_file $file): ?array {
        $preview = self::find($file);
        return $preview && preg_match('/-(\d+)x(\d+)\.jpg$/', $preview->get_filename(), $match)
            ? [(int) $match[1], (int) $match[2]] : null;
    }

    /**
     * Address of a file's preview. It names the content, so a browser may keep what it gets.
     *
     * @param stored_file $file Uploaded file, of a supported type.
     * @return string
     */
    public static function url(stored_file $file): string {
        return moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            'mod_documentcompliance',
            self::FILEAREA,
            $file->get_itemid(),
            '/',
            $file->get_contenthash() . '.jpg'
        )->out(false);
    }

    /**
     * The uploaded file that a preview's address names.
     *
     * @param int $contextid Activity context.
     * @param int $documentid Document.
     * @param string $filename Last part of the address.
     * @return stored_file|null
     */
    public static function original(int $contextid, int $documentid, string $filename): ?stored_file {
        $files = get_file_storage()->get_area_files(
            $contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $documentid,
            'sortorder, id',
            false
        );
        foreach ($files as $file) {
            if ($file->get_contenthash() . '.jpg' === $filename) {
                return $file;
            }
        }
        return null;
    }

    /**
     * The preview of the uploaded file that a preview's address names, made now if there isn't one yet.
     *
     * @param int $contextid Activity context.
     * @param int $documentid Document.
     * @param string $filename Last part of the address.
     * @return stored_file|null Null when the address names no file, or no preview can be made of it.
     */
    public static function for_address(int $contextid, int $documentid, string $filename): ?stored_file {
        $original = self::original($contextid, $documentid, $filename);
        return $original ? self::get($original) : null;
    }

    /**
     * Delete previews, when their documents are deleted or replaced.
     *
     * @param int $contextid Activity context.
     * @param int|null $documentid Document, or null for all the activity's.
     */
    public static function delete(int $contextid, ?int $documentid = null): void {
        get_file_storage()->delete_area_files($contextid, 'mod_documentcompliance', self::FILEAREA, $documentid ?? false);
    }

    /**
     * The stored preview of a file.
     *
     * @param stored_file $file Uploaded file.
     * @return stored_file|null
     */
    private static function find(stored_file $file): ?stored_file {
        $previews = get_file_storage()->get_area_files(
            $file->get_contextid(),
            'mod_documentcompliance',
            self::FILEAREA,
            $file->get_itemid(),
            'id',
            false
        );
        foreach ($previews as $preview) {
            if (str_starts_with($preview->get_filename(), $file->get_contenthash() . '-')) {
                return $preview;
            }
        }
        return null;
    }

    /**
     * Make and store a file's preview, with its size in its name.
     *
     * @param stored_file $file Uploaded file.
     * @return stored_file|null Null if the file can't be read.
     */
    private static function create(stored_file $file): ?stored_file {
        $path = document_image::from_file($file, self::MAX_SIDE);
        if ($path === null) {
            return null;
        }
        [$width, $height] = getimagesize($path);
        try {
            return get_file_storage()->create_file_from_pathname([
                'contextid' => $file->get_contextid(),
                'component' => 'mod_documentcompliance',
                'filearea' => self::FILEAREA,
                'itemid' => $file->get_itemid(),
                'filepath' => '/',
                'filename' => $file->get_contenthash() . "-{$width}x{$height}.jpg",
                'userid' => $file->get_userid(),
            ], $path);
        } catch (\stored_file_creation_exception $e) {
            // Another request made it at the same moment.
            return self::find($file);
        } finally {
            @unlink($path);
        }
    }
}
