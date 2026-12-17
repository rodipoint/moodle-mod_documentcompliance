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
 * Privacy API implementation.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use mod_documentcompliance\local\document_state;

/**
 * Describes, exports and deletes the personal data this plugin stores.
 *
 * Each document belongs to its owner (userid). The reviewer who signed it off (signoffuserid)
 * is also stored: reviewers get their decisions exported, and on deletion the reviewer
 * is removed from the document while the owner's document is kept.
 *
 * @package    mod_documentcompliance
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string Prefix of the user preferences holding a teacher's status filter. */
    public const FILTER_PREFERENCE_PREFIX = 'mod_documentcompliance_filter_';

    /**
     * Describe the stored personal data.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('documentcompliance_documents', [
            'userid' => 'privacy:metadata:documents:userid',
            'uniqueid' => 'privacy:metadata:documents:uniqueid',
            'documentname' => 'privacy:metadata:documents:documentname',
            'documentid' => 'privacy:metadata:documents:documentid',
            'issuedate' => 'privacy:metadata:documents:issuedate',
            'expirationdate' => 'privacy:metadata:documents:expirationdate',
            'status' => 'privacy:metadata:documents:status',
            'signoffuserid' => 'privacy:metadata:documents:signoffuserid',
            'signoffcomment' => 'privacy:metadata:documents:signoffcomment',
            'signofftime' => 'privacy:metadata:documents:signofftime',
            'timecreated' => 'privacy:metadata:documents:timecreated',
            'timemodified' => 'privacy:metadata:documents:timemodified',
        ], 'privacy:metadata:documents');
        $collection->add_database_table('documentcompliance_notifications', [
            'userid' => 'privacy:metadata:notifications:userid',
            'notificationtype' => 'privacy:metadata:notifications:notificationtype',
            'timecreated' => 'privacy:metadata:notifications:timecreated',
        ], 'privacy:metadata:notifications');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        foreach (document_state::all() as $value) {
            $collection->add_user_preference(self::FILTER_PREFERENCE_PREFIX . $value, 'privacy:metadata:preference:filter');
        }
        return $collection;
    }

    /**
     * Activity contexts holding data about a user.
     *
     * @param int $userid User.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = 'SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {documentcompliance_documents} d ON d.documentcompliance = cm.instance
                 WHERE d.userid = :ownerid OR d.signoffuserid = :reviewerid';
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'documentcompliance',
            'ownerid' => $userid,
            'reviewerid' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Users with data in an activity context.
     *
     * @param userlist $userlist List to add to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }
        $params = ['cmid' => $context->instanceid, 'modname' => 'documentcompliance'];
        foreach (['userid', 'signoffuserid'] as $field) {
            $sql = "SELECT d.{$field}
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {documentcompliance_documents} d ON d.documentcompliance = cm.instance
                     WHERE cm.id = :cmid AND d.{$field} IS NOT NULL";
            $userlist->add_from_sql($field, $sql, $params);
        }
    }

    /**
     * Export a user's documents, files and decisions in the given contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if ($instanceid) {
                user_data_export::activity($context, $instanceid, $contextlist->get_user());
            }
        }
    }

    /**
     * Export the user's saved report filter.
     *
     * @param int $userid User.
     */
    public static function export_user_preferences(int $userid): void {
        user_data_export::preferences($userid);
    }

    /**
     * Delete everyone's data in an activity.
     *
     * @param context $context Context to delete in.
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        $instanceid = self::instance_id($context);
        if ($instanceid) {
            (new user_data_deletion((int) $context->id, $instanceid))->everyone();
        }
    }

    /**
     * Delete one user's data in the given contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users_in_context($context, [$userid]);
        }
    }

    /**
     * Delete several users' data in one context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_users_in_context($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete the users' own documents, files and notification history in a context,
     * and remove them as reviewer from other people's documents.
     *
     * @param context $context Activity context.
     * @param int[] $userids Users.
     */
    private static function delete_users_in_context(context $context, array $userids): void {
        $instanceid = self::instance_id($context);
        if ($instanceid) {
            (new user_data_deletion((int) $context->id, $instanceid))->users($userids);
        }
    }

    /**
     * The activity instance id of a context, or 0 if it isn't one of this plugin's activities.
     *
     * @param context $context Context.
     * @return int
     */
    private static function instance_id(context $context): int {
        if (!$context instanceof context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('documentcompliance', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }
}
