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

namespace mod_documentcompliance\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the bundled PDF.js URLs.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pdfjs::class)]
final class pdfjs_test extends \advanced_testcase {
    /**
     * Both URLs point at files that exist and change with the plugin version.
     */
    public function test_urls(): void {
        global $CFG;
        $version = get_config('mod_documentcompliance', 'version');
        $urls = pdfjs::urls();
        $this->assertSame(['pdfjsUrl', 'pdfWorkerUrl'], array_keys($urls));
        foreach ($urls as $url) {
            $this->assertStringEndsWith('?v=' . $version, $url);
            $path = substr(strtok($url, '?'), strlen($CFG->wwwroot));
            $this->assertFileExists($CFG->dirroot . $path);
        }
    }
}
