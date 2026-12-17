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

namespace mod_documentcompliance\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_documentcompliance\local\document_files;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\filter_preferences;
use mod_documentcompliance\local\status;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the privacy provider.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
#[CoversClass(user_data_export::class)]
#[CoversClass(user_data_deletion::class)]
#[CoversClass(document_files::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \context_module Activity context. */
    private \context_module $context;

    /** @var \stdClass Student with a document. */
    private \stdClass $student;

    /** @var \stdClass Second student with a document. */
    private \stdClass $other;

    /** @var \stdClass Reviewer who decided the student's document. */
    private \stdClass $teacher;

    /** @var \stdClass Enrolled user with no data. */
    private \stdClass $bystander;

    /** @var \stdClass The student's document. */
    private \stdClass $document;

    /** @var \stdClass The other student's document. */
    private \stdClass $otherdocument;

    /**
     * An activity where a teacher rejected one student's document and another student submitted one.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id, 'items' => [['name' => 'EMT']]]);
        $this->context = \context_module::instance($activity->cmid);
        $this->student = $generator->create_and_enrol($course, 'student');
        $this->other = $generator->create_and_enrol($course, 'student');
        $this->teacher = $generator->create_and_enrol($course, 'teacher');
        $this->bystander = $generator->create_and_enrol($course, 'student');
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $this->document = $plugingenerator->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $this->student->id,
            'status' => status::REJECTED,
            'signoffdecision' => 0,
            'signoffuserid' => $this->teacher->id,
            'signoffcomment' => 'Blurred',
            'signofftime' => 1750000000,
        ]);
        $plugingenerator->create_document_file($this->document);
        $this->otherdocument = $plugingenerator->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $this->other->id,
        ]);
        $plugingenerator->create_document_file($this->otherdocument);
        $manager = document_manager::for_cm(get_coursemodule_from_id('documentcompliance', $activity->cmid));
        $manager->notifications()->record($this->document, 'rejected');
        $manager->notifications()->record($this->otherdocument, 'submission');
    }

    /**
     * The metadata describes the tables, the subsystems and the preferences.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('mod_documentcompliance'))->get_collection();
        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertContains('documentcompliance_documents', $names);
        $this->assertContains('documentcompliance_notifications', $names);
        $this->assertContains('core_files', $names);
        $this->assertContains('core_message', $names);
        $this->assertContains(provider::FILTER_PREFERENCE_PREFIX . status::APPROVED, $names);
    }

    /**
     * Owners and reviewers have data in the activity; others don't.
     */
    public function test_get_contexts_for_userid(): void {
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int) $this->student->id)->get_contextids());
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int) $this->teacher->id)->get_contextids());
        $this->assertSame([], provider::get_contexts_for_userid((int) $this->bystander->id)->get_contextids());
    }

    /**
     * The users in the activity are its owners and reviewers.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context, 'mod_documentcompliance');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [$this->student->id, $this->other->id, $this->teacher->id],
            $userlist->get_userids()
        );

        $userlist = new userlist(\context_system::instance(), 'mod_documentcompliance');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
    }

    /**
     * Owners get their documents and files; reviewers only their decisions.
     */
    public function test_export_user_data(): void {
        $subcontext = [get_string('privacy:documentpath', 'mod_documentcompliance'), $this->document->uniqueid];

        $this->export_context_data_for_user((int) $this->student->id, $this->context, 'mod_documentcompliance');
        $writer = writer::with_context($this->context);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data($subcontext);
        $this->assertSame($this->document->documentname, $data->documentname);
        $this->assertSame('EMT', $data->requirement);
        $this->assertSame('Blurred', $data->signoffcomment);
        $this->assertNotEmpty($writer->get_files($subcontext));

        writer::reset();
        $this->export_context_data_for_user((int) $this->teacher->id, $this->context, 'mod_documentcompliance');
        $data = writer::with_context($this->context)->get_data($subcontext);
        $this->assertSame('Blurred', $data->signoffcomment);
        $this->assertObjectNotHasProperty('documentname', $data);
        $this->assertEmpty(writer::with_context($this->context)->get_files($subcontext));

        writer::reset();
        $this->export_context_data_for_user((int) $this->bystander->id, $this->context, 'mod_documentcompliance');
        $this->assertFalse(writer::with_context($this->context)->has_any_data());
    }

    /**
     * Only saved filter preferences are exported.
     */
    public function test_export_user_preferences(): void {
        provider::export_user_preferences((int) $this->teacher->id);
        $this->assertEmpty(
            (array) writer::with_context(\context_system::instance())->get_user_preferences('mod_documentcompliance')
        );

        (new filter_preferences((int) $this->teacher->id))->save([status::SUBMITTED]);
        provider::export_user_preferences((int) $this->teacher->id);
        $preferences = writer::with_context(\context_system::instance())->get_user_preferences('mod_documentcompliance');
        $this->assertCount(count(\mod_documentcompliance\local\document_state::all()), (array) $preferences);
    }

    /**
     * Deleting everyone's data empties the activity.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame(2, $DB->count_records(document_manager::TABLE));

        $this->add_preview($this->document);
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertTrue(get_file_storage()->is_area_empty($this->context->id, 'mod_documentcompliance', 'preview'));
        $this->assertSame(0, $DB->count_records(document_manager::TABLE));
        $this->assertSame(0, $DB->count_records('documentcompliance_notifications'));
        $this->assertTrue(get_file_storage()->is_area_empty($this->context->id, 'mod_documentcompliance', 'document'));
    }

    /**
     * Store a preview of a document.
     *
     * @param \stdClass $document Document.
     */
    private function add_preview(\stdClass $document): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $this->context->id,
            'component' => 'mod_documentcompliance',
            'filearea' => 'preview',
            'itemid' => $document->id,
            'filepath' => '/',
            'filename' => 'preview.jpg',
        ], 'preview');
    }

    /**
     * Deleting an owner removes their documents, files and notifications only.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->add_preview($this->document);
        $this->add_preview($this->otherdocument);
        provider::delete_data_for_user(new approved_contextlist($this->student, 'mod_documentcompliance', [$this->context->id]));

        $previews = get_file_storage()->get_area_files($this->context->id, 'mod_documentcompliance', 'preview', false, 'id', false);
        $left = array_map(fn($file) => (int) $file->get_itemid(), array_values($previews));
        $this->assertSame([(int) $this->otherdocument->id], $left);
        $this->assertFalse($DB->record_exists(document_manager::TABLE, ['id' => $this->document->id]));
        $this->assertFalse($DB->record_exists('documentcompliance_notifications', ['documentid' => $this->document->id]));
        $this->assertTrue($DB->record_exists(document_manager::TABLE, ['id' => $this->otherdocument->id]));
        $this->assertTrue($DB->record_exists('documentcompliance_notifications', ['documentid' => $this->otherdocument->id]));
        $fs = get_file_storage();
        $this->assertTrue($fs->is_area_empty($this->context->id, 'mod_documentcompliance', 'document', $this->document->id));
        $this->assertFalse($fs->is_area_empty($this->context->id, 'mod_documentcompliance', 'document', $this->otherdocument->id));
    }

    /**
     * Deleting a reviewer keeps the owner's document but removes the reviewer from it.
     */
    public function test_delete_data_for_users_reviewer(): void {
        global $DB;
        $userlist = new approved_userlist($this->context, 'mod_documentcompliance', [(int) $this->teacher->id]);
        provider::delete_data_for_users($userlist);

        $document = $DB->get_record(document_manager::TABLE, ['id' => $this->document->id]);
        $this->assertNotFalse($document);
        $this->assertNull($document->signoffuserid);
        $this->assertSame(2, $DB->count_records(document_manager::TABLE));

        // Nothing happens outside an activity context or for an empty list.
        provider::delete_data_for_users(new approved_userlist(\context_system::instance(), 'mod_documentcompliance', [1]));
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_documentcompliance', []));
        $this->assertSame(2, $DB->count_records(document_manager::TABLE));
    }
}
