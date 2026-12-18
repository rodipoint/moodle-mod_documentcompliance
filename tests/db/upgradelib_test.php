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

namespace mod_documentcompliance\db;

use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/documentcompliance/db/upgradelib.php');

/**
 * Tests for the upgrade helpers.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('documentcompliance_add_missing_fields')]
final class upgradelib_test extends \advanced_testcase {
    /**
     * Only the fields the table lacks are added, so running a step again changes nothing.
     */
    public function test_add_missing_fields(): void {
        $table = new \xmldb_table('documentcompliance');
        $present = new \xmldb_field('present');
        $missing = new \xmldb_field('missing');

        $dbman = $this->createMock(\database_manager::class);
        $dbman->method('field_exists')->willReturnCallback(
            fn(\xmldb_table $t, \xmldb_field $field) => $field === $present
        );
        $dbman->expects($this->once())->method('add_field')->with($table, $missing);

        documentcompliance_add_missing_fields($dbman, $table, [$present, $missing]);
    }
}
