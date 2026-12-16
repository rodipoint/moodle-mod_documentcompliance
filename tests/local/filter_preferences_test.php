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
 * Tests for the reviewer's saved status filter.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(filter_preferences::class)]
final class filter_preferences_test extends \advanced_testcase {
    /**
     * By default everything but approved is shown; saving ignores unknown values and is per user.
     */
    public function test_get_and_save(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $preferences = new filter_preferences((int) $user->id);

        $default = array_diff(document_state::all(), [status::APPROVED, document_state::REPLACED]);
        $this->assertSame(array_values($default), $preferences->get());

        $saved = $preferences->save([status::APPROVED, 'bogus', status::EXPIRED]);
        $this->assertSame([status::APPROVED, status::EXPIRED], $saved);
        $this->assertSame($saved, (new filter_preferences((int) $user->id))->get());
        $this->assertNotContains(status::APPROVED, (new filter_preferences((int) $other->id))->get());

        $this->assertSame([], $preferences->save([]));
    }
}
