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
 * Approving several submitted documents at once from the dashboard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_module;

/**
 * Approves the chosen documents that the reviewer is allowed to approve, and skips the rest.
 *
 * Each document is checked on its own: it must belong to one of the reviewer's activities, be submitted
 * (not a draft or already decided) and the reviewer must be able to sign off in its activity. Approval goes
 * through {@see document_manager::decide()}, so events, messages and completion are the same as approving
 * one document. Rejections need a reason each, so they are not offered in bulk.
 *
 * @package    mod_documentcompliance
 */
class bulk_approver {
    /** @var int Most documents approved in one request; the dashboard shows fewer per page. */
    public const MAX_DOCUMENTS = 200;

    /** @var document_manager[] Managers by activity id, created as needed. */
    private array $managers = [];

    /**
     * Constructor.
     *
     * @param dashboard_scope $scope The reviewer's activities.
     */
    public function __construct(
        /** @var dashboard_scope The reviewer's activities. */
        private readonly dashboard_scope $scope,
    ) {
    }

    /**
     * Approve the documents the reviewer may approve.
     *
     * @param int[] $documentids Chosen documents; at most MAX_DOCUMENTS are considered.
     * @return int How many were approved.
     */
    public function approve(array $documentids): int {
        global $DB;
        $documentids = array_slice(array_unique(array_filter(array_map('intval', $documentids))), 0, self::MAX_DOCUMENTS);
        if (!$documentids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($documentids, SQL_PARAMS_NAMED);
        $approved = 0;
        foreach ($DB->get_records_select(document_manager::TABLE, 'id ' . $insql, $params) as $document) {
            if ($this->can_approve($document)) {
                $review = $this->manager((int) $document->documentcompliance)->review();
                $review->decide($document, true, '', $this->scope->get_userid());
                $approved++;
            }
        }
        return $approved;
    }

    /**
     * Whether the reviewer may approve this document in bulk.
     *
     * @param \stdClass $document Document record.
     * @return bool
     */
    private function can_approve(\stdClass $document): bool {
        $activityid = (int) $document->documentcompliance;
        if ($document->status !== status::SUBMITTED || !$this->scope->can_signoff($activityid)) {
            return false;
        }
        $context = context_module::instance($this->scope->activities()[$activityid]->cmid);
        return (new permissions($context, $this->scope->get_userid()))->can_decide($document);
    }

    /**
     * The document manager of an activity.
     *
     * @param int $activityid Activity id, within the scope.
     * @return document_manager
     */
    private function manager(int $activityid): document_manager {
        if (!isset($this->managers[$activityid])) {
            $cm = get_coursemodule_from_id(
                'documentcompliance',
                $this->scope->activities()[$activityid]->cmid,
                0,
                false,
                MUST_EXIST
            );
            $this->managers[$activityid] = document_manager::for_cm($cm);
        }
        return $this->managers[$activityid];
    }
}
