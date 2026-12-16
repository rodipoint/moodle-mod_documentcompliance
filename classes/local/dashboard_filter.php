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
 * The dashboard's filter: which course, activity, statuses and student name to show.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

/**
 * Holds validated filter values and turns them into URL parameters and task data.
 *
 * Values come from the request, so everything is checked here: unknown statuses
 * are dropped, and activity and course ids are only used after matching them against the user's own activities
 * ({@see activity_ids()}). The caller must check the student id, which names the student in downloads.
 *
 * @package    mod_documentcompliance
 */
final class dashboard_filter {
    /** @var string Choice among the statuses that shows documents students have not submitted. */
    public const NOT_SUBMITTED = 'notsubmitted';

    /**
     * Constructor; use {@see from_array()}, which validates.
     *
     * @param int $courseid Course to show, or 0 for all.
     * @param int $activityid Activity to show, or 0 for all.
     * @param string[] $statuses States to show ({@see document_state}); empty only when showing just documents not submitted.
     * @param bool $notsubmitted Whether to show documents not submitted.
     * @param bool $images Whether to show each document's image under its details.
     * @param int $userid Student to show, or 0 for all.
     */
    private function __construct(
        /** @var int Course to show, or 0 for all. */
        public readonly int $courseid,
        /** @var int Activity to show, or 0 for all. */
        public readonly int $activityid,
        /** @var string[] States to show. */
        public readonly array $statuses,
        /** @var bool Whether to show documents not submitted. */
        public readonly bool $notsubmitted,
        /** @var bool Whether to show each document's image. */
        public readonly bool $images,
        /** @var int Student to show, or 0 for all. */
        public readonly int $userid,
    ) {
    }

    /**
     * A filter from untrusted values; missing or unknown statuses mean "submitted", the reviewer's to-do list.
     *
     * @param array $values courseid, activityid, statuses (string[], which may include NOT_SUBMITTED),
     *     images and userid.
     * @return self
     */
    public static function from_array(array $values): self {
        $chosen = (array) ($values['statuses'] ?? []);
        $statuses = array_values(array_intersect(document_state::all(), $chosen));
        $notsubmitted = in_array(self::NOT_SUBMITTED, $chosen, true);
        return new self(
            max(0, (int) ($values['courseid'] ?? 0)),
            max(0, (int) ($values['activityid'] ?? 0)),
            $statuses || $notsubmitted ? $statuses : [status::SUBMITTED],
            $notsubmitted,
            !empty($values['images']),
            max(0, (int) ($values['userid'] ?? 0)),
        );
    }

    /**
     * The same filter with every status, and documents not submitted.
     *
     * @return self
     */
    public function with_all_statuses(): self {
        return new self(
            $this->courseid,
            $this->activityid,
            document_state::all(),
            true,
            $this->images,
            $this->userid
        );
    }

    /**
     * The values as URL parameters, so paging and downloads keep the filter.
     *
     * @return array
     */
    public function url_params(): array {
        $params = ['courseid' => $this->courseid, 'activityid' => $this->activityid, 'studentid' => $this->userid];
        return $params + $this->display_params();
    }

    /**
     * The statuses and images choice as URL parameters, for pages that name the student and activity themselves.
     *
     * @return array
     */
    public function display_params(): array {
        $params = $this->images ? ['images' => 1] : [];
        $chosen = $this->notsubmitted ? [...$this->statuses, self::NOT_SUBMITTED] : $this->statuses;
        foreach ($chosen as $i => $value) {
            $params["status[{$i}]"] = $value;
        }
        return $params;
    }

    /**
     * The filter in words, for a downloaded report.
     *
     * @param \stdClass[] $activities Activities the viewer may see, from {@see dashboard_scope::activities()}.
     * @param string $student Name of the student chosen by id, if any.
     * @return string[] One line each for course, activity, student and statuses.
     */
    public function describe(array $activities, string $student = ''): array {
        $course = get_string('allcourses', 'mod_documentcompliance');
        $name = get_string('allactivities', 'mod_documentcompliance');
        foreach ($activities as $activity) {
            if ($this->activityid === $activity->id) {
                [$course, $name] = [$activity->coursename, $activity->name];
            } else if ($this->courseid === $activity->course && !$this->activityid) {
                $course = $activity->coursename;
            }
        }
        $labels = array_map([document_state::class, 'label'], $this->statuses);
        if ($this->notsubmitted) {
            $labels[] = get_string('notsubmitted', 'mod_documentcompliance');
        }
        return [
            get_string('reportcourse', 'mod_documentcompliance', $course),
            get_string('reportactivity', 'mod_documentcompliance', $name),
            get_string('reportstudent', 'mod_documentcompliance', $student ?: get_string('allstudents', 'mod_documentcompliance')),
            get_string('reportstatuses', 'mod_documentcompliance', implode(', ', $labels)),
        ];
    }

    /**
     * Ids of the user's activities this filter selects. Ids outside the scope select nothing.
     *
     * @param dashboard_scope $scope The user's activities.
     * @return int[]
     */
    public function activity_ids(dashboard_scope $scope): array {
        $ids = [];
        foreach ($scope->activities() as $activity) {
            if ($this->courseid && $activity->course !== $this->courseid) {
                continue;
            }
            if ($this->activityid && $activity->id !== $this->activityid) {
                continue;
            }
            $ids[] = $activity->id;
        }
        return $ids;
    }
}
