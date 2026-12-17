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

namespace mod_documentcompliance\backup;

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\status;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for backing up and restoring activities with their documents.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\backup_documentcompliance_activity_task::class)]
#[CoversClass(\backup_documentcompliance_activity_structure_step::class)]
#[CoversClass(\restore_documentcompliance_activity_task::class)]
#[CoversClass(\restore_documentcompliance_activity_structure_step::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Back up a course and restore it as a new course.
     *
     * @param int $courseid Course to copy.
     * @param bool $users Include user data.
     * @return int New course id.
     */
    private function backup_and_restore(int $courseid, bool $users): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();

        $folder = 'mod_documentcompliance_' . ($users ? 'users' : 'nousers');
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($folder));
        $newcourseid = \restore_dbops::create_new_course('Copy', 'COPY' . (int) $users, get_course($courseid)->category);
        $rc = new \restore_controller(
            $folder,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    /**
     * A course with a two-document set, an approved document with a file and a notification record.
     *
     * @return array [course, activity, document, student, teacher]
     */
    private function fixture(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('documentcompliance', [
            'course' => $course->id,
            'name' => 'Licenses',
            'notifyexpired' => 0,
            'notifyexpiredsubject' => 'Gone',
            'notifyexpiredmsg' => 'Renew it',
            'coursecompleterenewtime' => 14 * DAYSECS,
            'items' => [
                ['name' => 'CPR'],
                ['name' => 'EMT', 'acceptednames' => "EMT-B\nEMT-P", 'required' => 0, 'validityperiod' => 2],
            ],
        ]);
        $emt = array_values(document_set::for_activity((int) $activity->id)->items())[1];
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $document = $plugingenerator->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $student->id,
            'itemid' => $emt->id,
            'documentname' => 'EMT-P',
            'status' => status::APPROVED,
            'signoffuserid' => $teacher->id,
            'signoffdecision' => 1,
        ]);
        $plugingenerator->create_document_file($document, 'scan.pdf', 'scan');
        document_manager::for_cm(get_coursemodule_from_id('documentcompliance', $activity->cmid))
            ->notifications()->record($document, 'approved');
        return [$course, $activity, $document, $student, $teacher];
    }

    /**
     * With user data, documents, files and notifications are restored with new references.
     */
    public function test_with_user_data(): void {
        global $DB;
        [$course, , $document, $student, $teacher] = $this->fixture();
        $newcourseid = $this->backup_and_restore((int) $course->id, true);

        $restored = $DB->get_record('documentcompliance', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('Licenses', $restored->name);
        $this->assertEquals(0, $restored->notifyexpired);
        $this->assertSame('Gone', $restored->notifyexpiredsubject);
        $this->assertSame('Renew it', $restored->notifyexpiredmsg);
        $this->assertEquals(14 * DAYSECS, $restored->coursecompleterenewtime);
        $items = array_values(document_set::for_activity((int) $restored->id)->items());
        $this->assert_items_restored($items);

        $copy = $DB->get_record(
            document_manager::TABLE,
            ['documentcompliance' => $restored->id],
            '*',
            MUST_EXIST
        );
        $this->assertSame((int) $items[1]->id, (int) $copy->itemid);
        $this->assertSame((int) $student->id, (int) $copy->userid);
        $this->assertSame((int) $teacher->id, (int) $copy->signoffuserid);
        $this->assertSame(status::APPROVED, $copy->status);
        $this->assertSame($document->documentname, $copy->documentname);
        $this->assertNotSame($document->uniqueid, $copy->uniqueid);
        $this->assertTrue($DB->record_exists('documentcompliance_notifications', ['documentid' => $copy->id]));

        $cm = get_coursemodule_from_instance('documentcompliance', $restored->id);
        $files = get_file_storage()->get_area_files(
            \context_module::instance($cm->id)->id,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $copy->id,
            'id',
            false
        );
        $this->assertSame(['scan.pdf'], array_values(array_map(fn($f) => $f->get_filename(), $files)));
    }

    /**
     * The restored set matches the fixture's: names, accepted names, order and per-item settings.
     *
     * @param \stdClass[] $items Restored items in order.
     */
    private function assert_items_restored(array $items): void {
        $this->assertSame(['CPR', 'EMT'], array_column($items, 'name'));
        $this->assertSame([1, 0], array_map('intval', array_column($items, 'required')));
        $this->assertSame("EMT-B\nEMT-P", $items[1]->acceptednames);
        $this->assertSame(2, (int) $items[1]->validityperiod);
    }

    /**
     * Without user data only the settings are copied.
     */
    public function test_without_user_data(): void {
        global $DB;
        [$course] = $this->fixture();
        $newcourseid = $this->backup_and_restore((int) $course->id, false);
        $restored = $DB->get_record('documentcompliance', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('Licenses', $restored->name);
        $this->assert_items_restored(array_values(document_set::for_activity((int) $restored->id)->items()));
        $this->assertFalse($DB->record_exists(document_manager::TABLE, ['documentcompliance' => $restored->id]));
    }

    /**
     * Links to the plugin's pages are encoded and decoded.
     */
    public function test_links(): void {
        global $CFG;
        $content = $CFG->wwwroot . '/mod/documentcompliance/view.php?id=12 and '
            . $CFG->wwwroot . '/mod/documentcompliance/index.php?id=3';
        $encoded = \backup_documentcompliance_activity_task::encode_content_links($content);
        $this->assertStringContainsString('$@DOCUMENTCOMPLIANCEVIEWBYID*12@$', $encoded);
        $this->assertStringContainsString('$@DOCUMENTCOMPLIANCEINDEX*3@$', $encoded);
        $this->assertNotEmpty(\restore_documentcompliance_activity_task::define_decode_rules());
        $this->assertNotEmpty(\restore_documentcompliance_activity_task::define_decode_contents());
        $this->assertIsArray(\restore_documentcompliance_activity_task::define_restore_log_rules());
        $this->assertIsArray(\restore_documentcompliance_activity_task::define_restore_log_rules_for_course());
    }
}
