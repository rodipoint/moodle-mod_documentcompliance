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

use core_files\archive_writer;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for ZIP exports.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_exporter::class)]
final class document_exporter_test extends \advanced_testcase {
    /**
     * The ZIP holds each document's files in Course/Activity/Student folders and a formula-safe index.
     */
    public function test_write(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'EMT/101']);
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id, 'name' => 'Licenses']);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $document = $plugingenerator->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $student->id,
            'documentid' => '=SUM(A1)',
        ]);
        $plugingenerator->create_document_file($document, 'scan.pdf', 'scan');
        $nofile = $plugingenerator->create_document(['documentcompliance' => $activity->id, 'userid' => $student->id]);

        $scope = new dashboard_scope((int) $teacher->id);
        $entries = $this->export([$document->id => $document, $nofile->id => $nofile], $scope->activities());

        $folder = 'EMT101/Licenses/Ann Lee (' . $student->id . ')/';
        $this->assertSame('scan', $entries[$folder . $document->id . '-scan.pdf']);
        $this->assertCount(2, $entries);
        $index = $this->index_rows($entries);
        $this->assertSame(get_string('report_course', 'mod_documentcompliance'), $index[0][0]);
        $this->assertContains("'=SUM(A1)", $index[1]);
        $this->assertSame($folder . $document->id . '-scan.pdf', end($index[1]));
        $this->assertCount(3, $index);

        // Nothing is kept on the server.
        $this->assertFalse($DB->record_exists('files', ['component' => 'mod_documentcompliance', 'filearea' => 'export']));
    }

    /**
     * A file whose content is gone is left out and marked in the index; the rest is still exported.
     */
    public function test_write_missing_content(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $student = $generator->create_and_enrol($course, 'student');
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $document = $plugingenerator->create_document(['documentcompliance' => $activity->id, 'userid' => $student->id]);
        $plugingenerator->create_document_file($document, 'good.pdf', 'good');
        $lost = $plugingenerator->create_document(['documentcompliance' => $activity->id, 'userid' => $student->id]);
        $plugingenerator->create_document_file($lost, 'lost.pdf', 'content to lose');
        $hash = \file_storage::hash_from_string('content to lose');
        unlink($this->content_path($hash));

        $scope = new dashboard_scope((int) $teacher->id);
        $entries = $this->export([$document->id => $document, $lost->id => $lost], $scope->activities());

        $this->assertCount(2, $entries);
        $index = $this->index_rows($entries);
        $this->assertStringEndsWith('-good.pdf', end($index[1]));
        $this->assertStringEndsWith('-lost.pdf (file missing from the server)', end($index[2]));
    }

    /**
     * An export with no documents still has an index, with only its headings.
     */
    public function test_write_nothing(): void {
        $entries = $this->export([], []);
        $this->assertSame([document_exporter::INDEX_FILE], array_keys($entries));
        $this->assertCount(1, $this->index_rows($entries));
    }

    /**
     * Downloads are named after the time they were made.
     */
    public function test_filename(): void {
        $clock = $this->mock_clock_with_frozen(1750000000);
        $this->assertSame('documents-' . date('Ymd-His', 1750000000) . '.zip', (new document_exporter($clock))->filename());
    }

    /**
     * Where the test site keeps a file's content.
     *
     * @param string $hash Content hash.
     * @return string
     */
    private function content_path(string $hash): string {
        global $CFG;
        return "{$CFG->dataroot}/filedir/" . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . "/{$hash}";
    }

    /**
     * Export to a temporary file and unpack it into path => content.
     *
     * @param \stdClass[] $documents Documents.
     * @param \stdClass[] $activities Activities.
     * @return string[]
     */
    private function export(array $documents, array $activities): array {
        $archive = archive_writer::get_file_writer('export.zip', archive_writer::ZIP_WRITER);
        (new document_exporter(\core\di::get(\core\clock::class)))->write($archive, $documents, $activities);
        $dir = make_request_directory();
        get_file_packer('application/zip')->extract_to_pathname($archive->get_path_to_zip(), $dir);
        $entries = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $entries[substr($file->getPathname(), strlen($dir) + 1)] = file_get_contents($file->getPathname());
        }
        return $entries;
    }

    /**
     * The index's rows, headings first.
     *
     * @param string[] $entries Unpacked export.
     * @return array[]
     */
    private function index_rows(array $entries): array {
        $lines = explode("\n", trim($entries[document_exporter::INDEX_FILE]));
        return array_map(fn(string $line) => str_getcsv($line, ',', '"', ''), $lines);
    }
}
