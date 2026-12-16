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
 * The documents an activity asks for.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use core\clock;
use stdClass;

/**
 * Reads and saves the items of one activity's document set, e.g. "EMT" and "CPR".
 *
 * Each item is a document the student uploads and a reviewer decides on separately. Items carry
 * their own validity period and ID-number rule. Required items must all be approved to complete
 * the activity; optional ones are tracked but don't affect completion.
 *
 * @package    mod_documentcompliance
 */
class document_set {
    /** @var string Database table holding items. */
    public const TABLE = 'documentcompliance_items';

    /** @var int Longest item name the database holds. */
    public const MAX_NAME_LENGTH = 255;

    /** @var stdClass[]|null Items keyed by id, loaded on first use. */
    private ?array $items = null;

    /**
     * Constructor.
     *
     * @param int $documentcomplianceid Activity id.
     * @param clock $clock Source of the current time.
     */
    public function __construct(
        /** @var int Activity id. */
        private readonly int $documentcomplianceid,
        /** @var clock Source of the current time. */
        private readonly clock $clock,
    ) {
    }

    /**
     * The document set of an activity.
     *
     * @param int $documentcomplianceid Activity id.
     * @return self
     */
    public static function for_activity(int $documentcomplianceid): self {
        return new self($documentcomplianceid, \core\di::get(clock::class));
    }

    /**
     * The items in display order.
     *
     * @return stdClass[] Keyed by item id.
     */
    public function items(): array {
        global $DB;
        if ($this->items === null) {
            $this->items = $DB->get_records(self::TABLE, ['documentcompliance' => $this->documentcomplianceid], 'sortorder, id');
        }
        return $this->items;
    }

    /**
     * One item of this set.
     *
     * @param int $itemid Item id.
     * @return stdClass
     * @throws \moodle_exception If the item doesn't belong to this activity.
     */
    public function get(int $itemid): stdClass {
        $items = $this->items();
        if (!isset($items[$itemid])) {
            throw new \moodle_exception('invaliditem', 'mod_documentcompliance');
        }
        return $items[$itemid];
    }

    /**
     * Ids of the items needed to complete the activity.
     *
     * @return int[]
     */
    public function required_ids(): array {
        $ids = [];
        foreach ($this->items() as $item) {
            if (!empty($item->required)) {
                $ids[] = (int) $item->id;
            }
        }
        return $ids;
    }

    /**
     * The items a student has a valid document for. What they upload afterwards doesn't matter until it is
     * accepted, so starting a renewal never costs them a document that is still valid.
     *
     * @param int $userid Student.
     * @param bool $requiresignoff Whether the activity requires sign-off.
     * @return int[] Item ids.
     */
    public function provided_ids(int $userid, bool $requiresignoff): array {
        global $DB;
        [$statussql, $params] = $DB->get_in_or_equal(status::accepted($requiresignoff), SQL_PARAMS_NAMED);
        $sql = 'SELECT DISTINCT d.itemid
                  FROM {' . document_manager::TABLE . "} d
                 WHERE d.documentcompliance = :documentcompliance AND d.userid = :userid AND d.itemid IS NOT NULL
                       AND d.status {$statussql}";
        $params += ['documentcompliance' => $this->documentcomplianceid, 'userid' => $userid];
        return array_map('intval', $DB->get_fieldset_sql($sql, $params));
    }

    /**
     * Whether a student has provided what the set asks for: every required item, or at least one item if
     * they are all optional.
     *
     * @param int $userid Student.
     * @param bool $requiresignoff Whether the activity requires sign-off.
     * @return bool
     */
    public function is_satisfied(int $userid, bool $requiresignoff): bool {
        $provided = $this->provided_ids($userid, $requiresignoff);
        $required = $this->required_ids();
        return $required ? !array_diff($required, $provided) : (bool) $provided;
    }

    /**
     * The names a student may give an item's document: the accepted names, or else just the item's name.
     *
     * @param stdClass $item Item record.
     * @return string[]
     */
    public static function names_for(stdClass $item): array {
        $names = array_values(array_unique(array_filter(
            array_map('trim', explode("\n", (string) ($item->acceptednames ?? ''))),
            'strlen'
        )));
        return $names ?: [(string) $item->name];
    }

    /**
     * Whether any document was uploaded for an item.
     *
     * @param int $itemid Item id.
     * @return bool
     */
    public function has_documents(int $itemid): bool {
        global $DB;
        return $DB->record_exists(document_manager::TABLE, ['itemid' => $itemid]);
    }

    /**
     * Replace the set with the given items, in the given order.
     *
     * Items with an id that belongs to this set are updated, others are added, and items left out are removed.
     *
     * @param stdClass[] $items Items with name and optionally id, acceptednames, required, documentidrequired,
     *     validityperiod and validityunit.
     * @throws \moodle_exception If an item to remove has documents (the form prevents this).
     */
    public function save(array $items): void {
        global $DB;
        $existing = $this->items();
        $now = $this->clock->time();
        $kept = [];
        foreach (array_values($items) as $sortorder => $item) {
            $record = self::clean($item);
            $record->sortorder = $sortorder;
            $record->timemodified = $now;
            $id = (int) ($item->id ?? 0);
            if ($id && isset($existing[$id])) {
                $record->id = $id;
                $DB->update_record(self::TABLE, $record);
                $kept[$id] = true;
            } else {
                $record->documentcompliance = $this->documentcomplianceid;
                $record->timecreated = $now;
                $DB->insert_record(self::TABLE, $record);
            }
        }
        foreach (array_diff_key($existing, $kept) as $removed) {
            if ($this->has_documents((int) $removed->id)) {
                throw new \moodle_exception('itemhasdocuments', 'mod_documentcompliance', '', s($removed->name));
            }
            $DB->delete_records(self::TABLE, ['id' => $removed->id]);
        }
        $this->items = null;
    }

    /**
     * Remove every item; used when the activity is deleted.
     */
    public function delete_all(): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['documentcompliance' => $this->documentcomplianceid]);
        $this->items = null;
    }

    /**
     * The stored fields of an item, with values checked and trimmed.
     *
     * @param stdClass $item Item as given to save().
     * @return stdClass
     */
    private static function clean(stdClass $item): stdClass {
        $acceptednames = implode("\n", array_values(array_unique(array_filter(
            array_map('trim', explode("\n", (string) ($item->acceptednames ?? ''))),
            'strlen'
        ))));
        $unit = (string) ($item->validityunit ?? '');
        return (object) [
            'name' => \core_text::substr(trim((string) $item->name), 0, self::MAX_NAME_LENGTH),
            'acceptednames' => $acceptednames !== '' ? $acceptednames : null,
            'required' => (int) !empty($item->required),
            'documentidrequired' => (int) !empty($item->documentidrequired),
            'validityperiod' => max(0, (int) ($item->validityperiod ?? 0)),
            'validityunit' => in_array($unit, validity::units(), true) ? $unit : validity::DEFAULT_UNIT,
        ];
    }
}
