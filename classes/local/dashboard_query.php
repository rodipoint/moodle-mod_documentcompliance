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
 * Documents for the dashboard, across many activities.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Counts and pages the documents a dashboard filter selects, newest change first.
 *
 * The activity ids must already be limited to the user's scope ({@see dashboard_filter::activity_ids()});
 * this class only builds the SQL, which the (documentcompliance, status, ...) indexes serve. Each document comes
 * with the state it is shown in ({@see document_state}).
 *
 * @package    mod_documentcompliance
 */
class dashboard_query {
    /** @var int Documents listed per dashboard page. */
    public const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param int[] $activityids Activities to search, already checked against the user's scope.
     * @param dashboard_filter $filter Statuses and student.
     */
    public function __construct(
        /** @var int[] Activities to search. */
        private readonly array $activityids,
        /** @var dashboard_filter Statuses and student. */
        private readonly dashboard_filter $filter,
    ) {
    }

    /**
     * How many documents match.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        if ($this->is_empty()) {
            return 0;
        }
        [$sql, $params] = $this->sql();
        return $DB->count_records_sql("SELECT COUNT(1) FROM ({$sql}) x", $params);
    }

    /**
     * One page of matching documents.
     *
     * @param int $page Page number, from 0.
     * @param int $perpage Documents per page.
     * @return stdClass[] Document records keyed by id, newest change first.
     */
    public function page(int $page, int $perpage): array {
        global $DB;
        if ($this->is_empty()) {
            return [];
        }
        [$sql, $params] = $this->sql();
        return $DB->get_records_sql(
            "{$sql} ORDER BY s.timemodified DESC, s.id DESC",
            $params,
            max(0, $page) * $perpage,
            $perpage
        );
    }

    /**
     * Every matching document, for downloads and exports.
     *
     * @return stdClass[] Document records keyed by id, newest change first.
     */
    public function all(): array {
        return $this->page(0, 0);
    }

    /**
     * Every matching document, with only the fields that tell what each student has handed in.
     *
     * @return stdClass[] Records keyed by id, with documentcompliance, userid, itemid and status.
     */
    public function outline(): array {
        global $DB;
        if ($this->is_empty()) {
            return [];
        }
        [$sql, $params] = $this->sql();
        return $DB->get_records_sql("SELECT x.id, x.documentcompliance, x.userid, x.itemid, x.status FROM ({$sql}) x", $params);
    }

    /**
     * Whether nothing can match, because no activity or no status was chosen.
     *
     * @return bool
     */
    private function is_empty(): bool {
        return !$this->activityids || !$this->filter->statuses;
    }

    /**
     * The documents that match, leaving out deleted users'.
     *
     * @return array [SELECT statement without ORDER BY, params]
     */
    private function sql(): array {
        global $DB;
        [$activitysql, $params] = $DB->get_in_or_equal($this->activityids, SQL_PARAMS_NAMED, 'activity');
        $where = "d.documentcompliance {$activitysql}
                  AND EXISTS (SELECT 1 FROM {user} u WHERE u.id = d.userid AND u.deleted = 0)";
        if ($this->filter->userid) {
            $where .= ' AND d.userid = :userid';
            $params['userid'] = $this->filter->userid;
        }
        return document_state::sql($where, $params, \core\di::get(\core\clock::class)->time(), $this->filter->statuses);
    }
}
