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

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\document_state;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for status badge colors.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(status_badge::class)]
final class status_badge_test extends \advanced_testcase {
    /**
     * Every state has its own color, and anything else gets a plain badge.
     */
    public function test_classes(): void {
        $plain = status_badge::classes(dashboard_filter::NOT_SUBMITTED);
        $classes = array_map(status_badge::classes(...), document_state::all());

        $this->assertNotContains($plain, $classes);
        $this->assertSame($classes, array_unique($classes));
        $this->assertSame($plain, status_badge::classes('nosuchstatus'));
    }
}
