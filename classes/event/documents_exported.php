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
 * Event: documents were downloaded or exported from the dashboard.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\event;

/**
 * Triggered when a reviewer downloads a report or exports documents from the dashboard, which takes
 * other people's personal data off the site, so it is logged for auditing.
 *
 * Logged in the system context. other['format'] is the format (csv, pdf, zip, ...), other['count'] how many
 * documents were included.
 *
 * @package    mod_documentcompliance
 */
class documents_exported extends \core\event\base {
    /**
     * Set the event's CRUD type and education level.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \context_system::instance();
    }

    /**
     * Localized event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventdocuments_exported', 'mod_documentcompliance');
    }

    /**
     * Description for logs, built from ids only.
     *
     * @return string
     */
    public function get_description(): string {
        $format = $this->other['format'] ?? '';
        $count = (int) ($this->other['count'] ?? 0);
        return "The user with id '{$this->userid}' exported {$count} document(s) as '{$format}' from the dashboard.";
    }

    /**
     * Link to the dashboard.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/documentcompliance/dashboard.php');
    }

    /**
     * Check the event has the data it needs.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['format']) || !isset($this->other['count'])) {
            throw new \coding_exception('The other[\'format\'] and other[\'count\'] must be set.');
        }
    }

    /**
     * The 'other' data holds no ids that need mapping on restore.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}
