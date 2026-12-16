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
 * PDF report.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Lays out the compliance report as a portrait table, each student or course starting a new page.
 *
 * With images, each document's row is followed by a full-width row showing it. A document is always shown whole
 * and kept on the same page as its details.
 *
 * @package    mod_documentcompliance
 */
class report_pdf {
    /** @var string Font used throughout; it covers accented and non-Latin names. */
    private const FONT = 'freesans';

    /** @var int Page margin in millimetres. */
    private const MARGIN = 10;

    /** @var int Space in millimetres kept free at the foot of a page, for the page number. */
    private const FOOT = 14;

    /** @var float Text size of the table. */
    private const TEXT_SIZE = 7.5;

    /** @var int[] Column => width in millimetres, filling a portrait A4 page. 'group' is whichever of course and
     *      student isn't the page heading; 'reviewer' also holds the date and comment of the decision. */
    private const WIDTHS = [
        'group' => 28,
        'activity' => 25,
        'document' => 32,
        'documentid' => 20,
        'status' => 20,
        'issuedate' => 19,
        'expirationdate' => 19,
        'reviewer' => 27,
    ];

    /** @var int Longest reviewer's comment printed, so that one row can't fill a page. */
    private const MAX_COMMENT = 250;

    /** @var float Width to height from which a document is taken to be a wallet card (a bank card is 1.59, paper 1.41). */
    private const CARD_RATIO = 1.5;

    /** @var int Height in millimetres for cards: larger than life, with three to a page. */
    private const CARD_HEIGHT = 66;

    /** @var int Height in millimetres for certificates and other pages, most of the space on a page. */
    private const PAGE_HEIGHT = 200;

    /** @var int Space in millimetres around an image. */
    private const IMAGE_PADDING = 3;

    /** @var int Pixels per inch below which an image would look blurred, so is shown smaller instead. */
    private const MIN_DPI = 72;

    /** @var float Millimetres per inch. */
    private const MM_PER_INCH = 25.4;

    /** @var \pdf PDF being built. */
    private \pdf $pdf;

    /**
     * Constructor.
     *
     * @param string $groupby compliance_report::BY_STUDENT or BY_COURSE.
     * @param bool $withimages Whether to show each document under its details.
     */
    public function __construct(
        /** @var string How the report is grouped. */
        private readonly string $groupby,
        /** @var bool Whether to show the documents. */
        private readonly bool $withimages,
    ) {
    }

    /**
     * Build the PDF: a cover page, then each group from a new page.
     *
     * @param stdClass[] $groups Groups from {@see compliance_report::groups()}.
     * @param string[] $coverlines Lines describing the report (filters, who ran it, when).
     * @return \pdf
     */
    public function build(array $groups, array $coverlines): \pdf {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $this->pdf = new \pdf('P', 'mm', 'A4');
        $this->pdf->SetTitle(get_string('reportpdftitle', 'mod_documentcompliance'));
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(true);
        $this->pdf->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $this->pdf->SetFooterMargin(self::FOOT - 2);
        $this->add_cover($groups, $coverlines);

        // Page breaks are placed by hand, to keep a document's details and image together.
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->setCellPaddings(1, 0.8, 1, 0.8);
        foreach ($groups as $group) {
            $this->add_page($group->heading);
            foreach ($group->entries as $entry) {
                $this->add_entry($entry, $group->heading);
            }
        }
        return $this->pdf;
    }

    /**
     * Size to print an image at: whole, in proportion, and as large as suits the kind of document.
     *
     * @param int $pixelwidth Image width in pixels.
     * @param int $pixelheight Image height in pixels.
     * @param float $maxwidth Width available in millimetres.
     * @param float $maxheight Height available in millimetres.
     * @return float[] Width and height in millimetres.
     */
    public static function image_size(int $pixelwidth, int $pixelheight, float $maxwidth, float $maxheight): array {
        $target = $pixelwidth / $pixelheight >= self::CARD_RATIO ? self::CARD_HEIGHT : self::PAGE_HEIGHT;
        $scale = min(
            min($target, $maxheight) / $pixelheight,
            $maxwidth / $pixelwidth,
            self::MM_PER_INCH / self::MIN_DPI
        );
        return [$pixelwidth * $scale, $pixelheight * $scale];
    }

    /**
     * Add the cover page, which ends with how many documents are listed and missing.
     *
     * @param stdClass[] $groups Groups.
     * @param string[] $lines Lines describing the report.
     */
    private function add_cover(array $groups, array $lines): void {
        $entries = array_merge([], ...array_column($groups, 'entries'));
        $submitted = count(array_filter(array_column($entries, 'documentid')));
        $lines[] = get_string(
            'reportgroupedby',
            'mod_documentcompliance',
            get_string('report_' . $this->groupby, 'mod_documentcompliance')
        );
        $lines[] = get_string('recordscount', 'mod_documentcompliance', $submitted);
        $lines[] = get_string('reportmissingcount', 'mod_documentcompliance', count($entries) - $submitted);

        $this->pdf->AddPage();
        $this->pdf->SetFont(self::FONT, 'B', 20);
        $this->pdf->Cell(0, 20, get_string('reportpdftitle', 'mod_documentcompliance'), 0, 1, 'C');
        $this->pdf->SetFont(self::FONT, '', 12);
        foreach ($lines as $line) {
            $this->pdf->MultiCell(0, 8, $line, 0, 'L');
        }
    }

    /**
     * Start a page with a group's name and the column headings.
     *
     * @param string $heading Group name.
     */
    private function add_page(string $heading): void {
        $this->pdf->AddPage();
        $this->pdf->SetFont(self::FONT, 'B', 14);
        $this->pdf->Cell(0, 10, $heading, 0, 1, 'L', false, '', 1);

        $columns = report::columns();
        $columns['group'] = $columns[$this->groupby === compliance_report::BY_STUDENT ? 'course' : 'student'];
        $columns['document'] = get_string('document', 'mod_documentcompliance');
        $headings = array_map(fn($key) => $columns[$key], array_combine(array_keys(self::WIDTHS), array_keys(self::WIDTHS)));
        $this->pdf->SetFont(self::FONT, 'B', self::TEXT_SIZE);
        $this->pdf->SetFillColor(225, 230, 235);
        $this->add_row($headings, $this->row_height($headings));
        $this->pdf->SetFont(self::FONT, '', self::TEXT_SIZE);
    }

    /**
     * Add a document's details and, if wanted, its image, on a new page if they don't fit on this one.
     *
     * @param stdClass $entry Report entry.
     * @param string $heading Group name, for a new page.
     */
    private function add_entry(stdClass $entry, string $heading): void {
        $cells = $this->cells($entry->cells);
        $height = $this->row_height($cells);
        [$files, $path] = $this->withimages && $entry->documentid ? $this->image($entry) : [[], null];
        $imageheight = 0;
        $size = null;
        if ($path) {
            [$pixelwidth, $pixelheight] = getimagesize($path);
            $maxheight = self::PAGE_HEIGHT;
            // A long row leaves less room for the image on a fresh page.
            $tablestart = self::MARGIN + 20;
            $maxheight = min($maxheight, $this->bottom() - $tablestart - $height - 2 * self::IMAGE_PADDING);
            $size = self::image_size($pixelwidth, $pixelheight, array_sum(self::WIDTHS) - 2 * self::IMAGE_PADDING, $maxheight);
            $imageheight = $size[1] + 2 * self::IMAGE_PADDING;
        } else if ($files) {
            $imageheight = 6;
        }

        if ($this->pdf->GetY() + $height + $imageheight > $this->bottom()) {
            $this->add_page(get_string('reportcontinued', 'mod_documentcompliance', $heading));
        }
        // Missing documents stand out from the rest.
        $this->pdf->SetFillColor(...($entry->documentid ? [255, 255, 255] : [253, 236, 234]));
        $this->add_row($cells, $height);
        if ($size) {
            $this->add_image($path, $size, $imageheight);
            @unlink($path);
        } else if ($files) {
            $this->pdf->SetFont(self::FONT, 'I', self::TEXT_SIZE);
            $note = get_string('reportnoimage', 'mod_documentcompliance', implode(', ', $files));
            $this->pdf->Cell(array_sum(self::WIDTHS), $imageheight, $note, 1, 1, 'L', false, '', 1);
            $this->pdf->SetFont(self::FONT, '', self::TEXT_SIZE);
        }
    }

    /**
     * The text of each column.
     *
     * @param string[] $row Report row.
     * @return string[] Keyed as WIDTHS.
     */
    private function cells(array $row): array {
        $row['group'] = $row[$this->groupby === compliance_report::BY_STUDENT ? 'course' : 'student'];
        // The document's own name is only worth repeating when it says more than the requirement.
        $names = array_unique(array_filter([$row['requirement'], $row['documentname']], 'strlen'));
        $row['document'] = implode("\n", $names);
        $comment = shorten_text($row['signoffcomment'], self::MAX_COMMENT);
        $row['reviewer'] = implode("\n", array_filter([$row['reviewer'], $row['signofftime'], $comment], 'strlen'));
        return array_merge(self::WIDTHS, array_intersect_key($row, self::WIDTHS));
    }

    /**
     * Height of the tallest cell in a row, in the current font.
     *
     * @param string[] $cells Text keyed as WIDTHS.
     * @return float
     */
    private function row_height(array $cells): float {
        $heights = array_map(fn($key) => $this->pdf->getStringHeight(self::WIDTHS[$key], $cells[$key]), array_keys($cells));
        return max($heights);
    }

    /**
     * Draw a row of cells.
     *
     * @param string[] $cells Text keyed as WIDTHS.
     * @param float $height Row height.
     */
    private function add_row(array $cells, float $height): void {
        foreach ($cells as $key => $text) {
            $this->pdf->MultiCell(self::WIDTHS[$key], $height, $text, 1, 'L', true, 0);
        }
        $this->pdf->Ln($height);
    }

    /**
     * Draw the image row, with the image in the middle.
     *
     * @param string $path JPEG file.
     * @param float[] $size Width and height of the image.
     * @param float $rowheight Height of the row.
     */
    private function add_image(string $path, array $size, float $rowheight): void {
        [$width, $height] = $size;
        $top = $this->pdf->GetY();
        $rowwidth = array_sum(self::WIDTHS);
        $this->pdf->Rect(self::MARGIN, $top, $rowwidth, $rowheight);
        $left = self::MARGIN + ($rowwidth - $width) / 2;
        $this->pdf->Image($path, $left, $top + self::IMAGE_PADDING, $width, $height, 'JPG', '', '', false, 300, '', false, false, [
            'LTRB' => ['width' => 0.1, 'color' => [170, 170, 170]],
        ]);
        $this->pdf->SetDrawColor(0);
        $this->pdf->SetXY(self::MARGIN, $top + $rowheight);
    }

    /**
     * A document's files and an image of the first that can be shown.
     *
     * @param stdClass $entry Report entry.
     * @return array File names, and the path of a temporary JPEG or null.
     */
    private function image(stdClass $entry): array {
        $files = get_file_storage()->get_area_files(
            $entry->contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $entry->documentid,
            'sortorder, id',
            false
        );
        $path = null;
        foreach ($files as $file) {
            $path ??= preview_image::get($file)?->copy_content_to_temp() ?: null;
        }
        return [array_map(fn($file) => $file->get_filename(), $files), $path];
    }

    /**
     * Lowest point the table may reach on a page.
     *
     * @return float
     */
    private function bottom(): float {
        return $this->pdf->getPageHeight() - self::FOOT;
    }
}
