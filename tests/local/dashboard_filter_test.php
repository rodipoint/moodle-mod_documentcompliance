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
 * Tests for the dashboard filter.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_filter::class)]
final class dashboard_filter_test extends \advanced_testcase {
    /**
     * Untrusted values are cleaned: unknown statuses dropped, negative ids zeroed.
     */
    public function test_from_array_validates(): void {
        $filter = dashboard_filter::from_array([
            'courseid' => -4,
            'activityid' => '7',
            'statuses' => [status::APPROVED, 'nonsense', status::REJECTED],
            'userid' => '-9',
        ]);
        $this->assertSame(0, $filter->courseid);
        $this->assertSame(7, $filter->activityid);
        $this->assertSame([status::APPROVED, status::REJECTED], $filter->statuses);
        $this->assertSame(0, $filter->userid);
    }

    /**
     * With no valid status the filter shows the reviewer's to-do list: submitted documents.
     */
    public function test_default_statuses(): void {
        $this->assertSame([status::SUBMITTED], dashboard_filter::from_array([])->statuses);
        $this->assertSame([status::SUBMITTED], dashboard_filter::from_array(['statuses' => ['bogus']])->statuses);
        $this->assertFalse(dashboard_filter::from_array([])->notsubmitted);
    }

    /**
     * The filter in words names what was chosen, or says that everything is included.
     */
    public function test_describe(): void {
        $activities = [
            7 => (object) ['id' => 7, 'name' => 'Licenses', 'course' => 2, 'coursename' => 'EMT'],
            8 => (object) ['id' => 8, 'name' => 'Clearance', 'course' => 3, 'coursename' => 'Nursing'],
        ];
        $this->assertSame(
            ['Course: All courses', 'Activity: All activities', 'Student: All students', 'Showing: Submitted'],
            dashboard_filter::from_array([])->describe($activities)
        );
        $course = dashboard_filter::from_array([
            'courseid' => 3,
            'statuses' => [status::REJECTED, dashboard_filter::NOT_SUBMITTED],
        ]);
        $this->assertSame(
            ['Course: Nursing', 'Activity: All activities', 'Student: All students', 'Showing: Rejected, Not submitted'],
            $course->describe($activities)
        );
        $activity = dashboard_filter::from_array(['activityid' => 7, 'userid' => 4])->describe($activities, 'Ann Lee');
        $this->assertSame(['Course: EMT', 'Activity: Licenses', 'Student: Ann Lee'], array_slice($activity, 0, 3));
    }

    /**
     * Images are off unless asked for, and the choice is kept in URL parameters.
     */
    public function test_images(): void {
        $this->assertArrayNotHasKey('images', dashboard_filter::from_array([])->url_params());
        $filter = dashboard_filter::from_array(['images' => 1]);
        $this->assertTrue($filter->images);
        $this->assertSame(['images' => 1, 'status[0]' => status::SUBMITTED], $filter->display_params());
        $this->assertTrue($filter->with_all_statuses()->images);
    }

    /**
     * "Not submitted" can be chosen alone or with statuses, and is kept in URL parameters.
     */
    public function test_not_submitted(): void {
        $alone = dashboard_filter::from_array(['statuses' => [dashboard_filter::NOT_SUBMITTED]]);
        $this->assertTrue($alone->notsubmitted);
        $this->assertSame([], $alone->statuses);
        $both = dashboard_filter::from_array(['statuses' => [dashboard_filter::NOT_SUBMITTED, status::REJECTED]]);
        $this->assertTrue($both->notsubmitted);
        $this->assertSame([status::REJECTED], $both->statuses);
        $params = $both->url_params();
        $this->assertSame([status::REJECTED, dashboard_filter::NOT_SUBMITTED], [$params['status[0]'], $params['status[1]']]);
    }

    /**
     * URL parameters carry every value, including each status.
     */
    public function test_url_params(): void {
        $filter = dashboard_filter::from_array([
            'courseid' => 2,
            'activityid' => 3,
            'statuses' => [status::DRAFT, status::EXPIRED],
            'userid' => 4,
        ]);
        $this->assertSame([
            'courseid' => 2,
            'activityid' => 3,
            'studentid' => 4,
            'status[0]' => status::DRAFT,
            'status[1]' => status::EXPIRED,
        ], $filter->url_params());

        $all = $filter->with_all_statuses();
        $this->assertSame(document_state::all(), $all->statuses);
        $this->assertTrue($all->notsubmitted);
        $this->assertSame([2, 3, 4], [$all->courseid, $all->activityid, $all->userid]);
    }

    /**
     * Course and activity choices narrow the user's own activities; ids outside them select nothing.
     */
    public function test_activity_ids(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $a1 = $generator->create_module('documentcompliance', ['course' => $course1->id]);
        $a2 = $generator->create_module('documentcompliance', ['course' => $course1->id]);
        $b1 = $generator->create_module('documentcompliance', ['course' => $course2->id]);
        $teacher = $generator->create_and_enrol($course1, 'teacher');
        $scope = new dashboard_scope((int) $teacher->id);

        $this->assertEqualsCanonicalizing([(int) $a1->id, (int) $a2->id], dashboard_filter::from_array([])->activity_ids($scope));
        $this->assertSame([(int) $a2->id], dashboard_filter::from_array(['activityid' => $a2->id])->activity_ids($scope));
        $this->assertSame([], dashboard_filter::from_array(['activityid' => $b1->id])->activity_ids($scope));
        $this->assertSame([], dashboard_filter::from_array(['courseid' => $course2->id])->activity_ids($scope));
        $this->assertCount(2, dashboard_filter::from_array(['courseid' => $course1->id])->activity_ids($scope));
    }
}
