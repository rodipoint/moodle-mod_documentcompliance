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
 * A reviewer's saved choice of which statuses to list.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use mod_documentcompliance\privacy\provider;

/**
 * Reads and saves the document states a reviewer shows on the activity page, one user preference per state.
 *
 * By default every state except approved and replaced is shown, so reviewers see what needs attention.
 *
 * @package    mod_documentcompliance
 */
class filter_preferences {
    /**
     * Constructor.
     *
     * @param int $userid Reviewer.
     */
    public function __construct(
        /** @var int Reviewer. */
        private readonly int $userid,
    ) {
    }

    /**
     * The statuses the reviewer shows.
     *
     * @return string[]
     */
    public function get(): array {
        $selected = [];
        foreach (document_state::all() as $value) {
            $default = (int) !in_array($value, [status::APPROVED, document_state::REPLACED], true);
            if (get_user_preferences(provider::FILTER_PREFERENCE_PREFIX . $value, $default, $this->userid)) {
                $selected[] = $value;
            }
        }
        return $selected;
    }

    /**
     * Save a new choice. Unknown values are ignored.
     *
     * @param string[] $statuses Statuses to show.
     * @return string[] The statuses now shown.
     */
    public function save(array $statuses): array {
        foreach (document_state::all() as $value) {
            set_user_preference(
                provider::FILTER_PREFERENCE_PREFIX . $value,
                (int) in_array($value, $statuses, true),
                $this->userid
            );
        }
        return $this->get();
    }
}
