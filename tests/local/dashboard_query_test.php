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
 * Tests for the dashboard's document query.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_query::class)]
final class dashboard_query_test extends \advanced_testcase {
    /**
     * Statuses, the student choice, paging order and activity limits all apply.
     */
    public function test_query(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1750000000);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $mine = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $other = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $ann = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $bob = $generator->create_and_enrol($course, 'student', ['firstname' => 'Bob', 'lastname' => 'Smith']);
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $make = function (\stdClass $activity, \stdClass $user, string $state, int $modified) use ($plugingenerator) {
            return $plugingenerator->create_document([
                'documentcompliance' => $activity->id,
                'userid' => $user->id,
                'status' => $state,
                'timemodified' => $modified,
            ]);
        };
        $old = $make($mine, $ann, status::SUBMITTED, 100);
        $new = $make($mine, $bob, status::SUBMITTED, 200);
        $make($mine, $bob, status::APPROVED, 300);
        $make($other, $ann, status::SUBMITTED, 400);

        $submitted = new dashboard_query([(int) $mine->id], dashboard_filter::from_array([]));
        $this->assertSame(2, $submitted->count());
        $this->assertSame([(int) $new->id, (int) $old->id], array_map('intval', array_keys($submitted->all())));
        $this->assertSame([(int) $old->id], array_map('intval', array_keys($submitted->page(1, 1))));

        $both = new dashboard_query(
            [(int) $mine->id, (int) $other->id],
            dashboard_filter::from_array(['statuses' => [status::SUBMITTED, status::APPROVED]])
        );
        $this->assertSame(4, $both->count());

        $one = dashboard_filter::from_array(['userid' => $ann->id]);
        $this->assertSame([(int) $old->id], array_keys((new dashboard_query([(int) $mine->id], $one))->all()));

        $outline = $submitted->outline();
        $this->assertEqualsCanonicalizing([(int) $new->id, (int) $old->id], array_keys($outline));
        $fields = ['id', 'documentcompliance', 'userid', 'itemid', 'status'];
        $this->assertSame($fields, array_keys((array) $outline[$old->id]));
        // Asking only for documents not submitted finds no submitted ones.
        $nostatus = dashboard_filter::from_array(['statuses' => [dashboard_filter::NOT_SUBMITTED]]);
        $none = new dashboard_query([(int) $mine->id], $nostatus);
        $this->assertSame([0, [], []], [$none->count(), $none->all(), $none->outline()]);

        // Calculated states can be asked for, and don't hide what a student has handed in.
        $cpr = $make($mine, $ann, status::APPROVED, 500);
        $renewal = $make($mine, $ann, status::APPROVED, 600);
        $query = fn(string ...$states) => new dashboard_query([(int) $mine->id], dashboard_filter::from_array([
            'statuses' => $states,
            'userid' => $ann->id,
        ]));
        $this->assertSame([(int) $cpr->id], array_keys($query(document_state::REPLACED)->all()));
        $this->assertSame([(int) $renewal->id], array_keys($query(status::APPROVED)->all()));
        $this->assertSame(0, $query(document_state::EXPIRING)->count());
        $everything = dashboard_filter::from_array(['userid' => $ann->id])->with_all_statuses();
        $outline = (new dashboard_query([(int) $mine->id], $everything))->outline();
        $this->assertSame(status::APPROVED, $outline[$cpr->id]->status);
        $this->assertCount(3, $outline);

        // Documents of deleted users are left out.
        delete_user($bob);
        $this->assertSame(1, $submitted->count());

        $none = new dashboard_query([], dashboard_filter::from_array([]));
        $this->assertSame(0, $none->count());
        $this->assertSame([], $none->all());
    }
}
