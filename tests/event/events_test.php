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

namespace mod_documentcompliance\event;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the plugin's events.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(document_event::class)]
#[CoversClass(document_submitted::class)]
#[CoversClass(document_approved::class)]
#[CoversClass(document_rejected::class)]
#[CoversClass(document_updated::class)]
#[CoversClass(document_deleted::class)]
#[CoversClass(documents_exported::class)]
#[CoversClass(notification_failed::class)]
#[CoversClass(course_module_viewed::class)]
final class events_test extends \advanced_testcase {
    /**
     * The document event classes.
     *
     * @return array
     */
    public static function document_event_provider(): array {
        return [
            'submitted' => [document_submitted::class, 'c'],
            'approved' => [document_approved::class, 'u'],
            'rejected' => [document_rejected::class, 'u'],
            'updated' => [document_updated::class, 'u'],
            'deleted' => [document_deleted::class, 'd'],
        ];
    }

    /**
     * An activity and a document.
     *
     * @return array [context, document]
     */
    private function fixture(): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('documentcompliance', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $document = $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $user->id,
        ]);
        return [\context_module::instance($activity->cmid), $document];
    }

    /**
     * Each document event has a name, a description, a URL and the right CRUD type.
     *
     * @param string $classname Event class.
     * @param string $crud Expected CRUD type.
     */
    #[DataProvider('document_event_provider')]
    public function test_document_event(string $classname, string $crud): void {
        [$context, $document] = $this->fixture();
        $event = $classname::create([
            'objectid' => $document->id,
            'context' => $context,
            'relateduserid' => $document->userid,
            'other' => ['status' => $document->status],
        ]);
        $sink = $this->redirectEvents();
        $event->trigger();
        $this->assertCount(1, $sink->get_events());

        $this->assertSame($crud, $event->crud);
        $this->assertNotSame('', $classname::get_name());
        $this->assertStringContainsString((string) $document->id, $event->get_description());
        $page = $crud === 'd' ? 'view.php?id=' . $context->instanceid : 'view_document.php?id=' . $document->id;
        $this->assertStringContainsString($page, $event->get_url()->out(false));
        $this->assertSame('documentcompliance_documents', $classname::get_objectid_mapping()['db']);
        $this->assertFalse($classname::get_other_mapping());
    }

    /**
     * Document events need a module context and the owner.
     */
    public function test_document_event_validation(): void {
        [$context, $document] = $this->fixture();
        try {
            document_submitted::create(['objectid' => $document->id, 'context' => $context]);
            $this->fail('An event without relateduserid was accepted.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('relateduserid', $e->getMessage());
        }
        $this->expectException(\coding_exception::class);
        document_submitted::create([
            'objectid' => $document->id,
            'context' => \context_system::instance(),
            'relateduserid' => $document->userid,
        ]);
    }

    /**
     * notification_failed needs the recipient and the provider.
     */
    public function test_notification_failed_validation(): void {
        [$context, $document] = $this->fixture();
        $this->assertNotSame('', notification_failed::get_name());
        $this->assertFalse(notification_failed::get_other_mapping());
        $this->assertSame('documentcompliance_documents', notification_failed::get_objectid_mapping()['db']);
        $this->expectException(\coding_exception::class);
        notification_failed::create(['objectid' => $document->id, 'context' => $context, 'relateduserid' => $document->userid]);
    }

    /**
     * The course module viewed event.
     */
    public function test_course_module_viewed(): void {
        [$context, $document] = $this->fixture();
        $event = course_module_viewed::create(['objectid' => $document->documentcompliance, 'context' => $context]);
        $sink = $this->redirectEvents();
        $event->trigger();
        $this->assertCount(1, $sink->get_events());
        $this->assertSame('documentcompliance', course_module_viewed::get_objectid_mapping()['db']);
    }

    /**
     * A dashboard export is logged with its format and size, in the system context.
     */
    public function test_documents_exported(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $event = documents_exported::create(['other' => ['format' => 'zip', 'count' => 2]]);
        $sink = $this->redirectEvents();
        $event->trigger();
        $this->assertCount(1, $sink->get_events());
        $this->assertSame(\context_system::instance()->id, $event->get_context()->id);
        $this->assertStringContainsString("exported 2 document(s) as 'zip'", $event->get_description());
        $this->assertStringContainsString('dashboard.php', $event->get_url()->out(false));
        $this->assertNotEmpty(documents_exported::get_name());
        $this->assertFalse(documents_exported::get_other_mapping());
    }

    /**
     * The export event refuses to be created without its format and count.
     */
    public function test_documents_exported_validation(): void {
        $this->expectException(\coding_exception::class);
        documents_exported::create(['other' => ['format' => 'csv']]);
    }
}
