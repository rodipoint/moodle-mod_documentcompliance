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
 * Coverage scope for mod_documentcompliance's unit tests.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Coverage scope: the plugin's classes, backup code and lib.php callbacks.
 *
 * @package    mod_documentcompliance
 */
// Moodle 5.1 only has the old class name; 5.2 renamed it to \core\test\phpunit\coverage_info and kept this one as an alias.
return new class extends \phpunit_coverage_info {
    /** @var array Folders to include. */
    protected $includelistfolders = ['backup/moodle2', 'classes'];

    /** @var array Files to include. */
    protected $includelistfiles = ['lib.php'];

    /** @var array Folders to exclude. */
    protected $excludelistfolders = [];

    /** @var array Files to exclude. */
    protected $excludelistfiles = [];
};
