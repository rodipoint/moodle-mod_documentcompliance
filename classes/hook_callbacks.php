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
 * Hook callbacks for mod_documentcompliance.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance;

use core\hook\navigation\primary_extend;
use mod_documentcompliance\local\dashboard_scope;

/**
 * Callbacks registered in db/hooks.php.
 *
 * @package    mod_documentcompliance
 */
class hook_callbacks {
    /** @var string Key of the dashboard's node in the primary navigation. */
    public const DASHBOARD_NODE = 'mod_documentcompliance_dashboard';

    /**
     * Add the dashboard to the top menu for users who review documents somewhere, unless an admin turned it off.
     *
     * @param primary_extend $hook The primary navigation being built.
     */
    public static function extend_primary_navigation(primary_extend $hook): void {
        global $USER;
        if (!isloggedin() || isguestuser() || !get_config('mod_documentcompliance', 'dashboardinmenu')) {
            return;
        }
        if (!dashboard_scope::has_access((int) $USER->id)) {
            return;
        }
        $hook->get_primaryview()->add(
            get_string('dashboardmenu', 'mod_documentcompliance'),
            new \moodle_url('/mod/documentcompliance/dashboard.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            self::DASHBOARD_NODE
        );
    }
}
