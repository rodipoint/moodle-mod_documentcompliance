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

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\preview_image;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for a document's image under its row.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_preview::class)]
final class document_preview_test extends \advanced_testcase {
    /**
     * Images and PDFs are shown, other files are named, and a document without files has no preview.
     */
    public function test_data(): void {
        global $CFG, $PAGE;
        $this->resetAfterTest();
        // Without Ghostscript the browser draws the PDFs.
        $CFG->pathtogs = '';
        $generator = $this->getDataGenerator();
        $module = $generator->create_module('documentcompliance', ['course' => $generator->create_course()->id]);
        $contextid = (int) \context_module::instance($module->cmid)->id;
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $preview = function (?string $filename) use ($plugingenerator, $generator, $module, $contextid): ?array {
            $document = $plugingenerator->create_document([
                'documentcompliance' => $module->id,
                'userid' => $generator->create_user()->id,
            ]);
            if ($filename) {
                $plugingenerator->create_document_file($document, $filename);
            }
            return document_preview::data($contextid, (int) $document->id, 'https://example.com/review', 9);
        };
        $this->assertNull($preview(null));
        $image = $preview('card.png');
        $this->assertSame([true, false], [$image['isimage'], $image['ispdf']]);
        $this->assertStringContainsString('/mod_documentcompliance/preview/', $image['url']);
        $this->assertNull($image['width']);
        $this->assertStringContainsString('/mod_documentcompliance/document/', $preview('drawing.svg')['url']);
        $this->assertStringContainsString('scan.tiff', $preview('scan.tiff')['note']);
        $pdf = $preview('scan.pdf');
        $this->assertSame([false, true], [$pdf['isimage'], $pdf['ispdf']]);
        $this->assertStringContainsString('/mod_documentcompliance/document/', $pdf['url']);
        $other = $preview('letter.docx');
        $this->assertStringContainsString('letter.docx', $other['note']);

        $PAGE->set_url('/mod/documentcompliance/dashboard.php');
        $output = $PAGE->get_renderer('mod_documentcompliance');
        $html = $output->render_from_template('mod_documentcompliance/document_preview', $image);
        $this->assertStringContainsString('alt="card.png"', $html);
        // The preview is only the cell's content: the report and the dashboard each wrap it in a full-width row.
        $this->assertStringNotContainsString('<td', $html);
        $row = '/<tr class="mod-documentcompliance-preview">\s*<td colspan="9"><a href="https:\/\/example\.com\/review"><img /';
        foreach (['report_page', 'dashboard_page'] as $template) {
            $page = $output->render_from_template('mod_documentcompliance/' . $template, [
                'hasrows' => true,
                'rows' => [['cells' => [], 'preview' => $image]],
            ]);
            $this->assertMatchesRegularExpression($row, $page, $template);
        }
        $html = $output->render_from_template('mod_documentcompliance/document_preview', $pdf);
        $this->assertStringContainsString('data-region="mod_documentcompliance-pdf-preview"', $html);
    }

    /**
     * Once a preview has been made, the page knows how large it will be shown.
     *
     * @param int[] $size Size of the upload.
     * @param int[] $shown Size it is shown at.
     */
    #[DataProvider('size_provider')]
    public function test_size(array $size, array $shown): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $module = $generator->create_module('documentcompliance', ['course' => $generator->create_course()->id]);
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $document = $plugingenerator->create_document([
            'documentcompliance' => $module->id,
            'userid' => $generator->create_user()->id,
        ]);
        ob_start();
        imagepng(imagecreatetruecolor(...$size));
        $file = $plugingenerator->create_document_file($document, 'card.png', ob_get_clean());
        preview_image::get($file);

        $data = document_preview::data((int) $file->get_contextid(), (int) $document->id, 'https://example.com/review', 9);
        $this->assertSame($shown, [$data['width'], $data['height']]);
    }

    /**
     * Uploads and the sizes they are shown at.
     *
     * @return array[]
     */
    public static function size_provider(): array {
        return [
            'tall' => [[500, 1000], [192, 384]],
            'wide' => [[1400, 350], [768, 192]],
            'small' => [[100, 50], [100, 50]],
        ];
    }
}
