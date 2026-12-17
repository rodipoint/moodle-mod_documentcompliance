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
 * Tests for the states documents are shown in.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_state::class)]
final class document_state_test extends \advanced_testcase {
    /** @var int Frozen current time. */
    private const NOW = 1750000000;

    /** @var int Lead time of the activity. */
    private const LEADTIME = 30 * DAYSECS;

    /**
     * The student's documents for one item, oldest first, and the state each should show.
     *
     * @return array[] [status, seconds until it expires or null][], expected states, requiresignoff
     */
    public static function state_provider(): array {
        $a = status::APPROVED;
        $x = status::EXPIRED;
        $expiring = document_state::EXPIRING;
        $replaced = document_state::REPLACED;
        $year = YEARSECS;
        return [
            'valid' => [[[$a, $year]], [$a]],
            'no expiration date' => [[[$a, null]], [$a]],
            'last second before the warning period' => [[[$a, self::LEADTIME + 1]], [$a]],
            'warning period starts' => [[[$a, self::LEADTIME]], [$expiring]],
            'past its date, daily task not run yet' => [[[$a, -DAYSECS]], [$expiring]],
            'expired' => [[[$x, -DAYSECS]], [$x]],
            'renewed early' => [[[$a, DAYSECS], [$a, $year]], [$replaced, $a]],
            'renewed long before' => [[[$a, $year], [$a, $year]], [$replaced, $a]],
            'renewed after expiring' => [[[$x, -DAYSECS], [$a, $year]], [$replaced, $a]],
            'renewal is expiring too' => [[[$x, -DAYSECS], [$a, DAYSECS]], [$replaced, $expiring]],
            'only the newest expired one counts' => [[[$x, -$year], [$x, -DAYSECS]], [$replaced, $x]],
            'newer one expired first' => [[[$a, $year], [$x, -DAYSECS]], [$a, $replaced]],
            'three in a row' => [[[$x, -$year], [$a, DAYSECS], [$a, $year]], [$replaced, $replaced, $a]],
            'renewal is a draft' => [[[$a, DAYSECS], [status::DRAFT, $year]], [$expiring, status::DRAFT]],
            'renewal under review' => [[[$a, DAYSECS], [status::SUBMITTED, $year]], [$expiring, status::SUBMITTED]],
            'renewal pending' => [[[$a, DAYSECS], [status::PENDING_APPROVAL, $year]], [$expiring, status::PENDING_APPROVAL]],
            'renewal rejected' => [[[$x, -DAYSECS], [status::REJECTED, $year]], [$x, status::REJECTED]],
            'under review is never expiring' => [[[status::SUBMITTED, DAYSECS]], [status::SUBMITTED]],
            'self-certified' => [[[status::SUBMITTED, $year]], [status::SUBMITTED], 0],
            'self-certified, expiring' => [[[status::SUBMITTED, DAYSECS]], [$expiring], 0],
            'self-certified, renewed' => [
                [[status::SUBMITTED, DAYSECS], [status::SUBMITTED, $year]],
                [$replaced, status::SUBMITTED],
                0,
            ],
        ];
    }

    /**
     * Each document shows the state its date and the student's other documents give it.
     *
     * @param array[] $documents Status and seconds until expiry of each document, oldest first.
     * @param string[] $expected Expected states.
     * @param int $requiresignoff Activity's requiresignoff setting.
     */
    #[DataProvider('state_provider')]
    public function test_states(array $documents, array $expected, int $requiresignoff = 1): void {
        $activity = $this->activity(['requiresignoff' => $requiresignoff]);
        $student = $this->getDataGenerator()->create_user();
        $ids = [];
        foreach ($documents as [$status, $left]) {
            $ids[] = $this->document($activity, $student, $status, $left);
        }
        $states = $this->states($activity, document_state::all());
        $this->assertSame(array_combine($ids, $expected), $states);

        // Asking for one state finds exactly the documents in it.
        foreach (document_state::all() as $state) {
            $this->assertSame(array_filter($states, fn($s) => $s === $state), $this->states($activity, [$state]), $state);
        }
        $this->assertSame([], $this->states($activity, []));
    }

    /**
     * Only a document of the same student, for the same item, in the same activity replaces another.
     */
    public function test_replaced_only_by_own_document_for_the_item(): void {
        $items = ['items' => [['name' => 'EMT'], ['name' => 'CPR']]];
        $activity = $this->activity($items);
        $elsewhere = $this->activity($items);
        $student = $this->getDataGenerator()->create_user();
        $id = $this->document($activity, $student, status::APPROVED, YEARSECS);
        $this->document($activity, $this->getDataGenerator()->create_user(), status::APPROVED, YEARSECS);
        $this->document($elsewhere, $student, status::APPROVED, YEARSECS);
        $cpr = array_keys(document_set::for_activity((int) $activity->id)->items())[1];
        $this->document($activity, $student, status::APPROVED, YEARSECS, ['itemid' => $cpr]);

        $this->assertSame(status::APPROVED, $this->states($activity, document_state::all())[$id]);
    }

    /**
     * Each activity's own lead time applies; with none, a document is expiring only once its date has come.
     */
    public function test_lead_time(): void {
        $student = $this->getDataGenerator()->create_user();
        $activity = $this->activity(['notifyexpirytime' => 0, 'notifyexpiry' => 0]);
        $id = $this->document($activity, $student, status::APPROVED, 1);
        $this->assertSame([$id => status::APPROVED], $this->states($activity, document_state::all()));
        $this->assertSame([$id => document_state::EXPIRING], $this->states($activity, document_state::all(), self::NOW + 1));
    }

    /**
     * Every state has a name of its own, and a record read without its state shows its stored status.
     */
    public function test_names(): void {
        $labels = array_map(document_state::label(...), document_state::all());
        $this->assertSame($labels, array_unique($labels));
        $this->assertContains('Expiring', $labels);
        $this->assertSame([], array_diff(status::all(), document_state::all()));
        $this->assertSame('draft', document_state::for_document((object) ['status' => 'draft']));
        $this->assertSame('replaced', document_state::for_document((object) ['status' => 'approved', 'state' => 'replaced']));
    }

    /**
     * Create an activity.
     *
     * @param array $settings Activity settings.
     * @return \stdClass
     */
    private function activity(array $settings): \stdClass {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        return $this->getDataGenerator()->create_module('documentcompliance', $settings + [
            'course' => $this->getDataGenerator()->create_course()->id,
            'notifyexpirytime' => self::LEADTIME,
        ]);
    }

    /**
     * Create a document.
     *
     * @param \stdClass $activity Activity.
     * @param \stdClass $student Owner.
     * @param string $status Stored status.
     * @param int|null $left Seconds until it expires, or null for no expiration date.
     * @param array $fields More fields.
     * @return int Its id.
     */
    private function document(\stdClass $activity, \stdClass $student, string $status, ?int $left, array $fields = []): int {
        return (int) $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document($fields + [
            'documentcompliance' => $activity->id,
            'userid' => $student->id,
            'status' => $status,
            'expirationdate' => $left === null ? null : self::NOW + $left,
        ])->id;
    }

    /**
     * The states of an activity's documents.
     *
     * @param \stdClass $activity Activity.
     * @param string[] $states States to look for.
     * @param int $now Current time.
     * @return string[] Document id => state, oldest first.
     */
    private function states(\stdClass $activity, array $states, int $now = self::NOW): array {
        global $DB;
        [$sql, $params] = document_state::sql('d.documentcompliance = :activity', ['activity' => $activity->id], $now, $states);
        return array_map(document_state::for_document(...), $DB->get_records_sql($sql . ' ORDER BY s.id', $params));
    }
}
