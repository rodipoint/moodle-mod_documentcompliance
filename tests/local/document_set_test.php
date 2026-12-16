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

/**
 * Tests for the document set.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_set::class)]
final class document_set_test extends \advanced_testcase {
    /** @var int Frozen current time. */
    private const NOW = 1750000000;

    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \frozen_clock Frozen clock. */
    private \frozen_clock $clock;

    /**
     * An activity with a required EMT item and an optional CPR item.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->clock = $this->mock_clock_with_frozen(self::NOW);
        $course = $this->getDataGenerator()->create_course();
        $this->activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $course->id,
            'items' => [
                ['name' => 'EMT', 'acceptednames' => "EMT-B\nEMT-P", 'validityperiod' => 2, 'validityunit' => 'years'],
                ['name' => 'CPR', 'required' => 0, 'documentidrequired' => 1],
            ],
        ]);
    }

    /**
     * The activity's set.
     *
     * @return document_set
     */
    private function set(): document_set {
        return document_set::for_activity((int) $this->activity->id);
    }

    /**
     * Items come back in order with their settings, and only required ones count for completion.
     */
    public function test_items(): void {
        $set = $this->set();
        $items = array_values($set->items());
        $this->assertSame(['EMT', 'CPR'], array_column($items, 'name'));
        $this->assertSame([0, 1], array_map('intval', array_column($items, 'sortorder')));
        $this->assertSame(2, (int) $items[0]->validityperiod);
        $this->assertSame(1, (int) $items[1]->documentidrequired);
        $this->assertSame([(int) $items[0]->id], $set->required_ids());
        $this->assertSame('CPR', $set->get((int) $items[1]->id)->name);
        $this->assertSame([], document_set::for_activity(-1)->items());
    }

    /**
     * An item of another activity, or an unknown id, is refused.
     */
    public function test_get_refuses_foreign_item(): void {
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $course->id]);
        $foreign = array_key_first(document_set::for_activity((int) $other->id)->items());
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invaliditem', 'mod_documentcompliance'));
        $this->set()->get((int) $foreign);
    }

    /**
     * Names a document may take: the accepted names, else the item name.
     */
    public function test_names_for(): void {
        $messy = (object) ['name' => 'EMT', 'acceptednames' => " EMT-B\n\nEMT-P\nEMT-B "];
        $this->assertSame(['EMT-B', 'EMT-P'], document_set::names_for($messy));
        $this->assertSame(['CPR'], document_set::names_for((object) ['name' => 'CPR', 'acceptednames' => null]));
        $this->assertSame(['CPR'], document_set::names_for((object) ['name' => 'CPR', 'acceptednames' => " \n "]));
    }

    /**
     * Saving updates kept items, adds new ones, removes missing ones and cleans the values.
     */
    public function test_save(): void {
        global $DB;
        $set = $this->set();
        [$emt, $cpr] = array_values($set->items());
        $this->clock->bump(60);
        $set->save([
            (object) ['name' => ' Driving license ', 'validityperiod' => -3, 'validityunit' => 'fortnights'],
            (object) ['id' => $emt->id, 'name' => 'EMT', 'acceptednames' => "EMT-P\n EMT-P \n", 'required' => 1],
            (object) ['id' => 999999, 'name' => str_repeat('x', 300)],
        ]);

        $items = array_values($set->items());
        $this->assertSame(['Driving license', 'EMT', str_repeat('x', document_set::MAX_NAME_LENGTH)], array_column($items, 'name'));
        // An id outside the set is treated as a new item rather than updating another activity's row.
        $this->assertNotEquals(999999, $items[2]->id);
        $this->assertSame($emt->id, $items[1]->id);
        $this->assertSame('EMT-P', $items[1]->acceptednames);
        $this->assertSame(self::NOW, (int) $items[1]->timecreated);
        $this->assertSame(self::NOW + 60, (int) $items[1]->timemodified);
        $this->assertSame(0, (int) $items[0]->validityperiod);
        $this->assertSame(validity::DEFAULT_UNIT, $items[0]->validityunit);
        $this->assertSame(0, (int) $items[0]->required);
        $this->assertNull($items[0]->acceptednames);
        $this->assertFalse($DB->record_exists(document_set::TABLE, ['id' => $cpr->id]));
    }

    /**
     * An item with uploaded documents can't be removed, and nothing else is lost when that's refused.
     */
    public function test_save_refuses_removing_item_with_documents(): void {
        $set = $this->set();
        [$emt, $cpr] = array_values($set->items());
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $student->id,
            'itemid' => $cpr->id,
        ]);
        $this->assertTrue($set->has_documents((int) $cpr->id));
        $this->assertFalse($set->has_documents((int) $emt->id));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('itemhasdocuments', 'mod_documentcompliance', 'CPR'));
        $set->save([(object) ['id' => $emt->id, 'name' => 'EMT']]);
    }

    /**
     * Deleting the set removes only this activity's items.
     */
    public function test_delete_all(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $course->id]);
        $set = $this->set();
        $set->items();
        $set->delete_all();
        $this->assertSame([], $set->items());
        $this->assertSame(1, $DB->count_records(document_set::TABLE, ['documentcompliance' => $other->id]));
    }

    /**
     * The test generator's Behat-friendly "documents" column makes one required item per name.
     */
    public function test_generator_documents_column(): void {
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $course->id,
            'documents' => 'EMT, CPR ,',
        ]);
        $items = array_values(document_set::for_activity((int) $activity->id)->items());
        $this->assertSame(['EMT', 'CPR'], array_column($items, 'name'));
        $this->assertSame([1, 1], array_map('intval', array_column($items, 'required')));
    }
}
