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
 * Tests for resetting a user's course completion.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(course_completion_reset::class)]
final class course_completion_reset_test extends \advanced_testcase {
    /**
     * Expiry resets course completion only when the activity renews it and the document's item is required.
     */
    public function test_applies(): void {
        $renews = (object) ['coursecompleterenew' => 1];
        $keeps = (object) ['coursecompleterenew' => 0];
        $required = (object) ['itemrequired' => 1];
        $optional = (object) ['itemrequired' => 0];

        $this->assertTrue(course_completion_reset::applies($renews, $required));
        $this->assertFalse(course_completion_reset::applies($renews, $optional));
        $this->assertFalse(course_completion_reset::applies($keeps, $required));
        // A document read without its item's flag never triggers a reset.
        $this->assertFalse(course_completion_reset::applies($renews, (object) []));
    }

    /**
     * The reset falls due on the expiration date, or the lead time before it when the activity has one.
     */
    public function test_due_time(): void {
        $document = (object) ['expirationdate' => 1000000];
        $ondate = (object) ['coursecompleterenew' => 1, 'coursecompleterenewtime' => 0];
        $early = (object) ['coursecompleterenew' => 1, 'coursecompleterenewtime' => 3600];

        $this->assertFalse(course_completion_reset::is_early($ondate));
        $this->assertSame(1000000, course_completion_reset::due_time($ondate, $document));
        $this->assertTrue(course_completion_reset::is_early($early));
        $this->assertSame(1000000 - 3600, course_completion_reset::due_time($early, $document));
        // A lead time means nothing while the reset itself is off, and an activity read without it resets on the date.
        $off = (object) ['coursecompleterenew' => 0, 'coursecompleterenewtime' => 3600];
        $this->assertFalse(course_completion_reset::is_early($off));
        $this->assertSame(1000000, course_completion_reset::due_time((object) ['coursecompleterenew' => 1], $document));
    }

    /**
     * Only the given user's completion in the given course is removed.
     */
    public function test_reset(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $othercourse = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $otherpage = $generator->create_module('page', ['course' => $othercourse->id]);
        $user = $generator->create_user();
        $bystander = $generator->create_user();

        foreach ([$user, $bystander] as $who) {
            foreach ([[$course, $page], [$othercourse, $otherpage]] as [$c, $cm]) {
                $DB->insert_record('course_modules_completion', (object) [
                    'coursemoduleid' => $cm->cmid,
                    'userid' => $who->id,
                    'completionstate' => COMPLETION_COMPLETE,
                    'timemodified' => 1,
                ]);
                $DB->insert_record('course_completions', (object) ['userid' => $who->id, 'course' => $c->id, 'timecompleted' => 1]);
                $DB->insert_record('course_completion_crit_compl', (object) [
                    'userid' => $who->id,
                    'course' => $c->id,
                    'criteriaid' => 1,
                    'timecompleted' => 1,
                ]);
            }
        }

        (new course_completion_reset((int) $course->id))->reset((int) $user->id);

        $mine = ['userid' => $user->id, 'coursemoduleid' => $page->cmid];
        $this->assertFalse($DB->record_exists('course_modules_completion', $mine));
        $this->assertFalse($DB->record_exists('course_completions', ['userid' => $user->id, 'course' => $course->id]));
        $this->assertFalse($DB->record_exists('course_completion_crit_compl', ['userid' => $user->id, 'course' => $course->id]));
        $elsewhere = ['userid' => $user->id, 'coursemoduleid' => $otherpage->cmid];
        $this->assertTrue($DB->record_exists('course_modules_completion', $elsewhere));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $user->id, 'course' => $othercourse->id]));
        $this->assertSame(3, $DB->count_records('course_modules_completion'));
        $this->assertSame(2, $DB->count_records('course_completions', ['userid' => $bystander->id]));
    }
}
