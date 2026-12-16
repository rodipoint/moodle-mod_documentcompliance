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
 * Tests for the layout of the PDF report.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(report_pdf::class)]
final class report_pdf_test extends \advanced_testcase {
    /**
     * A report entry.
     *
     * @param int $documentid Document, or 0 for a missing one.
     * @param array $cells Cells to set.
     * @param int $contextid Where its files are.
     * @return \stdClass
     */
    private static function entry(int $documentid = 0, array $cells = [], int $contextid = 0): \stdClass {
        $cells += ['student' => 'Łucja Öz', 'course' => 'Safety', 'requirement' => 'CPR', 'status' => 'Approved'];
        $cells += array_fill_keys(array_keys(report::columns()), '');
        return (object) ['documentid' => $documentid, 'contextid' => $contextid, 'cells' => $cells];
    }

    /**
     * Build a report and count its pages.
     *
     * @param array $groups Heading => entries.
     * @param bool $withimages Show the documents.
     * @return int
     */
    private function pages(array $groups, bool $withimages = false): int {
        $list = [];
        foreach ($groups as $heading => $entries) {
            $list[] = (object) ['heading' => $heading, 'entries' => $entries];
        }
        $pdf = (new report_pdf(compliance_report::BY_STUDENT, $withimages))->build($list, ['Run by: Tom Ray']);
        // Writing the PDF out discards its pages, so count them first.
        $pages = $pdf->getNumPages();
        $this->assertStringStartsWith('%PDF', $pdf->Output('', 'S'));
        return $pages;
    }

    /**
     * A cover, then each group on a new page; a long group runs on to more.
     */
    public function test_groups_start_pages(): void {
        $this->assertSame(1, $this->pages([]));
        $this->assertSame(3, $this->pages(['Ann' => [self::entry(1), self::entry()], 'Bea' => [self::entry()]]));
        $this->assertSame(3, $this->pages(['Ann' => array_fill(0, 60, self::entry(1))]));
    }

    /**
     * The longest comment a reviewer can leave is shortened, so its row fits on the page.
     */
    public function test_long_comment(): void {
        $entry = self::entry(1, ['signoffcomment' => str_repeat('A long explanation. ', 500)]);
        $this->assertSame(2, $this->pages(['Ann' => [$entry]]));
    }

    /**
     * With images, three cards share a page, a certificate takes one, and unreadable files get a note instead.
     */
    public function test_images(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $activity = $generator->create_module('documentcompliance', ['course' => $generator->create_course()->id]);
        $contextid = (int) \context_module::instance($activity->cmid)->id;
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $add = function (string $filename, int $width, int $height) use ($plugingenerator, $generator, $activity, $contextid) {
            $document = $plugingenerator->create_document([
                'documentcompliance' => $activity->id,
                'userid' => $generator->create_user()->id,
            ]);
            ob_start();
            imagepng(imagecreatetruecolor($width, $height));
            $content = ob_get_clean();
            $plugingenerator->create_document_file($document, $filename, $content);
            return self::entry((int) $document->id, [], $contextid);
        };
        $cards = array_map(fn($name) => $add($name, 1600, 1000), ['a.png', 'b.png', 'c.png', 'd.png']);
        $this->assertSame(2, $this->pages(['Ann' => array_slice($cards, 0, 3)], true));
        $this->assertSame(3, $this->pages(['Ann' => $cards], true));
        $certificates = [$add('e.png', 1100, 850), $add('f.png', 850, 1100)];
        $this->assertSame(3, $this->pages(['Ann' => $certificates], true));
        // Off unless asked for, and a note for a file that can't be shown.
        $this->assertSame(2, $this->pages(['Ann' => $certificates]));
        $this->assertSame(2, $this->pages(['Ann' => [$add('letter.docx', 10, 10), self::entry()]], true));
    }

    /**
     * Image pixels, space available and the size expected, in millimetres.
     *
     * @return array[]
     */
    public static function size_provider(): array {
        return [
            'card: three to a page' => [1586, 1000, 184, 200, 104.676, 66],
            'portrait certificate: full height' => [1200, 1600, 184, 200, 150, 200],
            'landscape certificate: full width' => [1600, 1200, 184, 200, 184, 138],
            'less height left by a long row' => [1200, 1600, 184, 100, 75, 100],
            'very wide: limited by the width' => [1700, 100, 184, 200, 184, 10.824],
            'few pixels: not blown up' => [72, 72, 184, 200, 25.4, 25.4],
        ];
    }

    /**
     * Images always fit whole and in proportion.
     *
     * @param int $width Pixels.
     * @param int $height Pixels.
     * @param float $maxwidth Available.
     * @param float $maxheight Available.
     * @param float $expectedwidth Millimetres.
     * @param float $expectedheight Millimetres.
     */
    #[DataProvider('size_provider')]
    public function test_image_size(
        int $width,
        int $height,
        float $maxwidth,
        float $maxheight,
        float $expectedwidth,
        float $expectedheight
    ): void {
        $size = report_pdf::image_size($width, $height, $maxwidth, $maxheight);
        $this->assertEqualsWithDelta([$expectedwidth, $expectedheight], $size, 0.01);
    }
}
