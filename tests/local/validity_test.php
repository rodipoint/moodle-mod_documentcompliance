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
 * Tests for validity period calculations.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(validity::class)]
final class validity_test extends \advanced_testcase {
    /**
     * Periods and how they are described.
     *
     * @return array
     */
    public static function describe_provider(): array {
        return [
            'no limit' => [0, 'years', ''],
            'negative' => [-3, 'years', ''],
            'one year' => [1, 'years', '1 year'],
            'two years' => [2, 'years', '2 years'],
            'one day' => [1, 'days', '1 day'],
            'days under a year' => [30, 'days', '30 days'],
            'whole years of days' => [730, 'days', '2 years'],
            'years and days' => [395, 'days', '1 year, 30 days'],
            'months under a year' => [6, 'months', '6 months'],
            'years and months' => [14, 'months', '1 year, 2 months'],
            'unknown unit is years' => [3, 'weeks', '3 years'],
        ];
    }

    /**
     * describe() gives readable periods, folding long ones into years.
     *
     * @param int $period Period.
     * @param string $unit Unit.
     * @param string $expected Description.
     */
    #[DataProvider('describe_provider')]
    public function test_describe(int $period, string $unit, string $expected): void {
        $this->assertSame($expected, validity::describe((object) ['validityperiod' => $period, 'validityunit' => $unit]));
    }

    /**
     * Without a period or an issue date there is no maximum.
     */
    public function test_max_expiration_without_limit(): void {
        $this->assertNull(validity::max_expiration((object) ['validityperiod' => 0, 'validityunit' => 'years'], 1000));
        $this->assertNull(validity::max_expiration((object) ['validityperiod' => 2, 'validityunit' => 'years'], 0));
        $this->assertNull(validity::max_expiration((object) [], 1000));
    }

    /**
     * The maximum uses calendar arithmetic in the user's timezone.
     */
    public function test_max_expiration_calendar(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'Europe/London']));
        $tz = new \DateTimeZone('Europe/London');
        $issue = (new \DateTime('2025-03-15 10:00', $tz))->getTimestamp();

        $years = validity::max_expiration((object) ['validityperiod' => 2, 'validityunit' => 'years'], $issue);
        $this->assertSame((new \DateTime('2027-03-15 10:00', $tz))->getTimestamp(), $years);

        $months = validity::max_expiration((object) ['validityperiod' => 1, 'validityunit' => 'months'], $issue);
        $this->assertSame((new \DateTime('2025-04-15 10:00', $tz))->getTimestamp(), $months);

        $days = validity::max_expiration((object) ['validityperiod' => 20, 'validityunit' => 'days'], $issue);
        $this->assertSame((new \DateTime('2025-04-04 10:00', $tz))->getTimestamp(), $days);
    }

    /**
     * end_of_day() moves to 23:59:59 in the given user's timezone, or the current user's.
     */
    public function test_end_of_day(): void {
        $this->resetAfterTest();
        $sydney = $this->getDataGenerator()->create_user(['timezone' => 'Australia/Sydney']);
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'America/New_York']));
        $noonutc = (new \DateTime('2025-06-10 12:00', new \DateTimeZone('UTC')))->getTimestamp();

        $expected = (new \DateTime('2025-06-10 23:59:59', new \DateTimeZone('America/New_York')))->getTimestamp();
        $this->assertSame($expected, validity::end_of_day($noonutc));

        // Noon UTC is already 22:00 on the same day in Sydney.
        $expected = (new \DateTime('2025-06-10 23:59:59', new \DateTimeZone('Australia/Sydney')))->getTimestamp();
        $this->assertSame($expected, validity::end_of_day($noonutc, $sydney));
    }

    /**
     * year_of() reads the year in the current user's timezone.
     */
    public function test_year_of(): void {
        $this->resetAfterTest();
        $newyear = (new \DateTime('2026-01-01 02:00', new \DateTimeZone('UTC')))->getTimestamp();

        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'Europe/London']));
        $this->assertSame(2026, validity::year_of($newyear));
        // Two in the morning UTC on New Year's Day is still the evening before in New York.
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'America/New_York']));
        $this->assertSame(2025, validity::year_of($newyear));
    }

    /**
     * The allowed units.
     */
    public function test_units(): void {
        $this->assertSame(['days', 'months', 'years'], validity::units());
    }
}
