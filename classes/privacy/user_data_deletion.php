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
 * Deletes personal data for the privacy provider.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\privacy;

use mod_documentcompliance\local\document_files;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\notification_log;

/**
 * Deletes documents, their files and notification history in one activity, for the {@see provider}.
 *
 * @package    mod_documentcompliance
 */
class user_data_deletion {
    /**
     * Constructor.
     *
     * @param int $contextid Activity context.
     * @param int $instanceid Activity id.
     */
    public function __construct(
        /** @var int Activity context. */
        private readonly int $contextid,
        /** @var int Activity id. */
        private readonly int $instanceid,
    ) {
    }

    /**
     * Delete everyone's documents, files and notification history in the activity.
     */
    public function everyone(): void {
        global $DB;
        (new document_files($this->contextid))->delete_all();
        $DB->delete_records(notification_log::TABLE, ['documentcompliance' => $this->instanceid]);
        $DB->delete_records(document_manager::TABLE, ['documentcompliance' => $this->instanceid]);
    }

    /**
     * Delete the users' own documents, files and notification history in the activity,
     * and remove them as reviewer from other people's documents, which are kept.
     *
     * @param int[] $userids Users.
     */
    public function users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = $userparams + ['instance' => $this->instanceid];
        $owned = "documentcompliance = :instance AND userid {$usersql}";

        $files = new document_files($this->contextid);
        foreach ($DB->get_fieldset_select(document_manager::TABLE, 'id', $owned, $params) as $documentid) {
            $files->delete((int) $documentid);
        }
        $DB->delete_records_select(notification_log::TABLE, $owned, $params);
        $DB->delete_records_select(document_manager::TABLE, $owned, $params);

        $DB->set_field_select(
            document_manager::TABLE,
            'signoffuserid',
            null,
            "documentcompliance = :instance AND signoffuserid {$usersql}",
            $params
        );
    }
}
