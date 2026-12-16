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
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\preview_image;
use mod_documentcompliance\local\status;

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
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if (!$instanceid) {
                continue;
            }
            $documents = $DB->get_records_select(
                document_manager::TABLE,
                'documentcompliance = :instance AND (userid = :ownerid OR signoffuserid = :reviewerid)',
                ['instance' => $instanceid, 'ownerid' => $userid, 'reviewerid' => $userid],
                'id'
            );
            if (!$documents) {
                continue;
            }
            $items = document_set::for_activity($instanceid)->items();
            helper::export_context_files($context, $contextlist->get_user());
            writer::with_context($context)->export_data([], helper::get_context_data($context, $contextlist->get_user()));
            foreach ($documents as $document) {
                $subcontext = [get_string('privacy:documentpath', 'mod_documentcompliance'), $document->uniqueid];
                writer::with_context($context)->export_data($subcontext, self::export_document($document, $userid, $items));
                if ((int) $document->userid === $userid) {
                    writer::with_context($context)->export_area_files(
                        $subcontext,
                        'mod_documentcompliance',
                        document_manager::FILEAREA,
                        $document->id
                    );
                }
            }
        }
    }

    /**
     * Export the user's saved report filter.
     *
     * @param int $userid User.
     */
    public static function export_user_preferences(int $userid): void {
        foreach (document_state::all() as $value) {
            $preference = get_user_preferences(self::FILTER_PREFERENCE_PREFIX . $value, null, $userid);
            if ($preference !== null) {
                writer::export_user_preference(
                    'mod_documentcompliance',
                    self::FILTER_PREFERENCE_PREFIX . $value,
                    transform::yesno($preference),
                    get_string('privacy:metadata:preference:filter', 'mod_documentcompliance')
                );
            }
        }
    }

    /**
     * Delete everyone's data in an activity.
     *
     * @param context $context Context to delete in.
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        $instanceid = self::instance_id($context);
        if (!$instanceid) {
            return;
        }
        get_file_storage()->delete_area_files($context->id, 'mod_documentcompliance', document_manager::FILEAREA);
        preview_image::delete((int) $context->id);
        $DB->delete_records('documentcompliance_notifications', ['documentcompliance' => $instanceid]);
        $DB->delete_records(document_manager::TABLE, ['documentcompliance' => $instanceid]);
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
        global $DB;
        $instanceid = self::instance_id($context);
        if (!$instanceid || !$userids) {
            return;
        }
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = $userparams + ['instance' => $instanceid];

        $documentids = $DB->get_fieldset_select(
            document_manager::TABLE,
            'id',
            "documentcompliance = :instance AND userid {$usersql}",
            $params
        );
        $fs = get_file_storage();
        foreach ($documentids as $documentid) {
            $fs->delete_area_files($context->id, 'mod_documentcompliance', document_manager::FILEAREA, $documentid);
            preview_image::delete((int) $context->id, (int) $documentid);
        }
        $DB->delete_records_select(
            'documentcompliance_notifications',
            "documentcompliance = :instance AND userid {$usersql}",
            $params
        );
        $DB->delete_records_select(document_manager::TABLE, "documentcompliance = :instance AND userid {$usersql}", $params);

        $DB->set_field_select(
            document_manager::TABLE,
            'signoffuserid',
            null,
            "documentcompliance = :instance AND signoffuserid {$usersql}",
            $params
        );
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

    /**
     * One document as exported to a user: everything about it if they own it, otherwise their decision.
     *
     * @param \stdClass $document Document record.
     * @param int $userid User being exported.
     * @param \stdClass[] $items The activity's set items keyed by id.
     * @return \stdClass
     */
    private static function export_document(\stdClass $document, int $userid, array $items): \stdClass {
        $decision = (object) [
            'decision' => $document->signoffdecision === null ? null : transform::yesno($document->signoffdecision),
            'signoffcomment' => $document->signoffcomment,
            'signofftime' => $document->signofftime ? transform::datetime($document->signofftime) : null,
            'youreviewed' => transform::yesno((int) $document->signoffuserid === $userid),
        ];
        if ((int) $document->userid !== $userid) {
            return $decision;
        }
        return (object) ((array) $decision + [
            'uniqueid' => $document->uniqueid,
            'requirement' => isset($items[(int) $document->itemid]) ? $items[(int) $document->itemid]->name : null,
            'documentname' => $document->documentname,
            'documentid' => $document->documentid,
            'issuedate' => $document->issuedate ? transform::date($document->issuedate) : null,
            'expirationdate' => $document->expirationdate ? transform::date($document->expirationdate) : null,
            'status' => status::label($document->status),
            'timecreated' => transform::datetime($document->timecreated),
            'timemodified' => transform::datetime($document->timemodified),
        ]);
    }
}
