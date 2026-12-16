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
 * Restore task for the activity.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/documentcompliance/backup/moodle2/restore_documentcompliance_stepslib.php');

/**
 * Restores one activity from documentcompliance.xml.
 *
 * @package    mod_documentcompliance
 */
class restore_documentcompliance_activity_task extends restore_activity_task {
    /**
     * The activity has no settings of its own.
     */
    protected function define_my_settings(): void {
    }

    /**
     * The one step that reads documentcompliance.xml.
     */
    protected function define_my_steps(): void {
        $this->add_step(
            new restore_documentcompliance_activity_structure_step('documentcompliance_structure', 'documentcompliance.xml')
        );
    }

    /**
     * Fields whose links need decoding.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents(): array {
        return [
            new restore_decode_content('documentcompliance', ['intro', 'signoffverbiage'], 'documentcompliance'),
        ];
    }

    /**
     * How encoded links are turned back into URLs.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules(): array {
        return [
            new restore_decode_rule('DOCUMENTCOMPLIANCEVIEWBYID', '/mod/documentcompliance/view.php?id=$1', 'course_module'),
            new restore_decode_rule('DOCUMENTCOMPLIANCEINDEX', '/mod/documentcompliance/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Log entries to restore.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules(): array {
        return [];
    }

    /**
     * Course-level log entries to restore.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules_for_course(): array {
        return [];
    }
}
