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
 * ZIP exports of documents and their uploaded files.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use core\clock;
use core_files\archive_writer;
use stored_file;

/**
 * Writes documents' uploaded files to a ZIP, in Course/Activity/Student folders, with an index.csv of their details.
 *
 * The caller supplies the archive, normally one streamed straight to the browser, so no copy of other people's
 * documents is kept on the server.
 *
 * Folder and file names come from course, activity and user names, so each is passed through
 * clean_filename(); the CSV cells are made formula-safe.
 *
 * @package    mod_documentcompliance
 */
class document_exporter {
    /** @var string Name of the details file in the ZIP. */
    public const INDEX_FILE = 'index.csv';

    /**
     * Constructor.
     *
     * @param clock $clock Source of the current time.
     */
    public function __construct(
        /** @var clock Source of the current time. */
        private readonly clock $clock,
    ) {
    }

    /**
     * Name for an export downloaded now.
     *
     * @return string
     */
    public function filename(): string {
        return 'documents-' . date('Ymd-His', $this->clock->time()) . '.zip';
    }

    /**
     * Write the documents' files and the index to an archive, and finish it.
     *
     * Part of the archive may already be with the browser, so a file whose content is missing from the server
     * can't stop the export: it is left out and marked in the index, which is written last.
     *
     * @param archive_writer $archive Archive to write to.
     * @param \stdClass[] $documents Documents to export, already limited to what the requester may see.
     * @param \stdClass[] $activities Activity id => activity from {@see dashboard_scope::activities()}.
     */
    public function write(archive_writer $archive, array $documents, array $activities): void {
        $filesystem = get_file_storage()->get_file_system();
        $rows = report::rows_for($documents, $activities);
        $index = [];
        foreach ($documents as $document) {
            $activity = $activities[(int) $document->documentcompliance];
            $folder = self::folder($rows[$document->id], (int) $document->userid);
            $paths = [];
            foreach ($this->uploaded_files($activity->contextid, (int) $document->id) as $file) {
                $path = $folder . clean_filename($document->id . '-' . $file->get_filename());
                if ($filesystem->is_file_readable_remotely_by_storedfile($file)) {
                    $archive->add_file_from_stored_file($path, $file);
                    $paths[] = $path;
                } else {
                    $paths[] = get_string('exportfilemissing', 'mod_documentcompliance', $path);
                }
            }
            $index[] = $rows[$document->id] + ['files' => implode("\n", $paths)];
        }
        $archive->add_file_from_string(self::INDEX_FILE, self::csv($index));
        $archive->finish();
    }

    /**
     * The folder a document's files go in: Course/Activity/Student (id)/.
     *
     * @param array $row The document's report row.
     * @param int $userid Owner, added to the name so two students with the same name stay apart.
     * @return string
     */
    private static function folder(array $row, int $userid): string {
        $parts = [$row['course'], $row['activity'], $row['student'] . ' (' . $userid . ')'];
        return implode('/', array_map(fn(string $part) => clean_filename($part) ?: '_', $parts)) . '/';
    }

    /**
     * A document's uploaded files.
     *
     * @param int $contextid Its activity's context id.
     * @param int $documentid Document id.
     * @return stored_file[]
     */
    private function uploaded_files(int $contextid, int $documentid): array {
        return get_file_storage()->get_area_files(
            $contextid,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $documentid,
            'sortorder, id',
            false
        );
    }

    /**
     * The index as CSV text, with a heading row.
     *
     * @param array[] $rows Report rows plus a files column.
     * @return string
     */
    private static function csv(array $rows): string {
        $headings = report::columns() + ['files' => get_string('exportfiles', 'mod_documentcompliance')];
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, array_values($headings), ',', '"', '');
        foreach ($rows as $row) {
            $ordered = array_map(fn($key) => $row[$key] ?? '', array_keys($headings));
            fputcsv($handle, array_values(report::csv_safe($ordered)), ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }
}
