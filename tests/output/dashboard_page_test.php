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

use mod_documentcompliance\local\compliance_report;
use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\dashboard_listing;
use mod_documentcompliance\local\dashboard_query;
use mod_documentcompliance\local\dashboard_scope;
use mod_documentcompliance\local\status;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the dashboard page renderable and template.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_page::class)]
#[CoversClass(listing_page::class)]
final class dashboard_page_test extends \advanced_testcase {
    /**
     * Rows, choices, and bulk-approve boxes reach the template, with names escaped once.
     */
    public function test_export_and_render(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Fire & Rescue']);
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id, 'name' => 'Licenses']);
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $plugingenerator = $generator->get_plugin_generator('mod_documentcompliance');
        $base = ['documentcompliance' => $activity->id, 'userid' => $student->id];
        $submitted = $plugingenerator->create_document($base + ['status' => status::SUBMITTED]);
        $approved = $plugingenerator->create_document($base + ['status' => status::APPROVED]);

        $scope = new dashboard_scope((int) $teacher->id);
        $filter = dashboard_filter::from_array([
            'courseid' => $course->id,
            'statuses' => [status::SUBMITTED, status::APPROVED, dashboard_filter::NOT_SUBMITTED],
            'images' => 1,
        ]);
        $plugingenerator->create_document_file($submitted, 'card.png');
        $url = new \moodle_url('/mod/documentcompliance/dashboard.php', $filter->url_params());
        $bea = $generator->create_and_enrol($course, 'student', ['firstname' => 'Bea', 'lastname' => 'Moss']);
        $query = new dashboard_query([(int) $activity->id], $filter);
        $missing = (new compliance_report($scope->activities()))->missing($query->outline());
        $names = [(int) $student->id => fullname($student), (int) $bea->id => fullname($bea)];
        $page = new dashboard_page($scope, $filter, $names, new listing_page(new dashboard_listing($query, $missing), 0, $url));
        $PAGE->set_url($url);
        $PAGE->set_context(\context_system::instance());
        $output = $PAGE->get_renderer('mod_documentcompliance');
        $data = $page->export_for_template($output);

        $selectable = array_column($data['rows'], 'selectable', 'id');
        $this->assertTrue($selectable[$submitted->id]);
        $this->assertFalse($selectable[$approved->id]);
        $this->assertTrue($data['canapprove']);
        $this->assertSame('Fire & Rescue', $data['rows'][0]['course']);
        $this->assertSame('Licenses', $data['rows'][0]['activity']);
        $this->assertSame([
            get_string('recordscount', 'mod_documentcompliance', 2),
            get_string('reportmissingcount', 'mod_documentcompliance', 1),
        ], $data['totals']);
        // The document Bea owes comes last, with nothing to open or approve.
        $last = end($data['rows']);
        $notsubmitted = get_string('notsubmitted', 'mod_documentcompliance');
        $this->assertSame([fullname($bea), $notsubmitted], [$last['student'], $last['status']]);
        $this->assertNull($last['reviewurl']);
        $this->assertNull($last['preview']);
        $this->assertFalse($last['selectable']);
        $selectedcourse = array_values(array_filter($data['filter']['courses'], fn($c) => $c['selected']));
        $this->assertSame((int) $course->id, $selectedcourse[0]['id']);
        $checked = array_column(array_filter($data['filter']['statuses'], fn($s) => $s['checked']), 'value');
        $this->assertEqualsCanonicalizing([status::SUBMITTED, status::APPROVED, dashboard_filter::NOT_SUBMITTED], $checked);
        $this->assertCount(2, $data['filter']['activities']);

        $this->assertSame([0, (int) $student->id, (int) $bea->id], array_column($data['filter']['students'], 'id'));
        $this->assertSame([true, false, false], array_column($data['filter']['students'], 'selected'));

        $html = $output->render($page);
        $this->assertStringContainsString('Fire &amp; Rescue', $html);
        $this->assertStringNotContainsString('Fire &amp;amp; Rescue', $html);
        // Each of the three rows has the student's picture and a link to their profile.
        $this->assertSame(3, substr_count($html, 'class="userinitials') + substr_count($html, 'class="userpicture'));
        $this->assertSame(2, substr_count($html, 'user/view.php?id=' . $student->id . '&amp;course=' . $course->id));
        $this->assertSame(1, substr_count($html, 'user/view.php?id=' . $bea->id . '&amp;course=' . $course->id));
        // The picture is part of the profile link, so clicking it opens the profile too.
        $this->assertSame(3, preg_match_all(
            '~<a href="[^"]*user/view\.php[^"]*"[^>]*>\s*<(?:span|img)[^>]*class="(?:userinitials|userpicture)~',
            $html
        ));
        $this->assertStringContainsString(status_badge::classes(status::SUBMITTED) . '">', $html);
        // The downloads come after the list.
        $this->assertGreaterThan(strpos($html, 'name="documentids[]"'), strpos($html, 'mod-documentcompliance-downloads'));
        // Two links to documents, and one around the image of the document that has a file.
        $this->assertSame(3, substr_count($html, 'view_document.php?id='));
        $this->assertSame(1, substr_count($html, 'alt="card.png"'));
        $this->assertStringContainsString('name="documentids[]" value="' . $submitted->id . '"', $html);
        $this->assertStringNotContainsString('value="' . $approved->id . '"', $html);
        $this->assertStringContainsString('name="sesskey" value="' . sesskey() . '"', $html);

        // A reviewer who can't sign off sees no boxes and no approve button.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/documentcompliance:signoff', CAP_PROHIBIT, $roleid, \context_module::instance($activity->cmid)->id);
        $listing = new dashboard_listing($query, []);
        $data = (new dashboard_page(new dashboard_scope((int) $teacher->id), $filter, $names, new listing_page($listing, 0, $url)))
            ->export_for_template($output);
        $this->assertFalse($data['canapprove']);
    }
}
