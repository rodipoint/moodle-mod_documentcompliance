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
 * The state a document is shown in.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Works out the state people see for each document: its stored status, or one of two calculated states.
 *
 * - Replaced: another document of the student's for the same item counts instead of this one.
 * - Expiring: the document is valid, counts, and is inside the activity's warning period.
 *
 * They depend on the date and on the student's other documents, so they are calculated when documents are
 * read and never stored. What people may do with a document depends on its stored status ({@see permissions}).
 *
 * For each student and item one document counts: the newest valid one, or the newest expired one if none is
 * valid. Documents never accepted (drafts, under review, rejected) neither count nor replace another.
 *
 * @package    mod_documentcompliance
 */
final class document_state {
    /** @var string Valid, but inside the warning period before its expiration date. */
    public const EXPIRING = 'expiring';

    /** @var string Another document for the same item counts instead. */
    public const REPLACED = 'replaced';

    /**
     * Every state, in the order filters list them.
     *
     * @return string[]
     */
    public static function all(): array {
        return [
            status::DRAFT,
            status::SUBMITTED,
            status::PENDING_APPROVAL,
            status::APPROVED,
            self::EXPIRING,
            status::REJECTED,
            status::EXPIRED,
            self::REPLACED,
        ];
    }

    /**
     * The localized name of a state.
     *
     * @param string $state One of all().
     * @return string
     */
    public static function label(string $state): string {
        return in_array($state, [self::EXPIRING, self::REPLACED], true)
            ? get_string('status_' . $state, 'mod_documentcompliance') : status::label($state);
    }

    /**
     * The state of a document record.
     *
     * @param stdClass $document Document read through sql(); one read without it is shown by its stored status.
     * @return string
     */
    public static function for_document(stdClass $document): string {
        return $document->state ?? $document->status;
    }

    /**
     * SQL selecting documents with their state in an extra "state" column.
     *
     * @param string $where Condition on the documents table, aliased d. Never put input in it: use parameters.
     * @param array $params Named parameters of $where.
     * @param int $now Current time.
     * @param string[] $states Only documents in these states.
     * @return array [SELECT statement without ORDER BY, parameters]
     */
    public static function sql(string $where, array $params, int $now, array $states): array {
        global $DB;
        [$statesql, $stateparams] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED, 'state', true, '');
        // The stored statuses these states can have, so that the database can use its index on status.
        [$statussql, $statusparams] = $DB->get_in_or_equal(self::statuses($states), SQL_PARAMS_NAMED, 'stored', true, '');
        $table = '{' . document_manager::TABLE . '}';
        $accepted = self::accepted('d');
        $otheraccepted = self::accepted('o');
        $expired = status::EXPIRED;
        $replaced = self::REPLACED;
        $expiring = self::EXPIRING;
        $sql = "SELECT s.*
                  FROM (SELECT d.*,
                               CASE WHEN (d.status = '{$expired}' OR {$accepted})
                                         AND EXISTS (SELECT 1
                                                       FROM {$table} o
                                                      WHERE o.documentcompliance = d.documentcompliance
                                                            AND o.userid = d.userid AND o.itemid = d.itemid AND o.id <> d.id
                                                            AND (({$otheraccepted} AND (d.status = '{$expired}' OR o.id > d.id))
                                                                 OR (o.status = '{$expired}' AND d.status = '{$expired}'
                                                                     AND o.id > d.id)))
                                    THEN '{$replaced}'
                                    WHEN {$accepted} AND d.expirationdate > 0
                                         AND d.expirationdate <= :statenow + a.notifyexpirytime
                                    THEN '{$expiring}'
                                    ELSE d.status END AS state
                          FROM {$table} d
                          JOIN {documentcompliance} a ON a.id = d.documentcompliance
                         WHERE ({$where}) AND d.status {$statussql}) s
                 WHERE s.state {$statesql}";
        return [$sql, $params + $statusparams + $stateparams + ['statenow' => $now]];
    }

    /**
     * SQL condition for a valid document, matching {@see status::accepted()}.
     *
     * @param string $alias Alias of the documents table; the activity table must be aliased a.
     * @return string
     */
    private static function accepted(string $alias): string {
        return "({$alias}.status = '" . status::APPROVED . "'"
            . " OR ({$alias}.status = '" . status::SUBMITTED . "' AND a.requiresignoff = 0))";
    }

    /**
     * The stored statuses documents in the given states can have.
     *
     * @param string[] $states States.
     * @return string[]
     */
    private static function statuses(array $states): array {
        $statuses = array_intersect($states, status::all());
        if (in_array(self::EXPIRING, $states, true)) {
            array_push($statuses, status::APPROVED, status::SUBMITTED);
        }
        if (in_array(self::REPLACED, $states, true)) {
            array_push($statuses, status::APPROVED, status::SUBMITTED, status::EXPIRED);
        }
        return array_values(array_unique($statuses));
    }
}
