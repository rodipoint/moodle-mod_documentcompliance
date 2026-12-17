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
 * Tests for the document status rules.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(status::class)]
final class status_test extends \advanced_testcase {
    /**
     * Every subset of statuses only contains known statuses.
     */
    public function test_subsets_are_known_statuses(): void {
        $subsets = [
            status::editable(),
            status::deletable(),
            status::awaiting_decision(),
            status::in_progress(true),
        ];
        foreach ($subsets as $subset) {
            $this->assertSame([], array_diff($subset, status::all()));
        }
    }

    /**
     * Approved and expired documents can't be edited, deleted or decided.
     */
    public function test_finished_documents_are_locked(): void {
        foreach ([status::APPROVED, status::EXPIRED] as $finished) {
            $this->assertNotContains($finished, status::editable());
            $this->assertNotContains($finished, status::deletable());
            $this->assertNotContains($finished, status::awaiting_decision());
            $this->assertNotContains($finished, status::in_progress(true));
        }
    }

    /**
     * A submitted document counts as provided, and no longer in progress, only without sign-off.
     */
    public function test_submitted_is_accepted_without_signoff(): void {
        $this->assertSame([status::APPROVED], status::accepted(true));
        $this->assertContains(status::SUBMITTED, status::accepted(false));
        $this->assertContains(status::SUBMITTED, status::in_progress(true));
        $this->assertNotContains(status::SUBMITTED, status::in_progress(false));
    }

    /**
     * Values for is_valid().
     *
     * @return array
     */
    public static function validity_provider(): array {
        return [
            'draft' => ['draft', true],
            'pending' => ['pending_approval', true],
            'expired' => ['expired', true],
            'empty' => ['', false],
            'wrong case' => ['Approved', false],
            'unknown' => ['deleted', false],
        ];
    }

    /**
     * is_valid() accepts only the known values, case-sensitively.
     *
     * @param string $value Value to check.
     * @param bool $expected Expected result.
     */
    #[DataProvider('validity_provider')]
    public function test_is_valid(string $value, bool $expected): void {
        $this->assertSame($expected, status::is_valid($value));
    }

    /**
     * Known statuses get their language string; unknown ones are returned as they are.
     */
    public function test_label(): void {
        $this->assertSame(get_string('status_approved', 'mod_documentcompliance'), status::label(status::APPROVED));
        foreach (status::all() as $value) {
            $this->assertNotSame('', status::label($value));
        }
        $this->assertSame('mystery', status::label('mystery'));
    }
}
