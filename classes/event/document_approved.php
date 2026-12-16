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
 * Event: document approved.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\event;

/**
 * Triggered when a reviewer approves a document, or uploads an approved document for someone.
 *
 * userid is who acted and relateduserid is the document's owner.
 *
 * @package    mod_documentcompliance
 */
class document_approved extends document_event {
    /**
     * Set the event's CRUD type and education level.
     */
    protected function init(): void {
        parent::init();
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Localized event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventdocument_approved', 'mod_documentcompliance');
    }

    /**
     * Description for logs, built from ids only.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' approved the document with id '{$this->objectid}' "
            . "owned by the user with id '{$this->relateduserid}' in the Document Compliance activity "
            . "with course module id '{$this->contextinstanceid}'.";
    }
}
