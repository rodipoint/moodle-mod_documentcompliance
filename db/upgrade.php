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
 * Upgrade steps.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Brings the database of an installed copy up to the current version.
 *
 * @param int $oldversion The version being upgraded from
 * @return bool Always true; a failed step throws an exception
 */
function xmldb_documentcompliance_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026121410) {
        // The student opt-out feature was removed, so nothing reads or writes these fields.
        $unused = [
            'documentcompliance' => ['allowoptout', 'optoutmessage', 'optoutexpirytime'],
            'documentcompliance_documents' => ['optedout'],
        ];
        foreach ($unused as $tablename => $fieldnames) {
            $table = new xmldb_table($tablename);
            foreach ($fieldnames as $fieldname) {
                $field = new xmldb_field($fieldname);
                if ($dbman->field_exists($table, $field)) {
                    $dbman->drop_field($table, $field);
                }
            }
        }

        upgrade_mod_savepoint(true, 2026121410, 'documentcompliance');
    }

    if ($oldversion < 2026121411) {
        // Settings of the message sent when a document has expired. Empty texts fall back to the default wording.
        $table = new xmldb_table('documentcompliance');
        $switch = new xmldb_field('notifyexpired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'notifyexpirymsg');
        if (!$dbman->field_exists($table, $switch)) {
            $dbman->add_field($table, $switch);
            // Activities that don't warn about expiring documents shouldn't start sending expired messages.
            $DB->execute('UPDATE {documentcompliance} SET notifyexpired = notifyexpiry');
        }
        $texts = [
            new xmldb_field('notifyexpiredsubject', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'notifyexpired'),
            new xmldb_field('notifyexpiredmsg', XMLDB_TYPE_TEXT, null, null, null, null, null, 'notifyexpiredsubject'),
        ];
        foreach ($texts as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026121411, 'documentcompliance');
    }

    if ($oldversion < 2026121702) {
        // How long before a document expires its owner's course completion is reset. 0 keeps the reset on the date.
        $table = new xmldb_table('documentcompliance');
        $field = new xmldb_field(
            'coursecompleterenewtime',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'coursecompleterenew'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121702, 'documentcompliance');
    }

    return true;
}
