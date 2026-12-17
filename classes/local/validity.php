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

/**
 * Credential validity period: how long after its issue date a credential may stay valid.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use core_date;
use DateTime;
use stdClass;

/**
 * Validity period calculations for a document set item (its validityperiod and validityunit settings).
 *
 * @package    mod_documentcompliance
 */
final class validity {
    /** @var string Unit used when no valid unit is stored. */
    public const DEFAULT_UNIT = 'years';

    /** @var array<string, int> How many of each unit make up one year, for describing long periods in years. */
    private const PER_YEAR = ['days' => 365, 'months' => 12, 'years' => 1];

    /**
     * Units allowed for a validity period.
     *
     * @return string[]
     */
    public static function units(): array {
        return array_keys(self::PER_YEAR);
    }

    /**
     * Human-readable validity period, e.g. "2 years" or "2 years, 30 days".
     *
     * @param stdClass $settings Set item, or anything with validityperiod and validityunit.
     * @return string Empty string when there is no validity limit.
     */
    public static function describe(stdClass $settings): string {
        $period = self::period($settings);
        if ($period <= 0) {
            return '';
        }
        $unit = self::unit($settings);
        // Express periods of a year or more in years, plus any remaining days or months.
        $peryear = self::PER_YEAR[$unit];
        if ($unit !== 'years' && $period >= $peryear) {
            $yearstr = self::unit_string(intdiv($period, $peryear), 'years');
            $remainder = $period % $peryear;
            if ($remainder === 0) {
                return $yearstr;
            }
            return get_string('validity_compound', 'mod_documentcompliance', (object) [
                'years' => $yearstr,
                'remainder' => self::unit_string($remainder, $unit),
            ]);
        }
        return self::unit_string($period, $unit);
    }

    /**
     * Latest allowed expiration date for a credential issued on $issuedate.
     *
     * Uses calendar arithmetic in the current user's timezone (the one the date selectors use),
     * so "2 years" from 15 March 2025 is 15 March 2027.
     *
     * @param stdClass $settings Set item, or anything with validityperiod and validityunit.
     * @param int $issuedate Issue date timestamp.
     * @return int|null Timestamp, or null when there is no validity limit.
     */
    public static function max_expiration(stdClass $settings, int $issuedate): ?int {
        $period = self::period($settings);
        if ($period <= 0 || $issuedate <= 0) {
            return null;
        }
        $date = new DateTime('@' . $issuedate);
        $date->setTimezone(core_date::get_user_timezone_object());
        $date->modify('+' . $period . ' ' . self::unit($settings));
        return $date->getTimestamp();
    }

    /**
     * The calendar year a time falls in, in the current user's timezone.
     *
     * @param int $timestamp Time.
     * @return int Year, e.g. 2026.
     */
    public static function year_of(int $timestamp): int {
        $date = new DateTime('@' . $timestamp);
        $date->setTimezone(core_date::get_user_timezone_object());
        return (int) $date->format('Y');
    }

    /**
     * Move a timestamp to 23:59:59 on the same day in a user's timezone,
     * so a credential stays valid for the whole of its expiration day.
     *
     * @param int $timestamp Any time on the day.
     * @param stdClass|null $user Whose timezone to use; the current user when null.
     * @return int
     */
    public static function end_of_day(int $timestamp, ?stdClass $user = null): int {
        $timezone = $user ? core_date::get_user_timezone($user) : core_date::get_user_timezone();
        $date = new DateTime('@' . $timestamp);
        $date->setTimezone(core_date::get_user_timezone_object($timezone));
        $date->setTime(23, 59, 59);
        return $date->getTimestamp();
    }

    /**
     * The validity period as a whole number (0 when unset).
     *
     * @param stdClass $settings Set item, or anything with validityperiod and validityunit.
     * @return int
     */
    private static function period(stdClass $settings): int {
        return (int) ($settings->validityperiod ?? 0);
    }

    /**
     * The validity unit, falling back to years for an unknown value.
     *
     * @param stdClass $settings Set item, or anything with validityperiod and validityunit.
     * @return string
     */
    private static function unit(stdClass $settings): string {
        $unit = $settings->validityunit ?? '';
        return in_array($unit, self::units(), true) ? $unit : self::DEFAULT_UNIT;
    }

    /**
     * Human-readable count of one unit, e.g. "1 day" or "30 days".
     *
     * @param int $count Number of units.
     * @param string $unit One of self::units().
     * @return string
     */
    private static function unit_string(int $count, string $unit): string {
        $key = $count === 1 ? 'validity_' . rtrim($unit, 's') : 'validity_' . $unit;
        return get_string($key, 'mod_documentcompliance', $count);
    }
}
