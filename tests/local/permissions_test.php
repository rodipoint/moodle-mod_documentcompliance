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
 * Tests for the document permission rules.
 *
 * Roles use the default archetypes: student (view, submit), teacher (view, submit, viewreport, signoff),
 * editingteacher (view, viewreport, signoff, manage).
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(permissions::class)]
final class permissions_test extends \advanced_testcase {
    /** @var \context_module Activity context. */
    private \context_module $context;

    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \stdClass[] Users keyed by role name, plus 'other' (a second student) and 'outsider' (not enrolled). */
    private array $users = [];

    /**
     * Create a course with one user per role and an activity.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->activity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $this->context = \context_module::instance($this->activity->cmid);
        foreach (['student', 'teacher', 'editingteacher'] as $role) {
            $this->users[$role] = $generator->create_and_enrol($course, $role);
        }
        $this->users['other'] = $generator->create_and_enrol($course, 'student');
        $this->users['outsider'] = $generator->create_user();
    }

    /**
     * A document owned by the student.
     *
     * @param string $status Document status.
     * @return \stdClass
     */
    private function student_document(string $status): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->users['student']->id,
            'status' => $status,
        ]);
    }

    /**
     * Permissions for one of the test users.
     *
     * @param string $who Key in $this->users.
     * @return permissions
     */
    private function as(string $who): permissions {
        return new permissions($this->context, (int) $this->users[$who]->id);
    }

    /**
     * Only the owner and report viewers may see a document.
     */
    public function test_can_view(): void {
        $document = $this->student_document(status::SUBMITTED);
        $this->assertTrue($this->as('student')->is_owner($document));
        $this->assertTrue($this->as('student')->can_view($document));
        $this->assertTrue($this->as('teacher')->can_view($document));
        $this->assertTrue($this->as('editingteacher')->can_view($document));
        $this->assertFalse($this->as('other')->is_owner($document));
        $this->assertFalse($this->as('other')->can_view($document));
        $this->assertFalse($this->as('outsider')->can_view($document));
    }

    /**
     * Who may edit a document, by status.
     *
     * @return array
     */
    public static function edit_provider(): array {
        return [
            'owner, draft' => ['student', status::DRAFT, true],
            'owner, rejected' => ['student', status::REJECTED, true],
            'owner, submitted' => ['student', status::SUBMITTED, false],
            'owner, pending' => ['student', status::PENDING_APPROVAL, false],
            'owner, approved' => ['student', status::APPROVED, false],
            'owner, expired' => ['student', status::EXPIRED, false],
            'other student, draft' => ['other', status::DRAFT, false],
            'reviewer, draft' => ['teacher', status::DRAFT, false],
            'manager, draft' => ['editingteacher', status::DRAFT, false],
            'outsider, draft' => ['outsider', status::DRAFT, false],
        ];
    }

    /**
     * Only the owner may edit, and only drafts and rejected documents.
     *
     * @param string $who User.
     * @param string $status Document status.
     * @param bool $expected Whether editing is allowed.
     */
    #[DataProvider('edit_provider')]
    public function test_can_edit(string $who, string $status, bool $expected): void {
        $this->assertSame($expected, $this->as($who)->can_edit($this->student_document($status)));
    }

    /**
     * An owner who has lost the submit capability can no longer edit.
     */
    public function test_can_edit_requires_submit(): void {
        $document = $this->student_document(status::DRAFT);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('mod/documentcompliance:submit', CAP_PROHIBIT, $roleid, $this->context->id);
        role_assign($roleid, $this->users['student']->id, $this->context->id);
        $this->assertFalse($this->as('student')->can_edit($document));
        $this->assertFalse($this->as('student')->can_delete($document, true));
        $this->assertFalse($this->as('student')->can_submit());
    }

    /**
     * Who may delete a document, by status and whether it is the owner's latest.
     *
     * @return array
     */
    public static function delete_provider(): array {
        return [
            'owner, draft, older' => ['student', status::DRAFT, false, true],
            'owner, submitted' => ['student', status::SUBMITTED, true, true],
            'owner, rejected' => ['student', status::REJECTED, true, true],
            'owner, approved' => ['student', status::APPROVED, true, false],
            'owner, pending' => ['student', status::PENDING_APPROVAL, true, false],
            'owner, expired' => ['student', status::EXPIRED, true, false],
            'reviewer, latest' => ['teacher', status::SUBMITTED, true, true],
            'reviewer, older' => ['teacher', status::SUBMITTED, false, false],
            'reviewer, approved' => ['teacher', status::APPROVED, true, false],
            'manager, latest' => ['editingteacher', status::REJECTED, true, true],
            'other student, latest' => ['other', status::SUBMITTED, true, false],
            'outsider, latest' => ['outsider', status::SUBMITTED, true, false],
        ];
    }

    /**
     * Owners delete their unapproved documents; reviewers only someone's latest.
     *
     * @param string $who User.
     * @param string $status Document status.
     * @param bool $islatest Whether it is the owner's latest document.
     * @param bool $expected Whether deleting is allowed.
     */
    #[DataProvider('delete_provider')]
    public function test_can_delete(string $who, string $status, bool $islatest, bool $expected): void {
        $this->assertSame($expected, $this->as($who)->can_delete($this->student_document($status), $islatest));
    }

    /**
     * A report viewer without signoff or manage may not delete other people's documents.
     */
    public function test_viewreport_alone_cannot_delete(): void {
        $document = $this->student_document(status::SUBMITTED);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('mod/documentcompliance:viewreport', CAP_ALLOW, $roleid, $this->context->id);
        role_assign($roleid, $this->users['outsider']->id, $this->context->id);
        $this->assertTrue($this->as('outsider')->can_view($document));
        $this->assertTrue($this->as('outsider')->can_view_report());
        $this->assertFalse($this->as('outsider')->can_review());
        $this->assertFalse($this->as('outsider')->can_delete($document, true));
    }

    /**
     * Reviewers may decide only documents awaiting a decision; students never.
     */
    public function test_can_decide(): void {
        foreach (status::all() as $status) {
            $document = $this->student_document($status);
            $awaiting = in_array($status, status::awaiting_decision(), true);
            $this->assertSame($awaiting, $this->as('teacher')->can_decide($document), $status);
            $this->assertSame($awaiting, $this->as('editingteacher')->can_decide($document), $status);
            $this->assertFalse($this->as('student')->can_decide($document), $status);
            $this->assertFalse($this->as('outsider')->can_decide($document), $status);
        }
    }

    /**
     * The role-level checks.
     */
    public function test_role_checks(): void {
        $this->assertTrue($this->as('teacher')->can_review());
        $this->assertTrue($this->as('editingteacher')->can_review());
        $this->assertFalse($this->as('student')->can_review());
        $this->assertFalse($this->as('outsider')->can_review());

        $this->assertTrue($this->as('teacher')->can_view_report());
        $this->assertFalse($this->as('student')->can_view_report());
        $this->assertFalse($this->as('outsider')->can_view_report());

        $this->assertTrue($this->as('student')->can_submit());
        $this->assertFalse($this->as('editingteacher')->can_submit());
        $this->assertFalse($this->as('outsider')->can_submit());
    }
}
