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
 * Turns an uploaded document into an image.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stored_file;

/**
 * Makes a JPEG of an uploaded image, or of the first page of an uploaded PDF, ready to show or print.
 *
 * Images are turned the right way up, put on white and reduced, so a report with many phone photos stays small.
 * PDF pages are drawn by Ghostscript, at the path Moodle already uses for annotating assignments. Students supply
 * these files, so both are limited in size, and Ghostscript runs in safe mode, without a shell and with a time limit.
 *
 * @package    mod_documentcompliance
 */
class document_image {
    /** @var int Most pixels an uploaded image may have; opening one takes about four bytes for each. */
    private const MAX_PIXELS = 60000000;

    /** @var int JPEG quality of the result. */
    private const QUALITY = 85;

    /** @var float Seconds Ghostscript may take over one page. */
    private const PDF_TIMEOUT = 20.0;

    /** @var int[] EXIF orientation => degrees to turn the image anticlockwise. */
    private const ROTATIONS = [3 => 180, 6 => 270, 8 => 90];

    /**
     * Make a JPEG of a file.
     *
     * @param stored_file $file Uploaded file.
     * @param int $maxside Longest side of the result in pixels.
     * @return string|null Path of a temporary JPEG the caller should delete, or null if the file can't be shown.
     */
    public static function from_file(stored_file $file, int $maxside): ?string {
        $ispdf = $file->get_mimetype() === 'application/pdf';
        $isimage = str_starts_with((string) $file->get_mimetype(), 'image/');
        if ((!$ispdf && !$isimage) || !get_file_storage()->get_file_system()->is_file_readable_remotely_by_storedfile($file)) {
            return null;
        }
        $dir = make_request_directory();
        $source = $dir . '/source';
        $file->copy_content_to($source);
        $image = $ispdf ? self::open_pdf($source, $dir . '/page.png', $maxside) : self::open_image($source);
        @unlink($source);
        if (!$image) {
            return null;
        }
        $path = $dir . '/image.jpg';
        return imagejpeg(self::reduce($image, $maxside), $path, self::QUALITY) ? $path : null;
    }

    /**
     * Whether this server has Ghostscript, which draws the PDFs.
     *
     * @return bool
     */
    public static function can_draw_pdfs(): bool {
        global $CFG;
        return !empty($CFG->pathtogs) && is_executable($CFG->pathtogs);
    }

    /**
     * Open an image the right way up.
     *
     * @param string $path Image file.
     * @return \GdImage|null Null if it isn't an image PHP can read or is too large.
     */
    private static function open_image(string $path): ?\GdImage {
        $size = @getimagesize($path);
        if (!$size || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }
        raise_memory_limit(MEMORY_HUGE);
        $image = @imagecreatefromstring(file_get_contents($path));
        if (!$image) {
            return null;
        }
        $orientation = 0;
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            // Phones store photos sideways with a note of which way is up.
            $orientation = (int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 0);
        }
        return isset(self::ROTATIONS[$orientation]) ? imagerotate($image, self::ROTATIONS[$orientation], 0) : $image;
    }

    /**
     * Draw the first page of a PDF.
     *
     * The page is fitted to a square, so one claiming to be enormous can't use up the memory, and the white
     * left around it is trimmed.
     *
     * @param string $path PDF file.
     * @param string $output Where to put the drawing.
     * @param int $side Longest side in pixels.
     * @return \GdImage|null Null without Ghostscript or if it can't read the file.
     */
    private static function open_pdf(string $path, string $output, int $side): ?\GdImage {
        global $CFG;
        if (!self::can_draw_pdfs()) {
            return null;
        }
        $drawn = self::run([
            $CFG->pathtogs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=png16m', '-dFirstPage=1', '-dLastPage=1',
            '-dUseCropBox', '-dPDFFitPage', "-g{$side}x{$side}", '-r150', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
            '-sOutputFile=' . $output, '-f', $path,
        ]);
        $page = $drawn && is_readable($output) ? @imagecreatefrompng($output) : false;
        @unlink($output);
        if (!$page) {
            return null;
        }
        return imagecropauto($page, IMG_CROP_THRESHOLD, 0.01, imagecolorallocate($page, 255, 255, 255)) ?: $page;
    }

    /**
     * Run a program without a shell, stopping it if it takes too long.
     *
     * @param string[] $command Program and arguments.
     * @return bool Whether it finished successfully.
     */
    private static function run(array $command): bool {
        $null = ['file', '/dev/null', 'w'];
        $process = proc_open($command, [['file', '/dev/null', 'r'], $null, $null], $pipes);
        // Every descriptor is a file, so proc_open() opens no pipes: $pipes is only there because the call requires it.
        unset($pipes);
        if (!$process) {
            return false;
        }
        $deadline = microtime(true) + self::PDF_TIMEOUT;
        do {
            usleep(10000);
            $state = proc_get_status($process);
        } while ($state['running'] && microtime(true) < $deadline);
        if ($state['running']) {
            proc_terminate($process, 9);
        }
        proc_close($process);
        return !$state['running'] && $state['exitcode'] === 0;
    }

    /**
     * Put an image on white, no larger than wanted.
     *
     * @param \GdImage $image Image.
     * @param int $maxside Longest side in pixels.
     * @return \GdImage
     */
    private static function reduce(\GdImage $image, int $maxside): \GdImage {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $maxside / max($width, $height));
        $newwidth = max(1, (int) round($width * $scale));
        $newheight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($newwidth, $newheight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newwidth, $newheight, $width, $height);
        return $canvas;
    }
}
