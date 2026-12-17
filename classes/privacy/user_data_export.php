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
 * Writes a user's data for a privacy export.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\privacy;

use context_module;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\status;
use stdClass;

/**
 * Writes one user's documents, files, decisions and filter preferences for the {@see provider}.
 *
 * Owners get everything about their documents, with the files. Reviewers get only their decisions on other
 * people's documents.
 *
 * @package    mod_documentcompliance
 */
class user_data_export {
    /**
     * Export the user's documents and decisions in one activity.
     *
     * @param context_module $context Activity context.
     * @param int $instanceid Activity id.
     * @param stdClass $user User being exported.
     */
    public static function activity(context_module $context, int $instanceid, stdClass $user): void {
        global $DB;
        $userid = (int) $user->id;
        $documents = $DB->get_records_select(
            document_manager::TABLE,
            'documentcompliance = :instance AND (userid = :ownerid OR signoffuserid = :reviewerid)',
            ['instance' => $instanceid, 'ownerid' => $userid, 'reviewerid' => $userid],
            'id'
        );
        if (!$documents) {
            return;
        }
        $items = document_set::for_activity($instanceid)->items();
        helper::export_context_files($context, $user);
        writer::with_context($context)->export_data([], helper::get_context_data($context, $user));
        foreach ($documents as $document) {
            $subcontext = [get_string('privacy:documentpath', 'mod_documentcompliance'), $document->uniqueid];
            writer::with_context($context)->export_data($subcontext, self::document($document, $userid, $items));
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

    /**
     * Export the user's saved report filter.
     *
     * @param int $userid User.
     */
    public static function preferences(int $userid): void {
        foreach (document_state::all() as $value) {
            $name = provider::FILTER_PREFERENCE_PREFIX . $value;
            $preference = get_user_preferences($name, null, $userid);
            if ($preference !== null) {
                writer::export_user_preference(
                    'mod_documentcompliance',
                    $name,
                    transform::yesno($preference),
                    get_string('privacy:metadata:preference:filter', 'mod_documentcompliance')
                );
            }
        }
    }

    /**
     * One document as exported to a user: everything about it if they own it, otherwise their decision.
     *
     * @param stdClass $document Document record.
     * @param int $userid User being exported.
     * @param stdClass[] $items The activity's set items keyed by id.
     * @return stdClass
     */
    private static function document(stdClass $document, int $userid, array $items): stdClass {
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
