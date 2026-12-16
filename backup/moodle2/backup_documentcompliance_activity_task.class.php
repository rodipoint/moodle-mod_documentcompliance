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
 * Backup task for the activity.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/documentcompliance/backup/moodle2/backup_documentcompliance_stepslib.php');

/**
 * Backs up one activity: its settings and, with user data, its documents.
 *
 * @package    mod_documentcompliance
 */
class backup_documentcompliance_activity_task extends backup_activity_task {
    /**
     * The activity has no settings of its own.
     */
    protected function define_my_settings(): void {
    }

    /**
     * The one step that writes documentcompliance.xml.
     */
    protected function define_my_steps(): void {
        $this->add_step(
            new backup_documentcompliance_activity_structure_step('documentcompliance_structure', 'documentcompliance.xml')
        );
    }

    /**
     * Encode links to the activity's pages so they work on the restored site.
     *
     * @param string $content HTML that may contain links.
     * @return string
     */
    public static function encode_content_links($content): string {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace(
            '/(' . $base . '\/mod\/documentcompliance\/index.php\?id\=)([0-9]+)/',
            '$@DOCUMENTCOMPLIANCEINDEX*$2@$',
            $content
        );
        return preg_replace(
            '/(' . $base . '\/mod\/documentcompliance\/view.php\?id\=)([0-9]+)/',
            '$@DOCUMENTCOMPLIANCEVIEWBYID*$2@$',
            $content
        );
    }
}
