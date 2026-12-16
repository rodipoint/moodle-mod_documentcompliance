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

namespace mod_documentcompliance\local;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the documents listed, and missing, in the PDF report.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(compliance_report::class)]
final class compliance_report_test extends \advanced_testcase {
    /** @var \stdClass[] Courses by name. */
    private array $courses = [];

    /** @var \stdClass[] Activities by name, as the dashboard describes them. */
    private array $activities = [];

    /** @var \stdClass[] Students by first name. */
    private array $students = [];

    /** @var \mod_documentcompliance_generator Plugin generator. */
    private \mod_documentcompliance_generator $generator;

    /**
     * Course Alpha asks Zoe Adams and Ann Lee for an EMT and an optional CPR; course Beta asks Ann for a Police check.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $core = $this->getDataGenerator();
        $this->generator = $core->get_plugin_generator('mod_documentcompliance');
        $this->students['Ann'] = $core->create_user(['firstname' => 'Ann', 'lastname' => 'Lee']);
        $this->students['Zoe'] = $core->create_user(['firstname' => 'Zoe', 'lastname' => 'Adams']);
        foreach (['Alpha', 'Beta'] as $name) {
            $this->courses[$name] = $core->create_course(['fullname' => $name]);
            $core->enrol_user($this->students['Ann']->id, $this->courses[$name]->id, 'student');
        }
        $core->enrol_user($this->students['Zoe']->id, $this->courses['Alpha']->id, 'student');
        $core->create_and_enrol($this->courses['Alpha'], 'teacher');
        $this->add_activity('Alpha', 'Licenses', [['name' => 'EMT'], ['name' => 'CPR', 'required' => 0]]);
        $this->add_activity('Beta', 'Clearance', [['name' => 'Police']]);
    }

    /**
     * Add an activity.
     *
     * @param string $course Course name.
     * @param string $name Activity name.
     * @param array $items Document set.
     * @param array $options Other settings.
     */
    private function add_activity(string $course, string $name, array $items, array $options = []): void {
        $record = ['course' => $this->courses[$course]->id, 'name' => $name, 'items' => $items] + $options;
        $activity = $this->getDataGenerator()->create_module('documentcompliance', $record);
        $this->activities[$name] = (object) [
            'id' => (int) $activity->id,
            'name' => $name,
            'course' => (int) $activity->course,
            'coursename' => $course,
            'cmid' => (int) $activity->cmid,
            'contextid' => (int) \context_module::instance($activity->cmid)->id,
        ];
    }

    /**
     * The report as heading => lines of "Course/Activity/Student/Requirement/Status".
     *
     * @param string $groupby Grouping.
     * @param int $userid Student.
     * @return array
     */
    private function report(string $groupby, int $userid = 0): array {
        global $DB;
        $documents = $DB->get_records(document_manager::TABLE);
        $activities = array_column($this->activities, null, 'id');
        $result = [];
        $report = new compliance_report($activities);
        $missing = $report->missing($documents, $userid);
        if ($userid) {
            $documents = [];
        }
        foreach ($report->groups($documents, $missing, $groupby) as $group) {
            foreach ($group->entries as $entry) {
                $this->assertSame(array_keys(report::columns()), array_keys($entry->cells));
                $wanted = ['course', 'activity', 'student', 'requirement', 'status'];
                $line = implode('/', array_map(fn($key) => $entry->cells[$key], $wanted));
                $result[$group->heading][] = $line . ($entry->documentid ? '' : '!');
            }
        }
        return $result;
    }

    /**
     * Add a document for Ann's EMT, or anything else.
     *
     * @param array $record Document fields.
     * @return \stdClass
     */
    private function add_document(array $record): \stdClass {
        return $this->generator->create_document($record + [
            'documentcompliance' => $this->activities['Licenses']->id,
            'userid' => $this->students['Ann']->id,
            'status' => status::APPROVED,
        ]);
    }

    /**
     * By student: surname order, every course the student is in, with submitted and missing documents.
     */
    public function test_by_student(): void {
        $this->add_document([]);
        $this->assertSame([
            'Zoe Adams' => [
                'Alpha/Licenses/Zoe Adams/EMT/Not submitted!',
                'Alpha/Licenses/Zoe Adams/CPR/Not submitted (optional)!',
            ],
            'Ann Lee' => [
                'Alpha/Licenses/Ann Lee/EMT/Approved',
                'Alpha/Licenses/Ann Lee/CPR/Not submitted (optional)!',
                'Beta/Clearance/Ann Lee/Police/Not submitted!',
            ],
        ], $this->report(compliance_report::BY_STUDENT));
    }

    /**
     * By course: course order, then each student in surname order.
     */
    public function test_by_course(): void {
        $this->add_document(['status' => status::REJECTED]);
        $this->add_document(['status' => status::SUBMITTED]);
        $this->assertSame([
            'Alpha' => [
                'Alpha/Licenses/Zoe Adams/EMT/Not submitted!',
                'Alpha/Licenses/Zoe Adams/CPR/Not submitted (optional)!',
                'Alpha/Licenses/Ann Lee/EMT/Rejected',
                'Alpha/Licenses/Ann Lee/EMT/Submitted',
                'Alpha/Licenses/Ann Lee/CPR/Not submitted (optional)!',
            ],
            'Beta' => ['Beta/Clearance/Ann Lee/Police/Not submitted!'],
        ], $this->report(compliance_report::BY_COURSE));
    }

    /**
     * The student choice limits who is listed as missing documents.
     */
    public function test_limited_to_students(): void {
        $zoe = (int) $this->students['Zoe']->id;
        $this->assertSame(['Zoe Adams'], array_keys($this->report(compliance_report::BY_STUDENT, $zoe)));
    }

    /**
     * Missing documents alone are listed by course then student, with cells in column order for spreadsheets.
     */
    public function test_missing(): void {
        $document = $this->add_document([]);
        $report = new compliance_report(array_column($this->activities, null, 'id'));
        $lines = [];
        foreach ($report->missing([$document->id => $document]) as $entry) {
            $this->assertSame(0, $entry->documentid);
            $this->assertSame(array_keys(report::columns()), array_keys($entry->cells));
            $lines[] = implode('/', [$entry->cells['course'], $entry->cells['student'], $entry->cells['requirement']]);
        }
        $this->assertSame(
            ['Alpha/Zoe Adams/EMT', 'Alpha/Zoe Adams/CPR', 'Alpha/Ann Lee/CPR', 'Beta/Ann Lee/Police'],
            $lines
        );
        $this->assertCount(2, $report->missing([$document->id => $document], (int) $this->students['Zoe']->id));

        // Only what is given is listed: here the submitted document without the missing ones.
        $groups = $report->groups([$document->id => $document], [], compliance_report::BY_STUDENT);
        $this->assertSame([(int) $document->id], array_column($groups[0]->entries, 'documentid'));
    }

    /**
     * Nobody is expected to use a hidden activity, one restricted to others, or a course they are suspended in.
     */
    public function test_unreachable_activities(): void {
        set_config('enableavailability', 1);
        $core = $this->getDataGenerator();
        $group = $core->create_group(['courseid' => $this->courses['Beta']->id]);
        $availability = json_encode(\core_availability\tree::get_root_json(
            [\availability_group\condition::get_json($group->id)]
        ));
        $this->add_activity('Beta', 'Hidden', [['name' => 'A']], ['visible' => 0]);
        $this->add_activity('Beta', 'Restricted', [['name' => 'B']], ['availability' => $availability]);
        $core->enrol_user(
            $this->students['Zoe']->id,
            $this->courses['Beta']->id,
            'student',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $this->assertSame(
            ['Beta/Clearance/Ann Lee/Police/Not submitted!'],
            $this->report(compliance_report::BY_COURSE)['Beta']
        );

        groups_add_member($group, $this->students['Ann']);
        $this->assertContains(
            'Beta/Restricted/Ann Lee/B/Not submitted!',
            $this->report(compliance_report::BY_COURSE)['Beta']
        );
    }

    /**
     * Documents of someone who has left the course are still listed, without missing ones.
     */
    public function test_unenrolled_owner(): void {
        $former = $this->getDataGenerator()->create_user(['firstname' => 'Former', 'lastname' => 'Student']);
        $this->add_document(['userid' => $former->id]);
        $report = $this->report(compliance_report::BY_STUDENT);
        $this->assertSame(['Alpha/Licenses/Former Student/EMT/Approved'], $report['Former Student']);
    }

    /**
     * Without activities there is nothing to report, and unknown groupings mean by student.
     */
    public function test_empty_and_grouping(): void {
        $this->assertSame([], (new compliance_report([]))->groups([], [], compliance_report::BY_COURSE));
        $this->assertSame(compliance_report::BY_COURSE, compliance_report::clean_grouping('course'));
        $this->assertSame(compliance_report::BY_STUDENT, compliance_report::clean_grouping('student'));
        $this->assertSame(compliance_report::BY_STUDENT, compliance_report::clean_grouping('x'));
    }
}
