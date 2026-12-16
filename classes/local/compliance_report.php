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
 * Documents submitted and not submitted, grouped by student or course.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_module;
use core_availability\info_module;
use stdClass;

/**
 * Lists every document handed in and every document still missing, in groups for the PDF report.
 *
 * A document is missing when an enrolled student who can reach the activity has uploaded nothing for one of its
 * set items.
 *
 * Text is plain, not escaped; the PDF writes it as text.
 *
 * @package    mod_documentcompliance
 */
class compliance_report {
    /** @var string One group per student. */
    public const BY_STUDENT = 'student';

    /** @var string One group per course. */
    public const BY_COURSE = 'course';

    /** @var string Capability that makes someone a student who owes documents. */
    private const SUBMIT_CAPABILITY = 'mod/documentcompliance:submit';

    /** @var stdClass[] Students keyed by id, with their name fields. */
    private array $users = [];

    /**
     * Constructor.
     *
     * @param stdClass[] $activities Activity id => id, name and coursename (plain text), course, cmid and contextid,
     *     already limited to what the viewer may see.
     */
    public function __construct(
        /** @var stdClass[] Activities to report on. */
        private readonly array $activities,
    ) {
    }

    /**
     * A valid grouping from a requested one.
     *
     * @param string $requested Value from the request.
     * @return string BY_STUDENT unless BY_COURSE was asked for.
     */
    public static function clean_grouping(string $requested): string {
        return $requested === self::BY_COURSE ? self::BY_COURSE : self::BY_STUDENT;
    }

    /**
     * The report's groups, in name order.
     *
     * @param stdClass[] $documents Submitted documents to list, keyed by id.
     * @param stdClass[] $missing Documents not submitted to list, from {@see missing()}.
     * @param string $groupby BY_STUDENT or BY_COURSE.
     * @return stdClass[] Each with heading and entries; an entry has documentid (0 when missing), contextid and
     *     cells (column key => text, as in {@see report::columns()}).
     */
    public function groups(array $documents, array $missing, string $groupby): array {
        $this->load_users(array_merge(array_column($documents, 'userid'), array_column($missing, 'userid')));
        $entries = array_merge($this->submitted($documents, $this->items()), $missing);
        $bystudent = $groupby === self::BY_STUDENT;
        usort($entries, fn($a, $b) => $this->sort_key($a, $bystudent) <=> $this->sort_key($b, $bystudent));

        $groups = [];
        foreach ($entries as $entry) {
            $key = $bystudent ? $entry->userid : $entry->courseid;
            $groups[$key] ??= (object) ['heading' => $entry->cells[$bystudent ? 'student' : 'course'], 'entries' => []];
            $groups[$key]->entries[] = $entry;
        }
        return array_values($groups);
    }

    /**
     * Only the documents not submitted, by course, then student.
     *
     * @param stdClass[] $documents Everything the activities' students have handed in, whatever the status (one left
     *     out would be listed as missing), with at least the fields of {@see dashboard_query::outline()}.
     * @param int $userid Only this student; 0 for all.
     * @return stdClass[] Entries, as in {@see groups()}.
     */
    public function missing(array $documents, int $userid = 0): array {
        $entries = $this->not_submitted($documents, $this->items(), $userid);
        usort($entries, fn($a, $b) => $this->sort_key($a, false) <=> $this->sort_key($b, false));
        return $entries;
    }

    /**
     * Entries for documents that were handed in.
     *
     * @param stdClass[] $documents Document records.
     * @param array $items Activity id => item id => item.
     * @return stdClass[]
     */
    private function submitted(array $documents, array $items): array {
        $entries = [];
        foreach (report::rows_for($documents, $this->activities) as $id => $cells) {
            $document = $documents[$id];
            $activity = $this->activities[(int) $document->documentcompliance];
            $item = $items[$activity->id][(int) $document->itemid] ?? null;
            // The day is enough in a narrow column.
            $cells['signofftime'] = $document->signofftime
                ? userdate($document->signofftime, get_string('strftimedate', 'langconfig')) : '';
            $entries[] = $this->entry($activity, (int) $document->userid, $item, $cells, (int) $id);
        }
        return $entries;
    }

    /**
     * Entries for documents that were not handed in.
     *
     * @param stdClass[] $documents Document records.
     * @param array $items Activity id => item id => item.
     * @param int $userid Student, or 0.
     * @return stdClass[]
     */
    private function not_submitted(array $documents, array $items, int $userid): array {
        $handedin = $this->handed_in($documents);
        $blank = array_fill_keys(array_keys(report::columns()), '');
        $entries = [];
        foreach ($this->activities as $activity) {
            foreach ($this->students($activity) as $student) {
                $covered = $handedin[$activity->id][$student->id] ?? [];
                if ($userid && (int) $student->id !== $userid) {
                    continue;
                }
                foreach (array_diff_key($items[$activity->id] ?? [], $covered) as $item) {
                    $cells = array_merge($blank, [
                        'course' => $activity->coursename,
                        'activity' => $activity->name,
                        'student' => fullname($student),
                        'requirement' => format_string($item->name, true, ['escape' => false]),
                        'status' => get_string($item->required ? 'notsubmitted' : 'notsubmittedoptional', 'mod_documentcompliance'),
                    ]);
                    $entries[] = $this->entry($activity, (int) $student->id, $item, $cells, 0);
                }
            }
        }
        return $entries;
    }

    /**
     * What each student has handed in.
     *
     * @param stdClass[] $documents Document records.
     * @return array Activity id => user id => item id => true.
     */
    private function handed_in(array $documents): array {
        $handedin = [];
        foreach ($documents as $document) {
            $handedin[$document->documentcompliance][$document->userid][(int) $document->itemid] = true;
        }
        return $handedin;
    }

    /**
     * Enrolled students who can reach an activity, so can be expected to hand something in.
     *
     * Teachers may submit documents of their own, but whoever can see this report isn't listed as owing any.
     *
     * @param stdClass $activity Activity.
     * @return stdClass[] Users keyed by id; none for a hidden activity.
     */
    private function students(stdClass $activity): array {
        $cm = get_fast_modinfo($activity->course)->get_cm($activity->cmid);
        if (!$cm->visible) {
            return [];
        }
        $context = context_module::instance($activity->cmid);
        $students = get_enrolled_users(
            $context,
            self::SUBMIT_CAPABILITY,
            0,
            'u.id, ' . implode(', ', array_map(fn($field) => 'u.' . $field, \core_user\fields::get_name_fields())),
            null,
            0,
            0,
            true
        );
        $students = array_diff_key($students, get_enrolled_users($context, dashboard_scope::CAPABILITY, 0, 'u.id'));
        $students = (new info_module($cm))->filter_user_list($students);
        $this->users += $students;
        return $students;
    }

    /**
     * One line of the report.
     *
     * @param stdClass $activity Activity.
     * @param int $userid Student.
     * @param stdClass|null $item Set item, or null if unknown.
     * @param string[] $cells Column key => text.
     * @param int $documentid Document, or 0 when missing.
     * @return stdClass
     */
    private function entry(stdClass $activity, int $userid, ?stdClass $item, array $cells, int $documentid): stdClass {
        return (object) [
            'documentid' => $documentid,
            'contextid' => $activity->contextid,
            'userid' => $userid,
            'courseid' => $activity->course,
            'activityid' => $activity->id,
            'itemorder' => $item ? (int) $item->sortorder : -1,
            'cells' => $cells,
        ];
    }

    /**
     * What to sort an entry by. Ids follow names so that namesakes stay apart.
     *
     * @param stdClass $entry Entry.
     * @param bool $bystudent Whether students are the groups.
     * @return array
     */
    private function sort_key(stdClass $entry, bool $bystudent): array {
        $user = $this->users[$entry->userid] ?? null;
        $student = [\core_text::strtolower($user ? $user->lastname . ' ' . $user->firstname : ''), $entry->userid];
        $course = [\core_text::strtolower($entry->cells['course']), $entry->courseid];
        $activity = [\core_text::strtolower($entry->cells['activity']), $entry->activityid];
        $first = $bystudent ? [...$student, ...$course, ...$activity] : [...$course, ...$student, ...$activity];
        return [...$first, $entry->itemorder, $entry->documentid];
    }

    /**
     * The set items of every activity, in one query.
     *
     * @return array Activity id => item id => item, in display order.
     */
    private function items(): array {
        global $DB;
        $items = [];
        $records = $DB->get_records_list(document_set::TABLE, 'documentcompliance', array_keys($this->activities), 'sortorder, id');
        foreach ($records as $item) {
            $items[(int) $item->documentcompliance][(int) $item->id] = $item;
        }
        return $items;
    }

    /**
     * Load the names of documents' owners, who may no longer be enrolled.
     *
     * @param int[] $userids User ids.
     */
    private function load_users(array $userids): void {
        global $DB;
        $fields = 'id, ' . implode(', ', \core_user\fields::get_name_fields());
        $this->users += $DB->get_records_list('user', 'id', array_unique($userids), '', $fields);
    }
}
