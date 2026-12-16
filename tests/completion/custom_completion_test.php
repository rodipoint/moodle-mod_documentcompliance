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

namespace mod_documentcompliance\completion;

use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\status;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the "complete on approval" rule.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(custom_completion::class)]
final class custom_completion_test extends \advanced_testcase {
    /**
     * Status of the student's only document, sign-off setting and whether the activity is complete.
     *
     * @return array
     */
    public static function state_provider(): array {
        return [
            'nothing yet' => [null, 1, false],
            'approved' => [status::APPROVED, 1, true],
            'submitted, sign-off required' => [status::SUBMITTED, 1, false],
            'submitted, self-certified' => [status::SUBMITTED, 0, true],
            'pending' => [status::PENDING_APPROVAL, 1, false],
            'rejected' => [status::REJECTED, 0, false],
            'expired' => [status::EXPIRED, 0, false],
            'draft' => [status::DRAFT, 0, false],
        ];
    }

    /**
     * The activity is complete while the student has a valid document. Someone else's doesn't count.
     *
     * @param string|null $status Status of the student's document, or null for none.
     * @param int $requiresignoff Activity's requiresignoff setting.
     * @param bool $complete Whether the activity should be complete.
     */
    #[DataProvider('state_provider')]
    public function test_get_state(?string $status, int $requiresignoff, bool $complete): void {
        $this->resetAfterTest();
        $statuses = $status === null ? [] : [$status];
        $this->assertSame($complete, $this->is_complete($statuses, $requiresignoff));
    }

    /**
     * Whatever becomes of a newer upload, an approved document keeps the activity complete until it expires.
     *
     * @param string|null $status Status of the newer document, or null for none.
     * @param int $requiresignoff Activity's requiresignoff setting.
     * @param bool $alone Whether the newer document alone completes the activity.
     */
    #[DataProvider('state_provider')]
    public function test_renewal_keeps_completion(?string $status, int $requiresignoff, bool $alone): void {
        $this->resetAfterTest();
        $newer = $status === null ? [] : [$status];
        $this->assertTrue($this->is_complete([status::APPROVED, ...$newer], $requiresignoff));
        // Once the older one expires, only the newer one is left to count.
        $this->assertSame($alone, $this->is_complete([status::EXPIRED, ...$newer], $requiresignoff));
    }

    /**
     * Whether a new activity is complete for a new student with documents in the given statuses.
     *
     * @param string[] $statuses Statuses of the student's documents for one item, oldest first.
     * @param int $requiresignoff Activity's requiresignoff setting.
     * @return bool
     */
    private function is_complete(array $statuses, int $requiresignoff): bool {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $activity = $generator->create_module('documentcompliance', [
            'course' => $course->id,
            'requiresignoff' => $requiresignoff,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiononapproval' => 1,
        ]);
        $student = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $base = ['documentcompliance' => $activity->id];
        $plugingenerator->create_document($base + ['userid' => $other->id, 'status' => status::APPROVED]);
        foreach ($statuses as $status) {
            $plugingenerator->create_document($base + ['userid' => $student->id, 'status' => $status]);
        }
        $cm = get_fast_modinfo($course)->get_cm($activity->cmid);
        $state = (new custom_completion($cm, (int) $student->id))->get_state(custom_completion::RULE);
        return $state === COMPLETION_COMPLETE;
    }

    /**
     * Latest status per item of an EMT (required) + CPR (required) + Fitness (optional) set, and the outcome.
     *
     * @return array
     */
    public static function set_provider(): array {
        $a = status::APPROVED;
        return [
            'all required approved' => [['EMT' => $a, 'CPR' => $a], true],
            'one required missing' => [['EMT' => $a, 'Fitness' => $a], false],
            'one required rejected' => [['EMT' => $a, 'CPR' => status::REJECTED], false],
            'optional item rejected does not matter' => [['EMT' => $a, 'CPR' => $a, 'Fitness' => status::REJECTED], true],
            'nothing' => [[], false],
        ];
    }

    /**
     * With several documents, every required item needs an approved document.
     *
     * @param array $latest Item name => status of the latest document.
     * @param bool $complete Whether the activity should be complete.
     */
    #[DataProvider('set_provider')]
    public function test_get_state_for_set(array $latest, bool $complete): void {
        $this->resetAfterTest();
        [$course, $activity, $items] = $this->set_activity([
            ['name' => 'EMT'],
            ['name' => 'CPR'],
            ['name' => 'Fitness', 'required' => 0],
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance');
        $base = ['documentcompliance' => $activity->id, 'userid' => $student->id];
        foreach ($latest as $name => $state) {
            $plugingenerator->create_document($base + ['itemid' => $items[$name], 'status' => $state]);
        }

        $completion = new custom_completion(get_fast_modinfo($course)->get_cm($activity->cmid), (int) $student->id);
        $this->assertSame($complete ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE, $completion->get_state(custom_completion::RULE));
    }

    /**
     * A set of only optional documents is complete once any one is approved.
     */
    public function test_get_state_optional_only(): void {
        $this->resetAfterTest();
        [$course, $activity, $items] = $this->set_activity([['name' => 'A', 'required' => 0], ['name' => 'B', 'required' => 0]]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm($activity->cmid);
        $completion = new custom_completion($cm, (int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state(custom_completion::RULE));

        $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $student->id,
            'itemid' => $items['B'],
            'status' => status::APPROVED,
        ]);
        $completion = new custom_completion($cm, (int) $student->id);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state(custom_completion::RULE));
    }

    /**
     * A course with completion and an activity with the given set.
     *
     * @param array[] $items Set items.
     * @return array [course, activity, item name => item id]
     */
    private function set_activity(array $items): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $activity = $generator->create_module('documentcompliance', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiononapproval' => 1,
            'items' => $items,
        ]);
        $ids = [];
        foreach (document_set::for_activity((int) $activity->id)->items() as $item) {
            $ids[$item->name] = (int) $item->id;
        }
        return [$course, $activity, $ids];
    }

    /**
     * Rule metadata.
     */
    public function test_metadata(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $activity = $this->getDataGenerator()->create_module('documentcompliance', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiononapproval' => 1,
        ]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cm = get_fast_modinfo($course)->get_cm($activity->cmid);
        $completion = new custom_completion($cm, (int) $user->id);

        $this->assertSame([custom_completion::RULE], custom_completion::get_defined_custom_rules());
        $this->assertArrayHasKey(custom_completion::RULE, $completion->get_custom_rule_descriptions());
        $this->assertSame(['completionview', custom_completion::RULE], $completion->get_sort_order());
        $this->assertTrue($completion->is_defined(custom_completion::RULE));
        $this->expectException(\coding_exception::class);
        $completion->get_state('nosuchrule');
    }
}
