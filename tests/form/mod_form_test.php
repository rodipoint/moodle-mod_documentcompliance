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

use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\set_form_data;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/documentcompliance/mod_form.php');

/**
 * Tests for the document set rows of the activity settings form.
 *
 * mod_form.php sits outside the coverage scope (Moodle loads it by path), so this test declares no coverage.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class mod_form_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Activity with an EMT and a CPR item. */
    private \stdClass $activity;

    /**
     * A course with an activity asking for EMT and CPR, as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        // Availability rules are core's to validate, and need JSON these tests don't supply.
        set_config('enableavailability', 0);
        $this->course = $this->getDataGenerator()->create_course();
        $this->activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $this->course->id,
            'items' => [['name' => 'EMT'], ['name' => 'CPR', 'required' => 0]],
        ]);
    }

    /**
     * The settings form for editing the activity.
     *
     * @return \mod_documentcompliance_mod_form
     */
    private function edit_form(): \mod_documentcompliance_mod_form {
        global $COURSE, $PAGE;
        [$course, $cm] = get_course_and_cm_from_cmid($this->activity->cmid, 'documentcompliance');
        // Core's settings form reads the course from the page globals, as modedit.php sets them.
        $COURSE = $course;
        $PAGE->set_url('/course/modedit.php', ['update' => $cm->id]);
        $PAGE->set_cm($cm, $course);
        $current = (object) ((array) get_coursemodule_from_id('documentcompliance', $cm->id) + (array) $this->activity);
        $current->update = $cm->id;
        $current->instance = $this->activity->id;
        $form = new \mod_documentcompliance_mod_form($current, $cm->sectionnum, $cm, $course);
        $form->set_data($current);
        return $form;
    }

    /**
     * Item rows of submitted data for the current set, with changes.
     *
     * @param callable|null $change Changes the rows array.
     * @return array
     */
    private function rows(?callable $change = null): array {
        $rows = set_form_data::from_items(document_set::for_activity((int) $this->activity->id)->items());
        return $change ? $change($rows) : $rows;
    }

    /**
     * Item-related errors from validating data.
     *
     * @param array $rows Item rows.
     * @return array
     */
    private function item_errors(array $rows): array {
        // The hidden fields modedit.php always submits, which core's validation reads.
        $submitted = $rows + [
            'name' => 'Licenses',
            'course' => $this->course->id,
            'modulename' => 'documentcompliance',
            'instance' => $this->activity->id,
            'coursemodule' => $this->activity->cmid,
            'cmidnumber' => '',
        ];
        $errors = $this->edit_form()->validation($submitted, []);
        return array_filter($errors, fn($key) => str_starts_with($key, 'item'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The edit form starts with one row per existing item.
     */
    public function test_rows_loaded(): void {
        $form = $this->edit_form();
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        $this->assertSame('EMT', $mform->getElementValue('itemname[0]'));
        $this->assertSame('CPR', $mform->getElementValue('itemname[1]'));
    }

    /**
     * Unchanged rows are valid.
     */
    public function test_valid(): void {
        $this->assertSame([], $this->item_errors($this->rows()));
    }

    /**
     * Each expiration message has its own switch and texts, which start from the site settings.
     */
    public function test_expiration_message_defaults(): void {
        set_config('notifyexpired', 0, 'mod_documentcompliance');
        set_config('notifyexpiredsubject', 'Site subject', 'mod_documentcompliance');
        set_config('notifyexpiredmsg', '', 'mod_documentcompliance');
        // A new activity: an existing one shows its own values instead.
        $this->edit_form();
        $new = (object) [
            'instance' => '',
            'coursemodule' => '',
            'course' => $this->course->id,
            'modulename' => 'documentcompliance',
        ];
        $form = new \mod_documentcompliance_mod_form($new, 0, null, $this->course);
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        $this->assertSame('Site subject', $mform->_defaultValues['notifyexpiredsubject']);
        $this->assertEquals(0, $mform->_defaultValues['notifyexpired']);
        $this->assertSame(
            get_string('default_notifyexpiredmsg', 'mod_documentcompliance'),
            $mform->_defaultValues['notifyexpiredmsg']
        );
        $this->assertTrue($mform->elementExists('notifyexpirysubject'));
    }

    /**
     * Lead times must not be negative: the warning period, checked even when expiry messages are off because it also
     * decides what shows as expiring, and how early course completion is reset.
     */
    public function test_negative_lead_time(): void {
        $submitted = $this->rows() + [
            'name' => 'Licenses',
            'course' => $this->course->id,
            'modulename' => 'documentcompliance',
            'instance' => $this->activity->id,
            'coursemodule' => $this->activity->cmid,
            'cmidnumber' => '',
            'notifyexpiry' => 0,
        ];
        $this->assertArrayHasKey('notifyexpirytime', $this->edit_form()->validation($submitted + ['notifyexpirytime' => -1], []));
        $this->assertArrayNotHasKey('notifyexpirytime', $this->edit_form()->validation($submitted + ['notifyexpirytime' => 0], []));
        $errors = $this->edit_form()->validation($submitted + ['coursecompleterenewtime' => -1], []);
        $this->assertArrayHasKey('coursecompleterenewtime', $errors);
        $errors = $this->edit_form()->validation($submitted + ['coursecompleterenewtime' => 0], []);
        $this->assertArrayNotHasKey('coursecompleterenewtime', $errors);
    }

    /**
     * A set needs at least one document.
     */
    public function test_needs_an_item(): void {
        $rows = $this->rows(function (array $rows): array {
            $rows['itemname'] = [0 => '', 1 => ' '];
            return $rows;
        });
        $this->assertSame(['itemname[0]' => get_string('itemsrequired', 'mod_documentcompliance')], $this->item_errors($rows));
    }

    /**
     * A negative period or unknown unit is refused on its row.
     */
    public function test_invalid_validity(): void {
        $rows = $this->rows(function (array $rows): array {
            $rows['itemvalidityperiod'][1] = -1;
            $rows['itemvalidityunit'][0] = 'weeks';
            return $rows;
        });
        $errors = $this->item_errors($rows);
        $this->assertSame(['itemvaliditygroup[0]', 'itemvaliditygroup[1]'], array_keys($errors));
    }

    /**
     * An item can be removed while nobody has uploaded for it, but not after.
     */
    public function test_remove_item_with_documents(): void {
        $remove = function (array $rows): array {
            $rows['itemname'][1] = '';
            return $rows;
        };
        $this->assertSame([], $this->item_errors($this->rows($remove)));

        $cpr = array_values(document_set::for_activity((int) $this->activity->id)->items())[1];
        $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $this->getDataGenerator()->create_user()->id,
            'itemid' => $cpr->id,
        ]);
        $this->assertSame(
            ['itemname[1]' => get_string('itemhasdocuments', 'mod_documentcompliance', 'CPR')],
            $this->item_errors($this->rows($remove))
        );
    }
}
