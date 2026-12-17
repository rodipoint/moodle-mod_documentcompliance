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

namespace mod_documentcompliance;

use mod_documentcompliance\completion\custom_completion;
use mod_documentcompliance\local\document_files;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_set;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Tests for the Moodle callbacks in lib.php.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('documentcompliance_supports')]
#[CoversFunction('documentcompliance_add_instance')]
#[CoversFunction('documentcompliance_update_instance')]
#[CoversFunction('documentcompliance_delete_instance')]
#[CoversFunction('documentcompliance_get_coursemodule_info')]
#[CoversFunction('documentcompliance_reset_course_form_defaults')]
#[CoversFunction('documentcompliance_reset_userdata')]
#[CoversFunction('documentcompliance_pluginfile')]
#[CoversClass(document_files::class)]
final class lib_test extends \advanced_testcase {
    /**
     * Load lib.php.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/mod/documentcompliance/lib.php');
    }

    /**
     * Supported features.
     */
    public function test_supports(): void {
        $this->assertTrue(documentcompliance_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertTrue(documentcompliance_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertFalse(documentcompliance_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertSame(MOD_PURPOSE_ASSESSMENT, documentcompliance_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(documentcompliance_supports('nosuchfeature'));
    }

    /**
     * Instances are created, updated and deleted with their documents.
     */
    public function test_instance_lifecycle(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1750000000);
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module(
            'documentcompliance',
            ['course' => $course->id, 'name' => 'First aid']
        );
        $this->assertSame(1750000000, (int) $DB->get_field('documentcompliance', 'timecreated', ['id' => $activity->id]));
        // Without item rows a new activity asks for one required document named after it.
        $items = array_values(document_set::for_activity((int) $activity->id)->items());
        $this->assertSame(['First aid'], array_column($items, 'name'));
        $this->assertSame(1, (int) $items[0]->required);

        $this->mock_clock_with_frozen(1750000100);
        $this->assertTrue(documentcompliance_update_instance((object) ['instance' => $activity->id, 'name' => 'Renamed']));
        $record = $DB->get_record('documentcompliance', ['id' => $activity->id]);
        $this->assertSame('Renamed', $record->name);
        $this->assertSame(1750000100, (int) $record->timemodified);
        // An update without item rows leaves the set alone.
        $this->assertSame(['First aid'], array_column(document_set::for_activity((int) $activity->id)->items(), 'name'));

        // An update with item rows replaces the set: the kept item is renamed and a second one added.
        $this->assertTrue(documentcompliance_update_instance((object) [
            'instance' => $activity->id,
            'name' => 'Renamed',
            'itemid' => [0 => $items[0]->id, 1 => 0],
            'itemname' => [0 => 'EMT', 1 => 'CPR'],
            'itemrequired' => [0 => 1, 1 => 0],
        ]));
        $updated = array_values(document_set::for_activity((int) $activity->id)->items());
        $this->assertSame(['EMT', 'CPR'], array_column($updated, 'name'));
        $this->assertSame($items[0]->id, $updated[0]->id);

        $user = $this->getDataGenerator()->create_user();
        $document = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $user->id,
        ]);
        $DB->insert_record('documentcompliance_notifications', (object) [
            'documentcompliance' => $activity->id,
            'documentid' => $document->id,
            'userid' => $user->id,
            'notificationtype' => 'submission',
            'timecreated' => 1,
        ]);
        $this->assertTrue(documentcompliance_delete_instance($activity->id));
        $this->assertFalse($DB->record_exists('documentcompliance', ['id' => $activity->id]));
        $this->assertFalse($DB->record_exists(document_manager::TABLE, ['documentcompliance' => $activity->id]));
        $this->assertFalse($DB->record_exists('documentcompliance_notifications', ['documentcompliance' => $activity->id]));
        $this->assertFalse($DB->record_exists(document_set::TABLE, ['documentcompliance' => $activity->id]));
        $this->assertFalse(documentcompliance_delete_instance($activity->id));
    }

    /**
     * Course module info carries the sign-off setting and, with automatic completion, the rule.
     */
    public function test_get_coursemodule_info(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $course->id,
            'requiresignoff' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiononapproval' => 1,
            'showdescription' => 1,
            'intro' => 'Upload your license',
        ]);
        $cm = get_coursemodule_from_id('documentcompliance', $activity->cmid);
        $info = documentcompliance_get_coursemodule_info($cm);
        $this->assertSame(0, $info->customdata['requiresignoff']);
        $this->assertSame([custom_completion::RULE => 1], $info->customdata['customcompletionrules']);
        $this->assertStringContainsString('Upload your license', $info->content);

        $manual = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $info = documentcompliance_get_coursemodule_info(get_coursemodule_from_id('documentcompliance', $manual->cmid));
        $this->assertArrayNotHasKey('customcompletionrules', $info->customdata);

        $cm->instance = -1;
        $this->assertFalse(documentcompliance_get_coursemodule_info($cm));
    }

    /**
     * Course reset removes documents only when asked to.
     */
    public function test_reset_userdata(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance');
        $document = $plugingenerator->create_document(['documentcompliance' => $activity->id, 'userid' => $user->id]);
        $plugingenerator->create_document_file($document);

        $this->assertSame(['reset_documentcompliance_documents' => 1], documentcompliance_reset_course_form_defaults($course));
        $this->assertSame([], documentcompliance_reset_userdata((object) ['courseid' => $course->id]));
        $this->assertTrue($DB->record_exists(document_manager::TABLE, ['id' => $document->id]));

        $status = documentcompliance_reset_userdata(
            (object) ['courseid' => $course->id, 'reset_documentcompliance_documents' => 1]
        );
        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);
        $this->assertFalse($DB->record_exists(document_manager::TABLE, ['id' => $document->id]));
        $context = \context_module::instance($activity->cmid);
        $this->assertTrue(get_file_storage()->is_area_empty($context->id, 'mod_documentcompliance', 'document'));
    }

    /**
     * Files are refused to other students, for other activities, other areas and missing files.
     */
    public function test_pluginfile_refusals(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $otheractivity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $owner = $generator->create_and_enrol($course, 'student');
        $snoop = $generator->create_and_enrol($course, 'student');
        $document = $generator->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $owner->id,
        ]);
        $generator->get_plugin_generator('mod_documentcompliance')->create_document_file($document, 'scan.pdf');
        $cm = get_coursemodule_from_id('documentcompliance', $activity->cmid);
        $othercm = get_coursemodule_from_id('documentcompliance', $otheractivity->cmid);
        $context = \context_module::instance($cm->id);

        $this->setUser($snoop);
        $this->assertFalse($this->serve($course, $cm, $context, 'document', [$document->id, 'scan.pdf']));
        // A preview shows the same data, so a student who may not see the document isn't even able to have one made.
        ob_start();
        imagepng(imagecreatetruecolor(20, 10));
        $png = $generator->get_plugin_generator('mod_documentcompliance')
            ->create_document_file($document, 'card.png', ob_get_clean());
        $preview = $png->get_contenthash() . '.jpg';
        $this->assertFalse($this->serve($course, $cm, $context, 'preview', [$document->id, $preview]));
        $this->assertTrue(get_file_storage()->is_area_empty($context->id, 'mod_documentcompliance', 'preview'));

        $this->setUser($owner);
        $this->assertFalse($this->serve($course, $cm, $context, 'preview', [$document->id, 'missing.jpg']));
        $this->assertFalse($this->serve($course, $cm, $context, 'intro', [$document->id, 'scan.pdf']));
        $coursecontext = \context_course::instance($course->id);
        $this->assertFalse($this->serve($course, $cm, $coursecontext, 'document', [$document->id, 'scan.pdf']));
        $this->assertFalse($this->serve(
            $course,
            $othercm,
            \context_module::instance($othercm->id),
            'document',
            [$document->id, 'scan.pdf']
        ));
        $this->assertFalse($this->serve($course, $cm, $context, 'document', [$document->id, 'missing.pdf']));
        $this->assertFalse($this->serve($course, $cm, $context, 'document', [$document->id, 'sub', 'scan.pdf']));
    }

    /**
     * Call the file-serving callback as a fresh request would, with a new page.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $cm Course module.
     * @param \context $context Context of the file.
     * @param string $filearea File area.
     * @param array $args Item id and path.
     * @return mixed What the callback returned.
     */
    private function serve(\stdClass $course, \stdClass $cm, \context $context, string $filearea, array $args): mixed {
        global $PAGE;
        $PAGE = new \moodle_page();
        return documentcompliance_pluginfile($course, $cm, $context, $filearea, $args, true);
    }
}
