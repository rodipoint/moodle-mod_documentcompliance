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

namespace mod_documentcompliance\local;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for turning uploads into images for the PDF report.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_image::class)]
final class document_image_test extends \advanced_testcase {
    /**
     * Store an upload.
     *
     * @param string $filename File name, which sets its type.
     * @param string $content File content.
     * @return \stored_file
     */
    private function upload(string $filename, string $content): \stored_file {
        $this->resetAfterTest();
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'mod_documentcompliance',
            'filearea' => 'document',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * A drawing with a red left half and a blue right half.
     *
     * @param int $width Width in pixels.
     * @param int $height Height in pixels.
     * @param callable $encode imagepng or imagejpeg.
     * @return string File content.
     */
    private static function drawing(int $width, int $height, callable $encode): string {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, 0xFF0000);
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, 0x0000FF);
        ob_start();
        $encode($image);
        return ob_get_clean();
    }

    /**
     * The sides of a result.
     *
     * @param string|null $path Result.
     * @return int[]
     */
    private function sides(?string $path): array {
        $this->assertNotNull($path);
        $size = getimagesize($path);
        $this->assertSame(IMAGETYPE_JPEG, $size[2]);
        return [$size[0], $size[1]];
    }

    /**
     * Images keep their shape: small ones their size too, large ones are reduced.
     */
    public function test_images(): void {
        $small = document_image::from_file($this->upload('small.png', self::drawing(300, 200, 'imagepng')), 1700);
        $this->assertSame([300, 200], $this->sides($small));
        $large = document_image::from_file($this->upload('large.png', self::drawing(3400, 1700, 'imagepng')), 1700);
        $this->assertSame([1700, 850], $this->sides($large));
    }

    /**
     * Transparent parts become white, not black.
     */
    public function test_transparency(): void {
        $image = imagecreatetruecolor(20, 20);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $path = document_image::from_file($this->upload('clear.png', ob_get_clean()), 1700);
        $this->assertSame(0xFFFFFF, imagecolorat(imagecreatefromjpeg($path), 10, 10) & 0xFFFFFF);
    }

    /**
     * EXIF orientations and which end the red half, drawn on the left, should be at.
     *
     * @return array[]
     */
    public static function orientation_provider(): array {
        return [
            'upright' => [1, [200, 100], [10, 50]],
            'upside down' => [3, [200, 100], [190, 50]],
            'needs a quarter turn clockwise' => [6, [100, 200], [50, 10]],
            'needs a quarter turn anticlockwise' => [8, [100, 200], [50, 190]],
        ];
    }

    /**
     * Phone photos are turned the right way up.
     *
     * @param int $orientation EXIF orientation.
     * @param int[] $sides Expected width and height.
     * @param int[] $red A point that should be red.
     */
    #[DataProvider('orientation_provider')]
    public function test_orientation(int $orientation, array $sides, array $red): void {
        $jpeg = self::drawing(200, 100, 'imagejpeg');
        // A minimal EXIF block holding only the orientation.
        $tiff = "MM\0\x2A" . pack('N', 8) . pack('n', 1) . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);
        $exif = "Exif\0\0" . $tiff;
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);

        $path = document_image::from_file($this->upload('photo.jpg', $jpeg), 1700);
        $this->assertSame($sides, $this->sides($path));
        $color = imagecolorat(imagecreatefromjpeg($path), ...$red);
        $this->assertGreaterThan(200, $color >> 16 & 0xFF);
        $this->assertLessThan(60, $color & 0xFF);
    }

    /**
     * Files that can't be shown: not a picture, or not what their name says.
     */
    public function test_unreadable(): void {
        global $CFG;
        $this->assertNull(document_image::from_file($this->upload('letter.docx', 'words'), 1700));
        $this->assertNull(document_image::from_file($this->upload('fake.png', 'not an image'), 1700));
        $this->assertNull(document_image::from_file($this->upload('fake.pdf', 'not a PDF'), 1700));
        $CFG->pathtogs = '';
        $this->assertNull(document_image::from_file($this->upload('nogs.pdf', '%PDF-1.4'), 1700));
    }

    /**
     * An image claiming too many pixels is refused before it is opened.
     */
    public function test_too_many_pixels(): void {
        $png = self::drawing(10, 10, 'imagepng');
        // The width and height follow the signature, length and chunk name.
        $png = substr_replace($png, pack('NN', 60000, 60000), 16, 8);
        $this->assertNull(document_image::from_file($this->upload('bomb.png', $png), 1700));
    }

    /**
     * The first page of a PDF is drawn, keeping the shape of what is on it.
     */
    public function test_pdf(): void {
        global $CFG;
        if (empty($CFG->pathtogs) || !is_executable($CFG->pathtogs)) {
            $this->markTestSkipped('Ghostscript is not installed.');
        }
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf('L', 'mm', [100, 50]);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        $pdf->Rect(0, 0, 100, 50, 'F', [], [255, 0, 0]);
        [$width, $height] = $this->sides(document_image::from_file($this->upload('card.pdf', $pdf->Output('', 'S')), 1700));
        $this->assertEqualsWithDelta(2, $width / $height, 0.02);
        $this->assertGreaterThan(1600, $width);
    }
}
