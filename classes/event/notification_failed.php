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
 * Event: a notification could not be sent.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\event;

/**
 * Triggered when a message about a document could not be sent.
 *
 * objectid is the document, relateduserid the intended recipient, other['provider'] the message provider.
 *
 * @package    mod_documentcompliance
 */
class notification_failed extends \core\event\base {
    /**
     * Set the event's CRUD type, education level and object table.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'documentcompliance_documents';
    }

    /**
     * Localized event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventnotification_failed', 'mod_documentcompliance');
    }

    /**
     * Description for logs, built from ids only.
     *
     * @return string
     */
    public function get_description(): string {
        $provider = $this->other['provider'] ?? '';
        return "The '{$provider}' message about the document with id '{$this->objectid}' could not be sent "
            . "to the user with id '{$this->relateduserid}'.";
    }

    /**
     * Link to the activity.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/documentcompliance/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Check the event has the data it needs.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->relateduserid) || !isset($this->other['provider'])) {
            throw new \coding_exception('The \'relateduserid\' and other[\'provider\'] must be set.');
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
