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
 * Tests for paging through submitted documents and those not submitted.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_listing::class)]
final class dashboard_listing_test extends \advanced_testcase {
    /**
     * Documents not submitted follow the submitted ones, sharing the page where they meet; none is lost or repeated.
     */
    public function test_paging(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        for ($i = 0; $i < 3; $i++) {
            $plugingenerator->create_document(['documentcompliance' => $activity->id, 'userid' => $student->id]);
        }
        $missing = array_map(fn($name) => (object) ['name' => $name], ['a', 'b', 'c', 'd']);
        $query = new dashboard_query([(int) $activity->id], dashboard_filter::from_array([]));
        $listing = new dashboard_listing($query, $missing);

        $this->assertSame([3, 4, 7], [$listing->count_submitted(), $listing->count_missing(), $listing->count()]);
        $pages = [];
        for ($page = 0; $page < 5; $page++) {
            $names = implode('', array_column($listing->missing($page, 2), 'name'));
            $pages[] = count($listing->submitted($page, 2)) . $names;
        }
        $this->assertSame(['2', '1a', '0bc', '0d', '0'], $pages);
    }

    /**
     * Without submitted documents, those not submitted start on the first page.
     */
    public function test_only_missing(): void {
        $filter = dashboard_filter::from_array(['statuses' => [dashboard_filter::NOT_SUBMITTED]]);
        $listing = new dashboard_listing(new dashboard_query([1], $filter), [(object) [], (object) []]);
        $this->assertSame(0, $listing->count_submitted());
        $this->assertSame([], $listing->submitted(0, 50));
        $this->assertCount(2, $listing->missing(0, 50));
    }
}
