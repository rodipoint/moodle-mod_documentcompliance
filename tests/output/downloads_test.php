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

namespace mod_documentcompliance\output;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the downloads section.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(downloads::class)]
final class downloads_test extends \advanced_testcase {
    /**
     * The section's data and HTML.
     *
     * @param bool $hasfiles Offer the files.
     * @return array [data, html]
     */
    private function render(bool $hasfiles): array {
        global $PAGE;
        $this->resetAfterTest();
        $url = new \moodle_url(
            '/mod/documentcompliance/dashboard.php',
            ['courseid' => 5, 'images' => 1, 'status[0]' => 'approved']
        );
        $PAGE->set_url($url);
        $output = $PAGE->get_renderer('mod_documentcompliance');
        $data = (new downloads($url, $hasfiles ? $url : null))->export_for_template($output);
        return [$data, $output->render_from_template('mod_documentcompliance/downloads', $data)];
    }

    /**
     * Every download keeps the filter, and PDF is offered once, as the report.
     */
    public function test_everything(): void {
        [$data, $html] = $this->render(true);
        $formats = array_column($data['formats'], 'value');
        $this->assertContains('csv', $formats);
        $this->assertNotContains('pdf', $formats);
        $this->assertSame(1, substr_count($html, 'name="download" value="pdf"'));
        // Both forms that use GET carry the filter; the POST form has it in its address.
        $this->assertSame(2, substr_count($html, 'name="status[0]" value="approved"'));
        $this->assertStringContainsString('courseid=5', $data['filesurl']);
        $this->assertStringContainsString('<option value="course">', $html);
        $this->assertStringContainsString('name="images" value="1"', $html);
        $this->assertStringContainsString('name="action" value="export"', $html);
        $this->assertStringContainsString('name="sesskey" value="' . sesskey() . '"', $html);
    }

    /**
     * The uploaded files are only offered where there are any.
     */
    public function test_no_files(): void {
        [, $html] = $this->render(false);
        $this->assertStringContainsString('name="download" value="pdf"', $html);
        $this->assertStringContainsString('value="csv"', $html);
        $this->assertStringNotContainsString('value="export"', $html);
    }
}
