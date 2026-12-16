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
 * Converts between the activity form's repeated item fields and document set items.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * The activity form shows each set item as a row of repeated fields (itemname[0], itemname[1], ...).
 * This class turns submitted rows into items for {@see document_set::save()} and items back into rows.
 *
 * @package    mod_documentcompliance
 */
final class set_form_data {
    /** @var string[] Item field => form field. */
    public const FIELDS = [
        'id' => 'itemid',
        'name' => 'itemname',
        'acceptednames' => 'itemacceptednames',
        'required' => 'itemrequired',
        'documentidrequired' => 'itemdocumentidrequired',
        'validityperiod' => 'itemvalidityperiod',
        'validityunit' => 'itemvalidityunit',
    ];

    /**
     * The items in submitted form data; rows with a blank name are left out.
     *
     * @param stdClass|array $data Form data.
     * @return stdClass[]|null Items keyed by row number, or null when the data has no item rows.
     */
    public static function to_items(stdClass|array $data): ?array {
        $data = (array) $data;
        if (!isset($data['itemname']) || !is_array($data['itemname'])) {
            return null;
        }
        $items = [];
        foreach ($data['itemname'] as $row => $name) {
            if (trim((string) $name) === '') {
                continue;
            }
            $item = new stdClass();
            foreach (self::FIELDS as $field => $formfield) {
                $item->$field = $data[$formfield][$row] ?? null;
            }
            $items[$row] = $item;
        }
        return $items;
    }

    /**
     * Form rows showing the given items.
     *
     * @param stdClass[] $items Items in display order.
     * @return array Form field => [row => value].
     */
    public static function from_items(array $items): array {
        $rows = array_fill_keys(self::FIELDS, []);
        foreach (array_values($items) as $row => $item) {
            foreach (self::FIELDS as $field => $formfield) {
                $rows[$formfield][$row] = $item->$field ?? null;
            }
        }
        return $rows;
    }

    /**
     * The set a new activity gets when no items were given: one required document named after the activity,
     * with the site's default validity period.
     *
     * @param string $activityname Activity name.
     * @return stdClass[]
     */
    public static function default_items(string $activityname): array {
        $config = get_config('mod_documentcompliance');
        return [(object) [
            'name' => $activityname,
            'required' => 1,
            'documentidrequired' => 0,
            'validityperiod' => (int) ($config->validityperiod ?? 0),
            'validityunit' => (string) ($config->validityunit ?? validity::DEFAULT_UNIT),
        ]];
    }
}
