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
 * Data generator for mod_documentcompliance.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\set_form_data;
use mod_documentcompliance\local\status;

/**
 * Creates activities and documents for tests.
 *
 * @package    mod_documentcompliance
 */
class mod_documentcompliance_generator extends testing_module_generator {
    /** @var int Counter used to give each generated document a distinct name. */
    private int $documentcount = 0;

    /**
     * Reset the counter between tests.
     */
    public function reset(): void {
        $this->documentcount = 0;
        parent::reset();
    }

    /**
     * Create an activity, filling in the settings the form would supply.
     *
     * The document set comes from 'items', a list of item settings (name, required, acceptednames,
     * documentidrequired, validityperiod, validityunit), or from 'documents', comma-separated names of
     * required items (for Behat tables, e.g. "EMT, CPR"). Without either the activity gets one required
     * document named after the activity.
     *
     * @param array|stdClass|null $record Activity settings; must include course.
     * @param array|null $options Course module options.
     * @return stdClass Activity record with cmid.
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array) $record;
        if (isset($record['documents'])) {
            $names = array_filter(array_map('trim', explode(',', (string) $record['documents'])), 'strlen');
            $record['items'] = array_map(fn($name) => ['name' => $name], array_values($names));
            unset($record['documents']);
        }
        if (isset($record['items'])) {
            $items = array_map(fn($item) => (object) ((array) $item + ['required' => 1]), $record['items']);
            $record += set_form_data::from_items($items);
            unset($record['items']);
        }
        $record += [
            'requiresignoff' => 1,
            'completiononapproval' => 0,
            'signoffverbiage' => '',
            'notifyexpiry' => 1,
            'notifyexpirytime' => 30 * DAYSECS,
            'notifyexpired' => 1,
            'notifysubmission' => 1,
            'notifyrejection' => 1,
            'coursecompleterenew' => 0,
        ];
        return parent::create_instance($record, (array) $options);
    }

    /**
     * Insert a document directly, without events, tasks or messages.
     *
     * @param array $record Must include documentcompliance and userid; anything else overrides the defaults.
     *     The document is for the activity's first set item unless itemid is given.
     * @return stdClass The document record.
     */
    public function create_document(array $record): stdClass {
        global $DB;
        if (empty($record['documentcompliance']) || empty($record['userid'])) {
            throw new coding_exception('create_document() needs documentcompliance and userid.');
        }
        $this->documentcount++;
        $now = \core\di::get(\core\clock::class)->time();
        if (!array_key_exists('itemid', $record)) {
            $items = document_set::for_activity((int) $record['documentcompliance'])->items();
            $record['itemid'] = (int) array_key_first($items);
        }
        $record += [
            'uniqueid' => \core\uuid::generate(),
            'documentname' => 'Document ' . $this->documentcount,
            'documentid' => 'ID-' . $this->documentcount,
            'issuedate' => $now - YEARSECS,
            'expirationdate' => $now + YEARSECS,
            'status' => status::SUBMITTED,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record['id'] = $DB->insert_record(document_manager::TABLE, (object) $record);
        return $DB->get_record(document_manager::TABLE, ['id' => $record['id']], '*', MUST_EXIST);
    }

    /**
     * Store a file in a document's file area.
     *
     * @param stdClass $document Document record.
     * @param string $filename File name.
     * @param string $content File content.
     * @return stored_file
     */
    public function create_document_file(
        stdClass $document,
        string $filename = 'certificate.pdf',
        string $content = 'certificate'
    ): stored_file {
        $cm = get_coursemodule_from_instance('documentcompliance', $document->documentcompliance, 0, false, MUST_EXIST);
        return get_file_storage()->create_file_from_string([
            'contextid' => context_module::instance($cm->id)->id,
            'component' => 'mod_documentcompliance',
            'filearea' => document_manager::FILEAREA,
            'itemid' => $document->id,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }
}
