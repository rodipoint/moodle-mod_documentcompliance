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
 * Which Document Compliance activities a user may review from the dashboard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_course;
use context_helper;
use context_module;
use stdClass;

/**
 * Finds every activity where a user can view reports, wherever the role was given.
 *
 * A site manager sees every activity, a category manager those in their categories, and a teacher those in
 * the courses they teach. Core works out the courses (system, category and course role assignments); each
 * activity is then checked in its own context, so overrides on a single activity are respected.
 *
 * @package    mod_documentcompliance
 */
class dashboard_scope {
    /** @var string Capability that puts an activity on a user's dashboard. */
    public const CAPABILITY = 'mod/documentcompliance:viewreport';

    /** @var string Capability needed to approve documents from the dashboard. */
    public const SIGNOFF_CAPABILITY = 'mod/documentcompliance:signoff';

    /** @var string Session cache remembering whether a user has any activity, for the menu item. */
    public const ACCESS_CACHE = 'dashboardaccess';

    /** @var int Course ids per query, well inside every database's placeholder limit. */
    private const COURSE_CHUNK = 1000;

    /** @var stdClass[]|null Activities keyed by id, loaded on first use. */
    private ?array $activities = null;

    /** @var bool[] Activity id => whether the user may sign off documents there. */
    private array $signoff = [];

    /**
     * Constructor.
     *
     * @param int $userid The user whose dashboard this is.
     */
    public function __construct(
        /** @var int The user whose dashboard this is. */
        private readonly int $userid,
    ) {
    }

    /**
     * The user this scope is for.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Activities the user may review, sorted by course then activity name.
     *
     * @return stdClass[] Keyed by activity id; each has id, name and coursename (plain text), course, cmid and contextid.
     */
    public function activities(): array {
        if ($this->activities === null) {
            $this->activities = $this->load_activities();
        }
        return $this->activities;
    }

    /**
     * Whether an activity is on this user's dashboard.
     *
     * @param int $activityid Activity id.
     * @return bool
     */
    public function contains(int $activityid): bool {
        return isset($this->activities()[$activityid]);
    }

    /**
     * Whether the user may approve or reject documents in one of their activities.
     *
     * @param int $activityid Activity id.
     * @return bool False for activities outside the scope.
     */
    public function can_signoff(int $activityid): bool {
        if (!$this->contains($activityid)) {
            return false;
        }
        if (!isset($this->signoff[$activityid])) {
            $context = context_module::instance($this->activities()[$activityid]->cmid);
            $this->signoff[$activityid] = has_capability(self::SIGNOFF_CAPABILITY, $context, $this->userid);
        }
        return $this->signoff[$activityid];
    }

    /**
     * Whether a user has any activity to review, remembered for the session so the menu costs no queries.
     *
     * @param int $userid User.
     * @return bool
     */
    public static function has_access(int $userid): bool {
        $cache = \cache::make('mod_documentcompliance', self::ACCESS_CACHE);
        $cached = $cache->get($userid);
        if ($cached === false) {
            $cached = (new self($userid))->activities() ? 1 : 0;
            $cache->set($userid, $cached);
        }
        return (bool) $cached;
    }

    /**
     * Find the activities: courses where the capability is given, then a check in each activity's context.
     *
     * @return stdClass[]
     */
    private function load_activities(): array {
        global $DB;
        $courses = get_user_capability_course(self::CAPABILITY, $this->userid, true, 'fullname');
        if (!$courses) {
            return [];
        }
        $courses = array_column($courses, null, 'id');
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'documentcompliance'], MUST_EXIST);
        $ctxfields = context_helper::get_preload_record_columns_sql('ctx');
        $activities = [];
        foreach (array_chunk(array_keys($courses), self::COURSE_CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'course');
            $params += ['moduleid' => $moduleid, 'contextlevel' => CONTEXT_MODULE];
            $sql = "SELECT e.id, e.name, e.course, cm.id AS cmid, {$ctxfields}
                      FROM {documentcompliance} e
                      JOIN {course_modules} cm ON cm.instance = e.id AND cm.module = :moduleid AND cm.deletioninprogress = 0
                      JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                     WHERE e.course {$insql}";
            $records = $DB->get_recordset_sql($sql, $params);
            foreach ($records as $record) {
                context_helper::preload_from_record($record);
                $context = context_module::instance($record->cmid);
                if (!has_capability(self::CAPABILITY, $context, $this->userid)) {
                    continue;
                }
                $coursecontext = context_course::instance($record->course);
                $activities[(int) $record->id] = (object) [
                    'id' => (int) $record->id,
                    'name' => format_string($record->name, true, ['context' => $context, 'escape' => false]),
                    'course' => (int) $record->course,
                    'coursename' => format_string(
                        $courses[$record->course]->fullname,
                        true,
                        ['context' => $coursecontext, 'escape' => false]
                    ),
                    'cmid' => (int) $record->cmid,
                    'contextid' => (int) $context->id,
                ];
            }
            $records->close();
        }
        uasort($activities, fn($a, $b) => strnatcasecmp($a->coursename . "\0" . $a->name, $b->coursename . "\0" . $b->name));
        return $activities;
    }
}
