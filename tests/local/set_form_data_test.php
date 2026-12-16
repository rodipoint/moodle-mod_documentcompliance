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
 * Tests for converting the activity form's item rows.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(set_form_data::class)]
final class set_form_data_test extends \advanced_testcase {
    /**
     * Rows become items keyed by row; blank names are dropped and missing fields are null.
     */
    public function test_to_items(): void {
        $items = set_form_data::to_items((object) [
            'itemid' => [0 => 4, 1 => 0, 2 => 0],
            'itemname' => [0 => 'EMT', 1 => '  ', 2 => 'CPR'],
            'itemrequired' => [0 => 1, 1 => 1, 2 => 0],
            'itemvalidityperiod' => [0 => 2],
        ]);
        $this->assertSame([0, 2], array_keys($items));
        $this->assertSame('EMT', $items[0]->name);
        $this->assertSame(4, $items[0]->id);
        $this->assertSame(2, $items[0]->validityperiod);
        $this->assertSame(0, $items[2]->required);
        $this->assertNull($items[2]->validityperiod);
        $this->assertNull($items[2]->acceptednames);
    }

    /**
     * Data without item rows, e.g. from a web service or an old caller, means "leave the set alone".
     */
    public function test_to_items_without_rows(): void {
        $this->assertNull(set_form_data::to_items(['name' => 'Activity']));
        $this->assertNull(set_form_data::to_items(['itemname' => 'EMT']));
        $this->assertSame([], set_form_data::to_items(['itemname' => ['']]));
    }

    /**
     * Items become rows, and rows round-trip back to the same items.
     */
    public function test_from_items_round_trip(): void {
        $items = [
            7 => (object) ['id' => 7, 'name' => 'EMT', 'acceptednames' => "EMT-B\nEMT-P", 'required' => 1,
                'documentidrequired' => 0, 'validityperiod' => 2, 'validityunit' => 'years'],
            9 => (object) ['id' => 9, 'name' => 'CPR', 'acceptednames' => null, 'required' => 0,
                'documentidrequired' => 1, 'validityperiod' => 6, 'validityunit' => 'months'],
        ];
        $rows = set_form_data::from_items($items);
        $this->assertSame([0 => 'EMT', 1 => 'CPR'], $rows['itemname']);
        $this->assertSame([0 => 7, 1 => 9], $rows['itemid']);
        $this->assertSame(array_values(set_form_data::FIELDS), array_keys($rows));
        $this->assertEquals(array_values($items), array_values(set_form_data::to_items($rows)));
        $this->assertSame(array_fill_keys(set_form_data::FIELDS, []), set_form_data::from_items([]));
    }

    /**
     * A new activity without items gets one required item named after it, with the site's validity default.
     */
    public function test_default_items(): void {
        $this->resetAfterTest();
        set_config('validityperiod', 3, 'mod_documentcompliance');
        set_config('validityunit', 'months', 'mod_documentcompliance');
        $items = set_form_data::default_items('First aid');
        $this->assertCount(1, $items);
        $this->assertSame('First aid', $items[0]->name);
        $this->assertSame(1, $items[0]->required);
        $this->assertSame(3, $items[0]->validityperiod);
        $this->assertSame('months', $items[0]->validityunit);
    }
}
