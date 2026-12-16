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

/**
 * Tests for downloading what a filter finds.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(report_download::class)]
final class report_download_test extends \advanced_testcase {
    /**
     * A download of one submitted document, with a risky ID, and one not submitted.
     *
     * @return report_download
     */
    private function download(): report_download {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $module = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $ann = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $generator->create_and_enrol($course, 'student', ['firstname' => 'Bea', 'lastname' => 'Moss']);
        $document = $generator->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $module->id,
            'userid' => $ann->id,
            'documentid' => '=1+1',
        ]);
        $activities = [(int) $module->id => (object) [
            'id' => (int) $module->id,
            'name' => 'Licenses',
            'course' => (int) $course->id,
            'coursename' => 'EMT',
            'cmid' => (int) $module->cmid,
            'contextid' => (int) \context_module::instance($module->cmid)->id,
        ]];
        $documents = [$document->id => $document];
        $report = new compliance_report($activities);
        $lines = ['Course: EMT', 'Showing: Submitted'];
        return new report_download($report, $activities, $documents, $report->missing($documents), $lines);
    }

    /**
     * Spreadsheets list both kinds of document, then the filter; every row has every column.
     */
    public function test_rows(): void {
        $rows = $this->download()->rows('excel');
        $this->assertSame(['Ann Lee', 'Bea Moss', '', '', ''], array_column($rows, 'student'));
        $this->assertSame(['EMT', 'EMT', '', 'Course: EMT', 'Showing: Submitted'], array_column($rows, 'course'));
        foreach ($rows as $row) {
            $this->assertSame(array_keys(report::columns()), array_keys($row));
        }
        $this->assertSame('=1+1', $rows[0]['documentid']);
    }

    /**
     * CSV cells can't be run as formulas, and JSON holds nothing but documents.
     */
    public function test_rows_by_format(): void {
        $download = $this->download();
        $this->assertSame("'=1+1", $download->rows('csv')[0]['documentid']);
        $this->assertCount(2, $download->rows('json'));
    }

    /**
     * The PDF has a cover and a page per student, upright.
     */
    public function test_pdf(): void {
        $pdf = $this->download()->pdf(compliance_report::BY_STUDENT, false, 'Tom Ray', 1750000000);
        $this->assertSame(3, $pdf->getNumPages());
        $this->assertGreaterThan($pdf->getPageWidth(), $pdf->getPageHeight());
    }
}
