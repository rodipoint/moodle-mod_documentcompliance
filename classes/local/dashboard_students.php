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
 * The students a reviewer can choose from on the dashboard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

/**
 * Everyone enrolled in the courses on a reviewer's dashboard, apart from the people who review there.
 *
 * Limited to the reviewer's own courses, so that it never names users they have nothing to do with. Suspended
 * enrolments count, because those students' documents stay on the dashboard.
 *
 * @package    mod_documentcompliance
 */
class dashboard_students {
    /** @var int Course ids per query, well inside every database's placeholder limit. */
    private const COURSE_CHUNK = 1000;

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
     * The students' names, in alphabetical order.
     *
     * @return array<int, string> User id => full name (plain text).
     */
    public function names(): array {
        $courseids = array_unique(array_column($this->scope->activities(), 'course'));
        $names = [];
        foreach (array_chunk($courseids, self::COURSE_CHUNK) as $chunk) {
            $names += array_map('fullname', $this->enrolled($chunk));
        }
        \core_collator::asort($names);
        return $names;
    }

    /**
     * Users enrolled in any of the courses without a role there that can see reports.
     *
     * @param int[] $courseids Courses.
     * @return \stdClass[] Keyed by user id, with the name fields.
     */
    private function enrolled(array $courseids): array {
        global $DB;
        [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        $reviewers = get_roles_with_capability(dashboard_scope::CAPABILITY, CAP_ALLOW, \context_system::instance());
        // With no such role, a role id that can't exist leaves everyone in.
        [$rolesql, $roleparams] = $DB->get_in_or_equal(array_keys($reviewers) ?: [0], SQL_PARAMS_NAMED, 'role');
        $fields = implode(', ', array_map(fn($field) => 'u.' . $field, \core_user\fields::get_name_fields()));
        return $DB->get_records_sql(
            "SELECT DISTINCT u.id, {$fields}
               FROM {enrol} e
               JOIN {user_enrolments} ue ON ue.enrolid = e.id
               JOIN {user} u ON u.id = ue.userid AND u.deleted = 0
              WHERE e.courseid {$coursesql}
                    AND NOT EXISTS (
                        SELECT 1
                          FROM {role_assignments} ra
                          JOIN {context} ctx ON ctx.id = ra.contextid
                         WHERE ra.userid = u.id AND ra.roleid {$rolesql}
                               AND ctx.contextlevel = :courselevel AND ctx.instanceid = e.courseid
                    )",
            $params + $roleparams + ['courselevel' => CONTEXT_COURSE]
        );
    }
}
