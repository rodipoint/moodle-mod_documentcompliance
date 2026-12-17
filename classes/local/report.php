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
 * Data for the activity report and its downloads.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Builds report rows once, as plain text, for the web page, the downloads and the PDF,
 * for one activity's report or for the dashboard across many activities.
 *
 * Values are not escaped here; each output escapes for its own format.
 *
 * @package    mod_documentcompliance
 */
class report {
    /** @var string[] Characters that make a spreadsheet treat a CSV cell as a formula. */
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Column keys and their headings, in display order.
     *
     * @return array<string, string>
     */
    public static function columns(): array {
        $keys = [
            'course', 'activity', 'student', 'requirement', 'documentname', 'documentid', 'status',
            'issuedate', 'expirationdate', 'reviewer', 'signofftime', 'signoffcomment',
        ];
        $columns = [];
        foreach ($keys as $key) {
            $columns[$key] = get_string('report_' . $key, 'mod_documentcompliance');
        }
        return $columns;
    }

    /**
     * Report rows for any documents, which may come from several activities (the dashboard's case).
     *
     * @param stdClass[] $documents Document records, in the order wanted.
     * @param stdClass[] $activities Activity id => object with plain-text name and coursename.
     * @return array<int, array<string, string>> Document id => column key => text.
     */
    public static function rows_for(array $documents, array $activities): array {
        $userids = [];
        $activityids = [];
        foreach ($documents as $document) {
            $userids[$document->userid] = true;
            $activityids[$document->documentcompliance] = true;
            if ($document->signoffuserid) {
                $userids[$document->signoffuserid] = true;
            }
        }
        $users = self::load_users(array_keys($userids));
        $items = self::load_items(array_keys($activityids));
        $dateformat = get_string('strftimedate', 'langconfig');

        $rows = [];
        foreach ($documents as $document) {
            $reviewer = $users[$document->signoffuserid] ?? null;
            $activity = $activities[(int) $document->documentcompliance] ?? null;
            $rows[$document->id] = [
                'course' => $activity->coursename ?? '',
                'activity' => $activity->name ?? '',
                'student' => isset($users[$document->userid]) ? fullname($users[$document->userid]) : '',
                'requirement' => self::requirement($document, $items),
                'documentname' => (string) $document->documentname,
                'documentid' => (string) ($document->documentid ?? ''),
                'status' => document_state::label(document_state::for_document($document)),
                'issuedate' => $document->issuedate ? userdate($document->issuedate, $dateformat) : '',
                'expirationdate' => $document->expirationdate ? userdate($document->expirationdate, $dateformat) : '',
                'reviewer' => $reviewer ? fullname($reviewer) : '',
                'signofftime' => $document->signofftime ? userdate($document->signofftime) : '',
                'signoffcomment' => (string) ($document->signoffcomment ?? ''),
            ];
        }
        return $rows;
    }

    /**
     * Make a row safe to open in a spreadsheet: a cell starting with a formula character
     * is prefixed with an apostrophe so it is shown as text instead of run.
     *
     * @param array $row Column key => text.
     * @return array<string, string>
     */
    public static function csv_safe(array $row): array {
        return array_map(static function (string $value): string {
            return ($value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true)) ? "'" . $value : $value;
        }, $row);
    }

    /**
     * The name of the set item a document is for.
     *
     * @param stdClass $document Document record.
     * @param stdClass[] $items Set items keyed by id.
     * @return string
     */
    private static function requirement(stdClass $document, array $items): string {
        $item = $items[(int) $document->itemid] ?? null;
        return $item ? format_string($item->name, true, ['escape' => false]) : '';
    }

    /**
     * Load users by id.
     *
     * @param int[] $userids User ids.
     * @return array<int, stdClass> User id => user.
     */
    private static function load_users(array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        return $DB->get_records_select('user', 'id ' . $insql, $params, '', 'id, ' . implode(
            ', ',
            \core_user\fields::get_name_fields()
        ));
    }

    /**
     * Set items of the given activities, in one query.
     *
     * @param int[] $activityids Activity ids.
     * @return stdClass[] Keyed by item id.
     */
    private static function load_items(array $activityids): array {
        global $DB;
        if (!$activityids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($activityids, SQL_PARAMS_NAMED);
        return $DB->get_records_select(document_set::TABLE, 'documentcompliance ' . $insql, $params, '', 'id, name');
    }
}
