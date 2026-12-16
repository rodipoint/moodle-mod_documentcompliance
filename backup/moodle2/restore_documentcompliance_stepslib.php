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
 * Restore structure for the activity.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the settings and, with user data, the documents, their files and notification history.
 *
 * Restored documents get a new unique reference, because the old one may still exist on this site.
 *
 * @package    mod_documentcompliance
 */
class restore_documentcompliance_activity_structure_step extends restore_activity_structure_step {
    /**
     * Paths in documentcompliance.xml to process.
     *
     * @return restore_path_element[]
     */
    protected function define_structure(): array {
        $paths = [
            new restore_path_element('documentcompliance', '/activity/documentcompliance'),
            new restore_path_element('documentcompliance_item', '/activity/documentcompliance/items/item'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('documentcompliance_document', '/activity/documentcompliance/documents/document');
            $paths[] = new restore_path_element(
                'documentcompliance_notification',
                '/activity/documentcompliance/notifications/notification'
            );
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the activity record.
     *
     * @param array $data Backed-up values.
     */
    protected function process_documentcompliance($data): void {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $newid = $DB->insert_record('documentcompliance', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restore one item of the document set.
     *
     * @param array $data Backed-up values.
     */
    protected function process_documentcompliance_item($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->documentcompliance = $this->get_new_parentid('documentcompliance');
        $newid = $DB->insert_record('documentcompliance_items', $data);
        $this->set_mapping('documentcompliance_item', $oldid, $newid);
    }

    /**
     * Restore one document, skipping it if its owner or its set item wasn't restored.
     *
     * @param array $data Backed-up values.
     */
    protected function process_documentcompliance_document($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->documentcompliance = $this->get_new_parentid('documentcompliance');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        $data->signoffuserid = $data->signoffuserid ? ($this->get_mappingid('user', $data->signoffuserid) ?: null) : null;
        $data->itemid = $this->get_mappingid('documentcompliance_item', $data->itemid) ?: null;
        if (!$data->itemid) {
            // Its set item wasn't restored, so the document has nowhere to belong.
            return;
        }
        $data->uniqueid = \core\uuid::generate();
        $newid = $DB->insert_record('documentcompliance_documents', $data);
        $this->set_mapping('documentcompliance_document', $oldid, $newid, true);
    }

    /**
     * Restore one notification record, skipping it if its document wasn't restored.
     *
     * @param array $data Backed-up values.
     */
    protected function process_documentcompliance_notification($data): void {
        global $DB;
        $data = (object) $data;
        $data->documentcompliance = $this->get_new_parentid('documentcompliance');
        $data->documentid = $this->get_mappingid('documentcompliance_document', $data->documentid);
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->documentid && $data->userid) {
            $DB->insert_record('documentcompliance_notifications', $data);
        }
    }

    /**
     * Restore the files once the records exist.
     */
    protected function after_execute(): void {
        $this->add_related_files('mod_documentcompliance', 'intro', null);
        $this->add_related_files('mod_documentcompliance', 'document', 'documentcompliance_document');
    }
}
