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
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\permissions;
use mod_documentcompliance\local\status;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the page renderables and their templates.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(documents_table::class)]
#[CoversClass(set_checklist::class)]
#[CoversClass(status_filter::class)]
#[CoversClass(view_page::class)]
#[CoversClass(document_page::class)]
#[CoversClass(report_page::class)]
#[CoversClass(listing_page::class)]
#[CoversClass(index_page::class)]
final class output_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \context_module Activity context. */
    private \context_module $context;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Reviewer. */
    private \stdClass $teacher;

    /** @var \stdClass[] Set items: a required CPR and an optional EMT, in order. */
    private array $items;

    /**
     * A course with an activity, a student and a reviewer; the page set up for rendering.
     */
    protected function setUp(): void {
        global $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->activity = $generator->create_module('documentcompliance', [
            'course' => $this->course->id,
            'items' => [['name' => 'CPR'], ['name' => 'EMT & Rescue', 'required' => 0]],
        ]);
        $this->items = document_set::for_activity((int) $this->activity->id)->items();
        $this->context = \context_module::instance($this->activity->cmid);
        $this->student = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $this->teacher = $generator->create_and_enrol($this->course, 'teacher', ['firstname' => 'Tom', 'lastname' => 'Ray']);
        $PAGE->set_url(new \moodle_url('/mod/documentcompliance/view.php', ['id' => $this->activity->cmid]));
        $PAGE->set_context($this->context);
    }

    /**
     * The plugin renderer.
     *
     * @return renderer
     */
    private function renderer(): renderer {
        global $PAGE;
        return $PAGE->get_renderer('mod_documentcompliance');
    }

    /**
     * A document owned by the student.
     *
     * @param array $fields Fields to set.
     * @return \stdClass
     */
    private function document(array $fields = []): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document($fields + [
            'documentcompliance' => $this->activity->id,
            'userid' => $this->student->id,
        ]);
    }

    /**
     * The table offers each viewer only the actions they may take.
     */
    public function test_documents_table_actions(): void {
        $draft = $this->document(['status' => status::DRAFT, 'documentname' => '<b>CPR</b>']);
        $latest = [(int) $draft->id];

        $owner = new documents_table([$draft], new permissions($this->context, (int) $this->student->id), $latest, $this->items);
        $data = $owner->export_for_template($this->renderer());
        $this->assertTrue($data['hasrows']);
        $this->assertFalse($data['everyone']);
        $this->assertSame(['view', 'edit', 'delete'], $this->action_pages($data['rows'][0]['actions']));
        // Only deleting is shown as a dangerous action.
        $this->assertSame([false, false, true], array_map(fn($a) => !empty($a['danger']), $data['rows'][0]['actions']));
        $this->assertSame(status_badge::classes(status::DRAFT), $data['rows'][0]['badge']);

        $html = $this->renderer()->render($owner);
        $this->assertStringContainsString('&lt;b&gt;CPR&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>CPR</b>', $html);

        $stranger = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $data = (new documents_table([$draft], new permissions($this->context, (int) $stranger->id), $latest, $this->items))
            ->export_for_template($this->renderer());
        $this->assertSame(['view'], $this->action_pages($data['rows'][0]['actions']));

        $data = (new documents_table([], new permissions($this->context, (int) $stranger->id), [], $this->items))
            ->export_for_template($this->renderer());
        $this->assertFalse($data['hasrows']);
    }

    /**
     * Page names of action links.
     *
     * @param array $actions Actions from the template data.
     * @return string[]
     */
    private function action_pages(array $actions): array {
        return array_map(fn($action) => preg_replace('~.*/(\w+?)(_document)?\.php.*~', '$1', $action['url']), $actions);
    }

    /**
     * The table names the requirement each document meets.
     */
    public function test_documents_table_requirement(): void {
        $emtid = array_keys($this->items)[1];
        $emt = $this->document(['itemid' => $emtid]);
        $cpr = $this->document(['itemid' => array_keys($this->items)[0], 'status' => status::APPROVED]);
        $permissions = new permissions($this->context, (int) $this->teacher->id);
        $table = new documents_table([$emt, $cpr], $permissions, [(int) $emt->id, (int) $cpr->id], $this->items);

        $rows = $table->export_for_template($this->renderer())['rows'];
        $this->assertSame(['EMT & Rescue', 'CPR'], array_column($rows, 'requirement'));
        $html = $this->renderer()->render($table);
        $this->assertStringContainsString('EMT &amp; Rescue', $html);
        $this->assertStringNotContainsString('EMT &amp;amp; Rescue', $html);
    }

    /**
     * The checklist shows each item's status and offers the next step: upload, edit, or upload a new copy.
     */
    public function test_set_checklist(): void {
        [$cprid, $emtid] = array_keys($this->items);
        $approved = $this->document(['itemid' => $cprid, 'status' => status::APPROVED, 'expirationdate' => 1900000000]);
        $student = new permissions($this->context, (int) $this->student->id);
        $checklist = new set_checklist($this->items, [$cprid => self::progress($approved)], $student, (int) $this->activity->cmid);
        $rows = $checklist->export_for_template($this->renderer())['rows'];

        $this->assertSame(['CPR', 'EMT & Rescue'], array_column($rows, 'name'));
        $this->assertSame([true, false], array_column($rows, 'required'));
        $this->assertSame([true, false], array_column($rows, 'done'));
        $this->assertSame(get_string('notsubmitted', 'mod_documentcompliance'), $rows[1]['status']);
        $this->assertSame([status_badge::classes(status::APPROVED), status_badge::classes('')], array_column($rows, 'badge'));
        // Only the required CPR counts towards the progress shown above the list.
        $summary = $checklist->export_for_template($this->renderer())['summary'];
        $this->assertSame(
            ['text' => get_string('requiredprogress', 'mod_documentcompliance', (object) ['done' => 1, 'total' => 1]),
                'percent' => 100, 'complete' => true],
            $summary
        );
        $this->assertNotSame('', $rows[0]['expirationdate']);
        $this->assertSame(['view', 'add'], $this->action_pages($rows[0]['actions']));
        $this->assertSame(get_string('uploadnewcopy', 'mod_documentcompliance'), $rows[0]['actions'][1]['label']);
        $this->assertSame(['add'], $this->action_pages($rows[1]['actions']));
        $this->assertSame(get_string('uploaddocument', 'mod_documentcompliance'), $rows[1]['actions'][0]['label']);
        $this->assertStringContainsString('itemid=' . $emtid, $rows[1]['actions'][0]['url']);

        // A draft in progress can be edited, but no second copy can be started for that item.
        $draft = $this->document(['itemid' => $emtid, 'status' => status::DRAFT]);
        $rows = (new set_checklist($this->items, [$emtid => self::progress(null, $draft)], $student, (int) $this->activity->cmid))
            ->export_for_template($this->renderer())['rows'];
        $this->assertSame(['view', 'edit'], $this->action_pages($rows[1]['actions']));

        // A self-certified document counts as it is, so it can be replaced; one under review can't.
        $submitted = $this->document(['itemid' => $emtid, 'status' => status::SUBMITTED]);
        foreach ([[self::progress($submitted), true], [self::progress(null, $submitted), false]] as [$progress, $replaceable]) {
            $rows = (new set_checklist($this->items, [$emtid => $progress], $student, (int) $this->activity->cmid))
                ->export_for_template($this->renderer())['rows'];
            $this->assertSame($replaceable, in_array('add', $this->action_pages($rows[1]['actions']), true));
            $this->assertSame($replaceable, $rows[1]['done']);
        }

        $html = $this->renderer()->render($checklist);
        $this->assertStringContainsString('EMT &amp; Rescue', $html);
        $this->assertStringContainsString(get_string('optional', 'mod_documentcompliance'), $html);

        // Someone without the submit capability gets no upload button.
        $outsider = new permissions($this->context, (int) $this->getDataGenerator()->create_user()->id);
        $data = (new set_checklist($this->items, [], $outsider, (int) $this->activity->cmid))
            ->export_for_template($this->renderer());
        $this->assertSame([], $data['rows'][0]['actions']);
        $this->assertSame([0, false], [$data['summary']['percent'], $data['summary']['complete']]);

        // With nothing required there is no progress to show.
        $optional = array_map(fn($item) => (object) (['required' => 0] + (array) $item), $this->items);
        $data = (new set_checklist($optional, [], $student, (int) $this->activity->cmid))->export_for_template($this->renderer());
        $this->assertNull($data['summary']);
    }

    /**
     * A renewal is shown beside the document that still counts, with its own links and no second upload.
     */
    public function test_set_checklist_renewal(): void {
        $cprid = array_key_first($this->items);
        $current = $this->document(['itemid' => $cprid, 'status' => status::APPROVED]);
        $current->state = document_state::EXPIRING;
        $draft = $this->document(['itemid' => $cprid, 'status' => status::DRAFT]);
        $student = new permissions($this->context, (int) $this->student->id);
        $checklist = fn($progress) => new set_checklist($this->items, [$cprid => $progress], $student, (int) $this->activity->cmid);

        $row = $checklist(self::progress($current, $draft))->export_for_template($this->renderer())['rows'][0];
        $this->assertSame(['Expiring', true, 'Draft'], [$row['status'], $row['done'], $row['renewal']]);
        $this->assertSame(['view', 'view', 'edit'], $this->action_pages($row['actions']));
        $this->assertSame(['View', 'View renewal', 'Edit renewal'], array_column($row['actions'], 'label'));
        $html = $this->renderer()->render($checklist(self::progress($current, $draft)));
        $this->assertStringContainsString('Renewal: Draft', $html);

        // Before a renewal is started, the expiring document offers one. An expired document is no longer done.
        $row = $checklist(self::progress($current))->export_for_template($this->renderer())['rows'][0];
        $this->assertSame(['view', 'add'], $this->action_pages($row['actions']));
        $this->assertNull($row['renewal']);
        $current->state = $current->status = status::EXPIRED;
        $row = $checklist(self::progress($current))->export_for_template($this->renderer())['rows'][0];
        $this->assertFalse($row['done']);
    }

    /**
     * A student's progress with one item, as document_manager gives it.
     *
     * @param \stdClass|null $current Document that counts.
     * @param \stdClass|null $inprogress Document being worked on.
     * @return \stdClass
     */
    private static function progress(?\stdClass $current, ?\stdClass $inprogress = null): \stdClass {
        return (object) ['current' => $current, 'inprogress' => $inprogress];
    }

    /**
     * Tables show the calculated state, not the stored status.
     */
    public function test_documents_table_state(): void {
        $document = $this->document(['status' => status::APPROVED]);
        $document->state = document_state::REPLACED;
        $permissions = new permissions($this->context, (int) $this->teacher->id);
        $table = new documents_table([$document], $permissions, [(int) $document->id], $this->items);
        $this->assertSame('Replaced', $table->export_for_template($this->renderer())['rows'][0]['status']);
    }

    /**
     * The activity page shows each section it was given, with the owners on the reviewer's table.
     */
    public function test_view_page(): void {
        $document = $this->document(['status' => status::REJECTED]);
        $permissions = new permissions($this->context, (int) $this->teacher->id);
        $filter = new status_filter(
            new \moodle_url('/mod/documentcompliance/view.php', ['id' => $this->activity->cmid]),
            [status::REJECTED],
            [(int) $this->student->id => 'Ann Lee'],
            (int) $this->student->id
        );
        $page = (new view_page())
            ->with_upload_link('CPR', new \moodle_url('/mod/documentcompliance/add_document.php', ['itemid' => 1]))
            ->with_upload_link('EMT', new \moodle_url('/mod/documentcompliance/add_document.php', ['itemid' => 2]))
            ->with_my_documents(new documents_table([], $permissions, [], $this->items))
            ->with_all_documents($filter, new documents_table(
                [$document],
                $permissions,
                [(int) $document->id],
                $this->items,
                [(int) $this->student->id => $this->student]
            ));

        $html = $this->renderer()->render($page);
        $this->assertStringContainsString('itemid=1', $html);
        $this->assertStringContainsString('itemid=2', $html);
        $this->assertStringContainsString('Ann Lee', $html);

        $filterdata = $filter->export_for_template($this->renderer());
        $this->assertEquals([['name' => 'id', 'value' => $this->activity->cmid]], $filterdata['hidden']);
        $checked = array_column(array_filter($filterdata['statuses'], fn($s) => $s['checked']), 'value');
        $this->assertSame([status::REJECTED], array_values($checked));
        $this->assertTrue($filterdata['students'][1]['selected']);
        $this->assertFalse($filterdata['students'][0]['selected']);

        $empty = (new view_page())->export_for_template($this->renderer());
        $this->assertFalse($empty['hasuploadlinks']);
        $this->assertNull($empty['checklist']);
        $this->assertNull($empty['alldocuments']);
    }

    /**
     * The document page lists details, files, the current decision and the given forms.
     */
    public function test_document_page(): void {
        $document = $this->document([
            'status' => status::REJECTED,
            'signoffdecision' => 0,
            'signoffuserid' => $this->teacher->id,
            'signofftime' => 1750000000,
            'signoffcomment' => 'Blurred',
            'documentid' => '',
        ]);
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance');
        $plugingenerator->create_document_file($document, 'scan.pdf');
        $plugingenerator->create_document_file($document, 'photo.png');
        $back = new \moodle_url('/mod/documentcompliance/view.php', ['id' => $this->activity->cmid]);

        $page = (new document_page($document, $this->context, $this->student, true, $back))
            ->with_correction_form('<form id="correct"></form>')
            ->with_decision_form('<form id="decide"></form>')
            ->with_delete_link(new \moodle_url('/mod/documentcompliance/delete_document.php', ['id' => $document->id]));
        $data = $page->export_for_template($this->renderer());

        $this->assertCount(2, $data['files']);
        $byname = array_column($data['files'], null, 'filename');
        $this->assertTrue($byname['scan.pdf']['ispdf']);
        $this->assertTrue($byname['photo.png']['isimage']);
        $this->assertSame([true, true], array_column($data['files'], 'canopen'));
        $this->assertStringNotContainsString('forcedownload', $byname['scan.pdf']['url']);
        $this->assertStringContainsString('forcedownload=1', $byname['scan.pdf']['downloadurl']);
        $labels = array_column($data['details'], 'value', 'label');
        $this->assertSame('Ann Lee', $labels[get_string('student', 'mod_documentcompliance')]);
        $this->assertSame('-', $labels[get_string('documentid', 'mod_documentcompliance')]);
        $decision = array_column($data['decision'], 'value', 'label');
        $this->assertSame('Tom Ray', $decision[get_string('signoffby', 'mod_documentcompliance')]);
        $this->assertSame('Blurred', $decision[get_string('comment', 'mod_documentcompliance')]);
        $this->assertSame(get_string('signoffapprovescompleteinfo', 'mod_documentcompliance'), $data['decisionhint']);
        $this->assertFalse($data['pending']);

        $html = $this->renderer()->render($page);
        $this->assertStringContainsString('id="correct"', $html);
        $this->assertStringContainsString('data-filename="scan.pdf"', $html);
        $this->assertStringContainsString('alt="photo.png"', $html);
        $this->assertStringContainsString('id="decide"', $html);
        $this->assertStringContainsString('delete_document.php', $html);

        // A resubmitted document shows no stale decision, and the owner isn't listed when not asked for.
        $document->status = status::SUBMITTED;
        $data = (new document_page($document, $this->context, $this->student, false, $back))
            ->with_decision_form('<form></form>')
            ->export_for_template($this->renderer());
        $this->assertNull($data['decision']);
        $this->assertSame(get_string('signoffsubmittedinfo', 'mod_documentcompliance'), $data['decisionhint']);
        $this->assertNotContains(get_string('student', 'mod_documentcompliance'), array_column($data['details'], 'label'));
        $this->assertNull($data['deleteurl']);
    }

    /**
     * The report page links each submitted document, lists those not submitted, and shows images when asked.
     */
    public function test_report_page(): void {
        $document = $this->document(['documentname' => '<i>x</i>']);
        $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document_file($document, 'card.png');
        $url = new \moodle_url('/mod/documentcompliance/report.php', ['id' => $this->activity->cmid]);
        $activity = (object) [
            'id' => (int) $this->activity->id,
            'name' => 'Licenses',
            'course' => (int) $this->course->id,
            'coursename' => 'EMT',
            'cmid' => (int) $this->activity->cmid,
            'contextid' => (int) $this->context->id,
        ];
        $render = function (array $statuses, bool $images) use ($url, $activity): array {
            $filter = dashboard_filter::from_array(['statuses' => $statuses, 'images' => $images]);
            $query = new dashboard_query([$activity->id], $filter);
            $missing = $filter->notsubmitted
                ? (new compliance_report([$activity->id => $activity]))->missing($query->outline()) : [];
            $form = new status_filter($url, $filter->statuses, [], 0, $filter);
            $page = new report_page($form, new listing_page(new dashboard_listing($query, $missing), 0, $url), $activity, $images);
            return [$page->export_for_template($this->renderer()), $this->renderer()->render($page)];
        };

        [$data, $html] = $render([$document->status, dashboard_filter::NOT_SUBMITTED], true);
        $this->assertSame(1, $data['count']);
        $this->assertGreaterThan(0, $data['missingcount']);
        $this->assertCount($data['count'] + $data['missingcount'], $data['rows']);
        $this->assertStringContainsString('view_document.php?id=' . $document->id, $data['rows'][0]['url']);
        $this->assertNull(end($data['rows'])['url']);
        $this->assertStringContainsString('&lt;i&gt;x&lt;/i&gt;', $html);
        $this->assertStringContainsString('alt="card.png"', $html);
        $this->assertStringContainsString('value="notsubmitted"', $html);
        $this->assertStringContainsString('name="groupby"', $html);

        [, $html] = $render([$document->status], false);
        $this->assertStringNotContainsString('alt="card.png"', $html);

        // With nothing found there is nothing to download.
        [$data, $html] = $render([status::EXPIRED], false);
        $this->assertFalse($data['hasrows']);
        $this->assertStringNotContainsString('name="groupby"', $html);
    }

    /**
     * The index lists visible activities, with report links only for report viewers.
     */
    public function test_index_page(): void {
        $hidden = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $this->course->id, 'visible' => 0]);
        $this->setUser($this->student);
        $cms = get_fast_modinfo($this->course)->get_instances_of('documentcompliance');
        $data = (new index_page($cms))->export_for_template($this->renderer());
        $this->assertCount(1, $data['rows']);
        $this->assertNull($data['rows'][0]['reporturl']);

        $this->setUser($this->teacher);
        $cms = get_fast_modinfo($this->course)->get_instances_of('documentcompliance');
        $page = new index_page($cms);
        $data = $page->export_for_template($this->renderer());
        $this->assertCount(2, $data['rows']);
        $this->assertNotNull($data['rows'][0]['reporturl']);
        $this->assertStringContainsString('report.php', $this->renderer()->render($page));
        $this->assertNotEmpty($hidden->cmid);
    }
}
