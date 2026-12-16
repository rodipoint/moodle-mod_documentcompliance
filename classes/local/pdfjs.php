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
 * Where the bundled PDF.js is.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use moodle_url;

/**
 * URLs of the bundled PDF.js, for the JavaScript modules that load it.
 *
 * @package    mod_documentcompliance
 */
class pdfjs {
    /**
     * The library and worker URLs. They carry the plugin version, so browsers fetch them again after an upgrade.
     *
     * @return string[] With keys pdfjsUrl and pdfWorkerUrl, the names the JavaScript modules expect.
     */
    public static function urls(): array {
        $params = ['v' => get_config('mod_documentcompliance', 'version')];
        return [
            'pdfjsUrl' => (new moodle_url('/mod/documentcompliance/thirdparty/pdfjs/pdf.min.js', $params))->out(false),
            'pdfWorkerUrl' => (new moodle_url('/mod/documentcompliance/thirdparty/pdfjs/pdf.worker.min.js', $params))->out(false),
        ];
    }
}
