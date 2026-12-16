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
 * Activity completion rules.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\completion;

use core_completion\activity_custom_completion;
use mod_documentcompliance\local\document_set;

/**
 * The "complete on approval" rule: every required document in the set is approved.
 *
 * An item counts while any accepted document for it is valid, so a renewal that is a draft, under review or
 * rejected changes nothing. When the activity doesn't require sign-off, a submitted document is accepted,
 * because the student certified it themselves. A set with only optional documents needs at least one of them.
 *
 * @package    mod_documentcompliance
 */
class custom_completion extends activity_custom_completion {
    /** @var string The rule's name, also the activity setting that turns it on. */
    public const RULE = 'completiononapproval';

    /**
     * Whether the user meets a rule.
     *
     * @param string $rule Rule name.
     * @return int COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     */
    public function get_state(string $rule): int {
        $this->validate_rule($rule);

        $satisfied = document_set::for_activity((int) $this->cm->instance)
            ->is_satisfied((int) $this->userid, !empty($this->cm->customdata['requiresignoff']));
        return $satisfied ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Rules this activity defines.
     *
     * @return string[]
     */
    public static function get_defined_custom_rules(): array {
        return [self::RULE];
    }

    /**
     * Descriptions of the rules, shown to students.
     *
     * @return array<string, string>
     */
    public function get_custom_rule_descriptions(): array {
        return [self::RULE => get_string('completiondetail:approval', 'mod_documentcompliance')];
    }

    /**
     * Order in which rules are shown.
     *
     * @return string[]
     */
    public function get_sort_order(): array {
        return ['completionview', self::RULE];
    }
}
