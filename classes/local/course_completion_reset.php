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
 * Resets one user's completion of a course.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

/**
 * Clears a user's activity and course completion in one course, so they must complete it again.
 *
 * Moodle has no API for resetting a single user's course completion, so this removes the
 * completion records directly and clears that user's completion caches.
 *
 * @package    mod_documentcompliance
 */
class course_completion_reset {
    /**
     * Constructor.
     *
     * @param int $courseid Course to reset completion in.
     */
    public function __construct(
        /** @var int Course to reset completion in. */
        private readonly int $courseid,
    ) {
    }

    /**
     * Whether a document's expiry resets its owner's completion of the whole course: the activity is set to
     * renew course completion, and the document is for a required set item.
     *
     * @param \stdClass $activity Activity record.
     * @param \stdClass $document Document record with itemrequired, the required flag of its set item.
     * @return bool
     */
    public static function applies(\stdClass $activity, \stdClass $document): bool {
        return !empty($activity->coursecompleterenew) && !empty($document->itemrequired);
    }

    /**
     * When a document's reset falls due: its expiration date, less the activity's lead time if it has one.
     *
     * @param \stdClass $activity Activity record.
     * @param \stdClass $document Document record.
     * @return int Timestamp.
     */
    public static function due_time(\stdClass $activity, \stdClass $document): int {
        return (int) $document->expirationdate - max(0, (int) ($activity->coursecompleterenewtime ?? 0));
    }

    /**
     * Whether the activity resets course completion before documents expire, rather than on the date.
     *
     * @param \stdClass $activity Activity record.
     * @return bool
     */
    public static function is_early(\stdClass $activity): bool {
        return !empty($activity->coursecompleterenew) && (int) ($activity->coursecompleterenewtime ?? 0) > 0;
    }

    /**
     * Clear the user's completion of every activity in the course and of the course itself.
     *
     * @param int $userid User.
     */
    public function reset(int $userid): void {
        global $DB;
        $DB->delete_records_select(
            'course_modules_completion',
            'userid = :userid AND coursemoduleid IN (SELECT id FROM {course_modules} WHERE course = :courseid)',
            ['userid' => $userid, 'courseid' => $this->courseid]
        );
        $DB->delete_records('course_completions', ['userid' => $userid, 'course' => $this->courseid]);
        $DB->delete_records('course_completion_crit_compl', ['userid' => $userid, 'course' => $this->courseid]);

        // Completion caches are keyed by user and course.
        $key = $userid . '_' . $this->courseid;
        \cache::make('core', 'completion')->delete($key);
        \cache::make('core', 'coursecompletion')->delete($key);
    }
}
