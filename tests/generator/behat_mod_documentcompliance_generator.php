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
 * Behat data generator for mod_documentcompliance.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Lets features create documents with 'the following "mod_documentcompliance > documents" exist'.
 *
 * Columns: activity (idnumber), user (username), optionally item (set item name; the first item when left out),
 * and any document field such as documentname or status.
 *
 * @package    mod_documentcompliance
 */
class behat_mod_documentcompliance_generator extends behat_generator_base {
    /**
     * Entities this generator can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'documents' => [
                'singular' => 'document',
                'datagenerator' => 'document',
                'required' => ['activity', 'user'],
                'switchids' => ['activity' => 'cmid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Turn the course module id and item name into the ids the data generator expects.
     *
     * @param array $data Row data with cmid and optionally item.
     * @return array Row data with documentcompliance and optionally itemid.
     */
    protected function preprocess_document(array $data): array {
        global $DB;
        $data['documentcompliance'] = get_coursemodule_from_id('documentcompliance', $data['cmid'], 0, false, MUST_EXIST)->instance;
        unset($data['cmid']);
        if (isset($data['item'])) {
            $data['itemid'] = $DB->get_field(
                'documentcompliance_items',
                'id',
                ['documentcompliance' => $data['documentcompliance'], 'name' => $data['item']],
                MUST_EXIST
            );
            unset($data['item']);
        }
        return $data;
    }
}
