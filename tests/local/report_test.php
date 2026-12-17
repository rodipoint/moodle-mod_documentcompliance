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
 * Tests for the report rows and the CSV guard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(report::class)]
final class report_test extends \advanced_testcase {
    /**
     * A course, an activity, a student and a reviewer, with three documents.
     *
     * @return array [rows function taking statuses, documents, activity]
     */
    private function fixture(): array {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Safety']);
        $activity = $generator->create_module(
            'documentcompliance',
            ['course' => $course->id, 'items' => [['name' => 'CPR & AED']]]
        );
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $teacher = $generator->create_and_enrol($course, 'teacher', ['firstname' => 'Tom', 'lastname' => 'Ray']);
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $documents = [
            'approved' => $plugingenerator->create_document([
                'documentcompliance' => $activity->id,
                'userid' => $student->id,
                'status' => status::APPROVED,
                'signoffuserid' => $teacher->id,
                'signofftime' => 1750000000,
                'signoffcomment' => '=HYPERLINK("x")',
            ]),
            'submitted' => $plugingenerator->create_document([
                'documentcompliance' => $activity->id,
                'userid' => $student->id,
                'status' => status::SUBMITTED,
                'documentid' => null,
                'issuedate' => null,
                'expirationdate' => null,
            ]),
            'draft' => $plugingenerator->create_document([
                'documentcompliance' => $activity->id,
                'userid' => $teacher->id,
                'status' => status::DRAFT,
            ]),
        ];
        $manager = document_manager::for_cm(get_coursemodule_from_id('documentcompliance', $activity->cmid));
        $names = [(int) $activity->id => (object) ['name' => $activity->name, 'coursename' => $course->fullname]];
        $rows = fn(array $statuses, int $userid = 0) => report::rows_for($manager->queries()->find($statuses, $userid), $names);
        return [$rows, $documents, $activity];
    }

    /**
     * Rows hold plain text for every column, for the chosen statuses only.
     */
    public function test_rows(): void {
        [$rowsfor, $documents, $activity] = $this->fixture();
        $rows = $rowsfor([status::APPROVED, status::SUBMITTED]);

        $this->assertEqualsCanonicalizing([$documents['approved']->id, $documents['submitted']->id], array_keys($rows));
        $approved = $rows[$documents['approved']->id];
        $this->assertSame(array_keys(report::columns()), array_keys($approved));
        $this->assertSame('Safety', $approved['course']);
        $this->assertSame($activity->name, $approved['activity']);
        $this->assertSame('Ann Lee', $approved['student']);
        $this->assertSame('CPR & AED', $approved['requirement']);
        $this->assertSame('Tom Ray', $approved['reviewer']);
        $this->assertSame(get_string('status_approved', 'mod_documentcompliance'), $approved['status']);
        $this->assertNotSame('', $approved['signofftime']);

        $submitted = $rows[$documents['submitted']->id];
        $this->assertSame('', $submitted['documentid']);
        $this->assertSame('', $submitted['issuedate']);
        $this->assertSame('', $submitted['reviewer']);

        $this->assertSame([], $rowsfor([]));
        $draftrows = $rowsfor([status::DRAFT], (int) $documents['draft']->userid);
        $this->assertSame([(int) $documents['draft']->id], array_keys($draftrows));
    }

    /**
     * Cells and their CSV-safe form.
     *
     * @return array
     */
    public static function csv_provider(): array {
        return [
            'formula' => ['=SUM(A1)', "'=SUM(A1)"],
            'plus' => ['+1', "'+1"],
            'minus' => ['-1', "'-1"],
            'at' => ['@cmd', "'@cmd"],
            'tab' => ["\tx", "'\tx"],
            'carriage return' => ["\rx", "'\rx"],
            'plain' => ['Ann Lee', 'Ann Lee'],
            'inner equals' => ['a=b', 'a=b'],
            'empty' => ['', ''],
        ];
    }

    /**
     * Cells starting with a formula character are made text.
     *
     * @param string $value Cell.
     * @param string $expected Safe cell.
     */
    #[DataProvider('csv_provider')]
    public function test_csv_safe(string $value, string $expected): void {
        $this->assertSame(['cell' => $expected], report::csv_safe(['cell' => $value]));
    }
}
