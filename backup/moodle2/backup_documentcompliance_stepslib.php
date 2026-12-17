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
 * Backup structure for the activity.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Describes what is backed up: the settings always; documents, files and notification history with user data.
 *
 * @package    mod_documentcompliance
 */
class backup_documentcompliance_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the backup structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure(): backup_nested_element {
        $userinfo = $this->get_setting_value('userinfo');

        $documentcompliance = new backup_nested_element('documentcompliance', ['id'], [
            'name', 'intro', 'introformat', 'requiresignoff', 'completiononapproval', 'signoffverbiage',
            'notifyexpiry', 'notifyexpirytime', 'notifyexpirysubject', 'notifyexpirymsg',
            'notifyexpired', 'notifyexpiredsubject', 'notifyexpiredmsg',
            'notifysubmission', 'notifysubmissionsubject', 'notifysubmissionmsg',
            'notifyrejection', 'notifyapprovedsubject', 'notifyapprovedmsg', 'notifyrejectedsubject', 'notifyrejectedmsg',
            'coursecompleterenew', 'coursecompleterenewtime', 'timecreated', 'timemodified',
        ]);
        $items = new backup_nested_element('items');
        $item = new backup_nested_element('item', ['id'], [
            'name', 'acceptednames', 'sortorder', 'required', 'documentidrequired', 'validityperiod', 'validityunit',
            'timecreated', 'timemodified',
        ]);
        $documents = new backup_nested_element('documents');
        $document = new backup_nested_element('document', ['id'], [
            'uniqueid', 'itemid', 'userid', 'documentname', 'documentid', 'issuedate', 'expirationdate', 'status',
            'signoffdecision', 'signoffcomment', 'signoffuserid', 'signofftime', 'timecreated', 'timemodified',
        ]);
        $notifications = new backup_nested_element('notifications');
        $notification = new backup_nested_element('notification', ['id'], [
            'documentid', 'userid', 'notificationtype', 'notificationtime', 'timecreated',
        ]);

        $documentcompliance->add_child($items);
        $items->add_child($item);
        $documentcompliance->add_child($documents);
        $documents->add_child($document);
        $documentcompliance->add_child($notifications);
        $notifications->add_child($notification);

        $documentcompliance->set_source_table('documentcompliance', ['id' => backup::VAR_ACTIVITYID]);
        // The set's items are activity settings, so they are kept even without user data.
        $item->set_source_table(
            'documentcompliance_items',
            ['documentcompliance' => backup::VAR_PARENTID],
            'sortorder ASC, id ASC'
        );
        if ($userinfo) {
            $document->set_source_table('documentcompliance_documents', ['documentcompliance' => backup::VAR_PARENTID], 'id ASC');
            $notification->set_source_table(
                'documentcompliance_notifications',
                ['documentcompliance' => backup::VAR_PARENTID],
                'id ASC'
            );
        }

        $document->annotate_ids('user', 'userid');
        $document->annotate_ids('user', 'signoffuserid');
        $notification->annotate_ids('user', 'userid');
        $documentcompliance->annotate_files('mod_documentcompliance', 'intro', null);
        $document->annotate_files('mod_documentcompliance', 'document', 'id');

        return $this->prepare_activity_structure($documentcompliance);
    }
}
