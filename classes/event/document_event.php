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
 * Base class for events about a document.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\event;

/**
 * Shared set-up for document events: the object is a row of documentcompliance_documents
 * in a module context, and relateduserid is the document's owner.
 *
 * @package    mod_documentcompliance
 */
abstract class document_event extends \core\event\base {
    /**
     * Set the object table. Subclasses set crud and edulevel.
     */
    protected function init(): void {
        $this->data['objecttable'] = 'documentcompliance_documents';
    }

    /**
     * Link to the document, or to the activity when the document no longer exists.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        if ($this->crud === 'd') {
            return new \moodle_url('/mod/documentcompliance/view.php', ['id' => $this->contextinstanceid]);
        }
        return new \moodle_url('/mod/documentcompliance/view_document.php', ['id' => $this->objectid]);
    }

    /**
     * Check the event has the data it needs.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_MODULE) {
            throw new \coding_exception('Context level must be CONTEXT_MODULE.');
        }
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' (document owner) must be set.');
        }
    }

    /**
     * How restore maps the document id.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'documentcompliance_documents', 'restore' => 'documentcompliance_document'];
    }

    /**
     * The 'other' data holds no ids that need mapping on restore.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}
