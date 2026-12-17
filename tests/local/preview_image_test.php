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

use mod_documentcompliance\task\make_preview;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for stored previews of documents and the task that makes them.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(preview_image::class)]
#[CoversClass(make_preview::class)]
final class preview_image_test extends \advanced_testcase {
    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \stdClass Document. */
    private \stdClass $document;

    /**
     * An activity with a document.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->activity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $this->document = $this->generator()->create_document([
            'documentcompliance' => $this->activity->id,
            'userid' => $generator->create_and_enrol($course, 'student')->id,
        ]);
    }

    /**
     * The plugin's generator.
     *
     * @return \mod_documentcompliance_generator
     */
    private function generator(): \mod_documentcompliance_generator {
        return $this->getDataGenerator()->get_plugin_generator('mod_documentcompliance');
    }

    /**
     * PNG content.
     *
     * @param int $width Width.
     * @param int $height Height.
     * @return string
     */
    private static function png(int $width, int $height): string {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));
        return ob_get_clean();
    }

    /**
     * A preview is made once, reduced, with its size known only from then on, and found again by its address.
     */
    public function test_get(): void {
        $file = $this->generator()->create_document_file($this->document, 'card.png', self::png(2800, 1400));
        $this->assertTrue(preview_image::supports($file));
        $this->assertNull(preview_image::size($file));

        $preview = preview_image::get($file);
        $this->assertSame('image/jpeg', $preview->get_mimetype());
        $this->assertSame([1400, 700], preview_image::size($file));
        $this->assertEquals($preview->get_id(), preview_image::get($file)->get_id());

        $contextid = (int) $file->get_contextid();
        $name = basename(preview_image::url($file));
        $this->assertEquals($file->get_id(), preview_image::original($contextid, (int) $this->document->id, $name)->get_id());
        $this->assertNull(preview_image::original($contextid, (int) $this->document->id, 'other.jpg'));
    }

    /**
     * Files that aren't pictures, or only claim to be, have no preview; nor do PDFs without Ghostscript.
     */
    public function test_unsupported(): void {
        global $CFG;
        $CFG->pathtogs = '';
        foreach (['letter.docx' => false, 'drawing.svg' => false, 'scan.pdf' => false, 'fake.png' => true] as $name => $supported) {
            $file = $this->generator()->create_document_file($this->document, $name, 'content of ' . $name);
            $this->assertSame($supported, preview_image::supports($file), $name);
            $this->assertNull(preview_image::get($file), $name);
        }
    }

    /**
     * An upload has its preview made by the task; a new upload replaces it and deleting the document deletes it.
     */
    public function test_follows_document(): void {
        $cm = get_coursemodule_from_instance('documentcompliance', $this->activity->id);
        $manager = document_manager::for_cm($cm);
        $item = $manager->document_set()->get((int) $this->document->itemid);
        $fs = get_file_storage();
        $contextid = \context_module::instance($cm->id)->id;
        $upload = function (int $width) use ($fs): \stdClass {
            // Running tasks changes the user.
            $this->setUser($this->document->userid);
            $draft = file_get_unused_draft_itemid();
            $fs->create_file_from_string([
                'contextid' => \context_user::instance($this->document->userid)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draft,
                'filepath' => '/',
                'filename' => 'card.png',
            ], self::png($width, 10));
            return (object) ['documentfile' => $draft];
        };
        $previews = fn(int $id) => array_values(
            $fs->get_area_files($contextid, 'mod_documentcompliance', 'preview', $id, 'id', false)
        );

        $document = $manager->actions()->create((int) $this->document->userid, $item, $upload(20), false);
        $this->assertSame([], $previews((int) $document->id));
        $this->runAdhocTasks(make_preview::class);
        $first = $previews((int) $document->id);
        $this->assertStringEndsWith('-20x10.jpg', $first[0]->get_filename());

        $manager->actions()->update($document, $upload(30), false);
        $this->runAdhocTasks(make_preview::class);
        $second = $previews((int) $document->id);
        $this->assertCount(1, $second);
        $this->assertStringEndsWith('-30x10.jpg', $second[0]->get_filename());

        $manager->actions()->delete($document, (int) $this->document->userid);
        $this->assertSame([], $previews((int) $document->id));
    }
}
