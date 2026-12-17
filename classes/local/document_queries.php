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
 * Lookups across one activity's documents.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use core\clock;
use stdClass;

/**
 * Lookups across one activity's documents, each read with its state (see {@see document_state}).
 *
 * @package    mod_documentcompliance
 */
class document_queries {
    /**
     * Constructor.
     *
     * @param stdClass $documentcompliance Activity record.
     * @param clock $clock Source of the current time, which decides what is expiring.
     */
    public function __construct(
        /** @var stdClass Activity record. */
        private readonly stdClass $documentcompliance,
        /** @var clock Source of the current time. */
        private readonly clock $clock,
    ) {
    }

    /**
     * Load one of this activity's documents.
     *
     * @param int $id Document id.
     * @return stdClass
     * @throws \dml_missing_record_exception If it doesn't exist or belongs to another activity.
     */
    public function get(int $id): stdClass {
        global $DB;
        $conditions = ['id' => $id, 'documentcompliance' => $this->documentcompliance->id];
        return $DB->get_record(document_manager::TABLE, $conditions, '*', MUST_EXIST);
    }

    /**
     * A user's documents in this activity, newest expiry first, with documents that never expire before the rest.
     *
     * @param int $userid Owner.
     * @return stdClass[] Documents with their state.
     */
    public function get_for_user(int $userid): array {
        return $this->select(
            'd.userid = :userid',
            ['userid' => $userid],
            document_state::all(),
            // Databases disagree on where NULL sorts (PostgreSQL first, MySQL and MariaDB last), so say it outright.
            'CASE WHEN s.expirationdate IS NULL THEN 0 ELSE 1 END, s.expirationdate DESC, s.issuedate DESC, '
                . 's.timemodified DESC, s.id DESC'
        );
    }

    /**
     * Documents in this activity in one of the given states, optionally for one user.
     *
     * @param string[] $states States to include; none returns nothing.
     * @param int $userid Owner to restrict to, or 0 for everyone.
     * @return stdClass[] Documents with their state, ordered by owner, newest first.
     */
    public function find(array $states, int $userid = 0): array {
        return $this->select(
            $userid ? 'd.userid = :userid' : '1 = 1',
            $userid ? ['userid' => $userid] : [],
            $states,
            's.userid ASC, s.timecreated DESC, s.id DESC'
        );
    }

    /**
     * The state a document is shown in.
     *
     * @param stdClass $document One of this activity's documents.
     * @return string
     */
    public function state_of(stdClass $document): string {
        $found = $this->select('d.id = :id', ['id' => $document->id], document_state::all(), 's.id');
        return document_state::for_document($found[$document->id] ?? $document);
    }

    /**
     * Read documents of this activity with their state.
     *
     * @param string $where More conditions on the documents table, aliased d.
     * @param array $params Named parameters of $where.
     * @param string[] $states States to include.
     * @param string $orderby Order, on columns of s.
     * @return stdClass[]
     */
    private function select(string $where, array $params, array $states, string $orderby): array {
        global $DB;
        if (!$states) {
            return [];
        }
        [$sql, $params] = document_state::sql(
            "d.documentcompliance = :documentcompliance AND {$where}",
            $params + ['documentcompliance' => $this->documentcompliance->id],
            $this->clock->time(),
            $states
        );
        return $DB->get_records_sql("{$sql} ORDER BY {$orderby}", $params);
    }

    /**
     * The owners of a set of documents.
     *
     * @param stdClass[] $documents Documents.
     * @return array<int, stdClass> User id => user record.
     */
    public function owners(array $documents): array {
        global $DB;
        $userids = array_unique(array_map(fn(stdClass $document): int => (int) $document->userid, $documents));
        return $userids ? $DB->get_records_list('user', 'id', $userids) : [];
    }

    /**
     * The ids of the latest document of each user for each set item.
     *
     * @return int[]
     */
    public function latest_ids(): array {
        global $DB;
        $sql = 'SELECT MAX(d.id)
                  FROM {' . document_manager::TABLE . '} d
                 WHERE d.documentcompliance = :documentcompliance
              GROUP BY d.userid, d.itemid';
        return array_map('intval', $DB->get_fieldset_sql($sql, ['documentcompliance' => $this->documentcompliance->id]));
    }

    /**
     * Whether a document is its owner's latest (most recently created) one for its set item.
     *
     * @param stdClass $document Document record.
     * @return bool
     */
    public function is_latest(stdClass $document): bool {
        global $DB;
        $params = [
            'documentcompliance' => $this->documentcompliance->id,
            'userid' => $document->userid,
            'itemid' => $document->itemid,
            'id' => $document->id,
        ];
        return !$DB->record_exists_select(
            document_manager::TABLE,
            "documentcompliance = :documentcompliance AND userid = :userid AND itemid = :itemid AND id > :id",
            $params
        );
    }

    /**
     * Where a user stands with each set item: the document that counts, and one they are still working on.
     *
     * @param int $userid Owner.
     * @return stdClass[] Item id => object with current and inprogress, each a document with its state or null.
     *     Items the user has no document for are left out.
     */
    public function progress_for_user(int $userid): array {
        $inprogress = status::in_progress(!empty($this->documentcompliance->requiresignoff));
        $documents = $this->get_for_user($userid);
        ksort($documents);
        $progress = [];
        foreach ($documents as $document) {
            $progress[(int) $document->itemid] ??= (object) ['current' => null, 'inprogress' => null];
            if (in_array($document->status, $inprogress, true)) {
                $progress[(int) $document->itemid]->inprogress = $document;
            } else if ($document->state !== document_state::REPLACED) {
                $progress[(int) $document->itemid]->current = $document;
            }
        }
        return $progress;
    }

    /**
     * Whether a user may start a new document for a set item: not while another of theirs for it is in progress.
     * A self-certified document isn't in progress, so it can be renewed.
     *
     * @param int $userid Owner.
     * @param int $itemid Set item.
     * @return bool
     */
    public function can_start_new(int $userid, int $itemid): bool {
        global $DB;
        [$statussql, $params] = $DB->get_in_or_equal(
            status::in_progress(!empty($this->documentcompliance->requiresignoff)),
            SQL_PARAMS_NAMED,
            'status'
        );
        $params += ['documentcompliance' => $this->documentcompliance->id, 'userid' => $userid, 'itemid' => $itemid];
        return !$DB->record_exists_select(
            document_manager::TABLE,
            "documentcompliance = :documentcompliance AND userid = :userid AND itemid = :itemid AND status {$statussql}",
            $params
        );
    }
}
