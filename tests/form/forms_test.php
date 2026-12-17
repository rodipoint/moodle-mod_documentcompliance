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

namespace mod_documentcompliance\form;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the document, sign-off and correction forms.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_form::class)]
#[CoversClass(signoff_form::class)]
#[CoversClass(correction_form::class)]
final class forms_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Student filling in the forms. */
    private \stdClass $student;

    /**
     * A course with a logged-in student and a page to render on.
     */
    protected function setUp(): void {
        global $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        // Between the issue and expiration dates of valid_data().
        $this->mock_clock_with_frozen(mktime(12, 0, 0, 6, 15, 2025));
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->student);
        $PAGE->set_url('/mod/documentcompliance/add_document.php');
    }

    /**
     * A document form for one set item of an activity with the given settings.
     *
     * @param array $settings Activity settings.
     * @param array $students Student id => name, for the reviewer's upload mode.
     * @param array $item Settings of the item being uploaded.
     * @return document_form
     */
    private function document_form(array $settings = [], array $students = [], array $item = []): document_form {
        $activity = $this->getDataGenerator()->create_module(
            'documentcompliance',
            ['course' => $this->course->id, 'items' => [$item + ['name' => 'CPR']]] + $settings
        );
        $activity = (object) ((array) $activity + $settings);
        $items = \mod_documentcompliance\local\document_set::for_activity((int) $activity->id)->items();
        return new document_form(null, [
            'documentcompliance' => $activity,
            'item' => reset($items),
            'context' => \context_module::instance($activity->cmid),
            'params' => ['id' => $activity->cmid],
            'students' => $students,
        ]);
    }

    /**
     * Valid submitted values with a file in the student's draft area.
     *
     * @param array $overrides Values to change.
     * @param string $filename Name of the uploaded file.
     * @param string $content Content of the uploaded file.
     * @return array
     */
    private function valid_data(array $overrides = [], string $filename = 'scan.pdf', string $content = '%PDF-1.7 scan'): array {
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($this->student->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return $overrides + [
            'documentname' => 'CPR',
            'documentid' => 'X1',
            'documentfile' => $draftid,
            'issuedate' => mktime(0, 0, 0, 1, 1, 2025),
            'expirationdate' => mktime(0, 0, 0, 1, 1, 2026),
            'submitbutton' => 1,
            'studentsignoffaccepted' => 1,
        ];
    }

    /**
     * The name is fixed to the item's name, or chosen from the item's accepted names.
     */
    public function test_name_element(): void {
        $html = $this->document_form([], [], ['name' => 'Only one'])->render();
        $this->assertStringContainsString('Only one', $html);
        $this->assertMatchesRegularExpression('/name="documentname"\s+readonly disabled/', $html);

        $html = $this->document_form([], [], ['acceptednames' => "CPR\nFirst aid\nCPR\n\n"])->render();
        $this->assertMatchesRegularExpression('/<select[^>]+name="documentname"/', $html);
        $this->assertSame(1, substr_count($html, '>CPR</option>'));
    }

    /**
     * With a list of names, only a listed name is accepted.
     */
    public function test_validation_name_choice(): void {
        $form = $this->document_form([], [], ['acceptednames' => "EMT-B\nEMT-P"]);
        $this->assertSame([], $form->validation($this->valid_data(['documentname' => 'EMT-P']), []));
        $this->assertArrayHasKey('documentname', $form->validation($this->valid_data(['documentname' => 'Forged']), []));
        $this->assertArrayHasKey('documentname', $form->validation($this->valid_data(['documentname' => '']), []));
    }

    /**
     * Optional parts appear only when the activity or site asks for them.
     */
    public function test_optional_elements(): void {
        set_config('autodetectdates', 0, 'mod_documentcompliance');
        $plain = $this->document_form(['requiresignoff' => 1])->render();
        $this->assertStringNotContainsString('name="documentid"', $plain);
        $this->assertStringNotContainsString('studentsignoffaccepted', $plain);
        $this->assertStringNotContainsString('documentcompliance-autodetect', $plain);
        $this->assertStringContainsString('name="savebutton"', $plain);

        set_config('autodetectdates', 1, 'mod_documentcompliance');
        $full = $this->document_form(
            ['requiresignoff' => 0, 'signoffverbiage' => 'I certify <script>x</script>this'],
            [],
            ['documentidrequired' => 1, 'validityperiod' => 2, 'validityunit' => 'years']
        )->render();
        $this->assertStringContainsString('name="documentid"', $full);
        $this->assertStringContainsString('studentsignoffaccepted', $full);
        $this->assertStringContainsString('I certify', $full);
        $this->assertStringNotContainsString('<script>x', $full);
        $this->assertStringContainsString('documentcompliance-autodetect', $full);
        $this->assertStringContainsString(get_string('validitynote', 'mod_documentcompliance', '2 years'), $full);

        $reviewer = $this->document_form(['requiresignoff' => 0], [5 => 'Ann Lee'])->render();
        $this->assertMatchesRegularExpression('/<select[^>]+name="studentid"/', $reviewer);
        $this->assertStringNotContainsString('studentsignoffaccepted', $reviewer);
        $this->assertStringNotContainsString('name="savebutton"', $reviewer);
    }

    /**
     * Valid data passes.
     */
    public function test_validation_ok(): void {
        $form = $this->document_form(['requiresignoff' => 0], [], ['documentidrequired' => 1, 'validityperiod' => 2]);
        $this->assertSame([], $form->validation($this->valid_data(), []));
        $this->assertSame([], $form->validation($this->valid_data(['issuedate' => 0]), []));
    }

    /**
     * Missing, oversized and out-of-range values are refused.
     */
    public function test_validation_errors(): void {
        $form = $this->document_form(
            ['requiresignoff' => 0],
            [],
            ['documentidrequired' => 1, 'validityperiod' => 6, 'validityunit' => 'months']
        );

        $errors = $form->validation($this->valid_data(['documentid' => '']), []);
        $this->assertArrayHasKey('documentid', $errors);

        $errors = $form->validation($this->valid_data(['studentsignoffaccepted' => 0]), []);
        $this->assertArrayHasKey('studentsignoffaccepted', $errors);
        // Saving a draft doesn't need the certification.
        $errors = $form->validation($this->valid_data(['studentsignoffaccepted' => 0, 'submitbutton' => 0]), []);
        $this->assertArrayNotHasKey('studentsignoffaccepted', $errors);

        $errors = $form->validation($this->valid_data(['documentfile' => file_get_unused_draft_itemid()]), []);
        $this->assertArrayHasKey('documentfile', $errors);

        $errors = $form->validation($this->valid_data(['issuedate' => mktime(0, 0, 0, 1, 2, 2026)]), []);
        $this->assertSame(get_string('expirationbeforeissue', 'mod_documentcompliance'), $errors['expirationdate']);

        // One year is longer than the six-month validity period.
        $errors = $form->validation($this->valid_data(), []);
        $this->assertStringContainsString('6 months', $errors['expirationdate']);
    }

    /**
     * A file whose content doesn't match its name is refused with its own message.
     */
    public function test_validation_file_content(): void {
        $form = $this->document_form(['requiresignoff' => 0]);
        $invalid = get_string('documentfileinvalid', 'mod_documentcompliance');

        $errors = $form->validation($this->valid_data([], 'scan.pdf', 'not a pdf'), []);
        $this->assertSame($invalid, $errors['documentfile']);
        $errors = $form->validation($this->valid_data([], 'card.png', 'not a png'), []);
        $this->assertSame($invalid, $errors['documentfile']);

        ob_start();
        imagepng(imagecreatetruecolor(4, 3));
        $png = ob_get_clean();
        $this->assertArrayNotHasKey('documentfile', $form->validation($this->valid_data([], 'card.png', $png), []));
        // Word processor files aren't shown in the browser, so they aren't checked.
        $this->assertArrayNotHasKey('documentfile', $form->validation($this->valid_data([], 'card.docx', 'anything'), []));
    }

    /**
     * Without a validity period, submitting needs an expiration date later than today or the "never expires" box.
     */
    public function test_expiration_date_required(): void {
        $form = $this->document_form();
        $today = mktime(0, 0, 0, 6, 15, 2025);
        $errors = fn(array $values): array => $form->validation($this->valid_data($values), []);

        $this->assertStringContainsString('later than today', $errors(['expirationdate' => $today])['expirationdate']);
        $this->assertArrayHasKey('expirationdate', $errors(['expirationdate' => $today - DAYSECS]));
        $this->assertSame([], $errors(['expirationdate' => $today + DAYSECS]));
        $this->assertSame([], $errors(['expirationdate' => $today, 'noexpirationdate' => 1]));
        // A draft can be finished later.
        $this->assertSame([], $errors(['expirationdate' => $today, 'submitbutton' => 0]));
    }

    /**
     * The "never expires" box is only offered without a validity period, and can't be forged to get around one.
     */
    public function test_never_expires_needs_unlimited_item(): void {
        $label = get_string('noexpirationdate', 'mod_documentcompliance');
        $this->assertStringContainsString($label, $this->document_form()->render());
        $limited = $this->document_form([], [], ['validityperiod' => 6, 'validityunit' => 'months']);
        $this->assertStringNotContainsString($label, $limited->render());
        $errors = $limited->validation($this->valid_data(['noexpirationdate' => 1]), []);
        $this->assertStringContainsString('6 months', $errors['expirationdate']);
    }

    /**
     * Marking a document as never expiring clears its expiration date; otherwise the date is kept.
     *
     * @param int $never Whether the box is selected.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([0])]
    #[\PHPUnit\Framework\Attributes\TestWith([1])]
    public function test_get_data_never_expires(int $never): void {
        $date = fn(int $year): array => ['day' => 1, 'month' => 1, 'year' => $year];
        document_form::mock_submit([
            'issuedate' => $date(2025),
            'expirationdate' => $date(2026),
            'noexpirationdate' => $never,
        ] + $this->valid_data());
        $data = $this->document_form()->get_data();
        $this->assertSame($never ? 0 : mktime(0, 0, 0, 1, 1, 2026), (int) $data->expirationdate);
    }

    /**
     * Nothing submitted gives no data.
     */
    public function test_get_data_nothing_submitted(): void {
        $this->assertNull($this->document_form()->get_data());
    }

    /**
     * In upload-for-a-student mode, only students from the list are accepted.
     */
    public function test_validation_student(): void {
        $form = $this->document_form([], [5 => 'Ann Lee']);
        $this->assertSame([], $form->validation($this->valid_data(['studentid' => 5]), []));
        $this->assertArrayHasKey('studentid', $form->validation($this->valid_data(['studentid' => 6]), []));
        $this->assertArrayHasKey('studentid', $form->validation($this->valid_data(), []));
    }

    /**
     * is_submitting() tells "submit" from "save draft".
     */
    public function test_is_submitting(): void {
        document_form::mock_submit(['documentname' => 'CPR', 'submitbutton' => 'Submit']);
        $this->assertTrue($this->document_form()->is_submitting());
        document_form::mock_submit(['documentname' => 'CPR', 'savebutton' => 'Save']);
        $this->assertFalse($this->document_form()->is_submitting());
    }

    /**
     * A rejection needs a reason; an approval doesn't.
     */
    public function test_signoff_validation(): void {
        $form = new signoff_form(null, ['documentid' => 3]);
        $this->assertStringContainsString('name="signoffcomment"', $form->render());
        $reject = ['id' => 3, 'action' => 'decide', 'signoffdecision' => signoff_form::REJECT];
        $this->assertArrayHasKey('signoffcomment', $form->validation($reject + ['signoffcomment' => " \n"], []));
        $this->assertSame([], $form->validation($reject + ['signoffcomment' => 'Blurred'], []));
        $approve = ['signoffdecision' => signoff_form::APPROVE, 'signoffcomment' => ''] + $reject;
        $this->assertSame([], $form->validation($approve, []));
    }

    /**
     * A correction needs a name and dates in order.
     */
    public function test_correction_validation(): void {
        $form = new correction_form(null, ['documentid' => 3]);
        $this->assertStringContainsString('name="documentname"', $form->render());
        $data = ['documentname' => 'CPR', 'issuedate' => 100, 'expirationdate' => 200];
        $this->assertSame([], $form->validation($data, []));
        $this->assertSame([], $form->validation(['issuedate' => 0] + $data, []));
        $this->assertArrayHasKey('documentname', $form->validation(['documentname' => ' '] + $data, []));
        $this->assertArrayHasKey('expirationdate', $form->validation(['issuedate' => 300] + $data, []));
    }
}
