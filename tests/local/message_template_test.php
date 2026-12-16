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
 * Tests for message token building and rendering.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(message_template::class)]
final class message_template_test extends \advanced_testcase {
    /**
     * Tokens describe the recipient, the owner, the reviewer, the course and the document.
     */
    public function test_tokens(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Safety <b>101</b>', 'shortname' => 'S101']);
        $activity = $generator->create_module('documentcompliance', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $teacher = $generator->create_and_enrol($course, 'teacher', ['firstname' => 'Tom', 'lastname' => 'Ray']);
        $document = $generator->get_plugin_generator('mod_documentcompliance')->create_document([
            'documentcompliance' => $activity->id,
            'userid' => $student->id,
            'documentname' => 'CPR',
            'documentid' => '',
            'signoffuserid' => $teacher->id,
            'signoffcomment' => 'Unreadable',
            'issuedate' => null,
        ]);

        $tokens = message_template::tokens($teacher, $course, $document, (int) $activity->cmid, ['{extra}' => 'x']);

        $this->assertSame('Tom Ray', $tokens['{user_fullname}']);
        $this->assertSame('Tom', $tokens['{user_firstname}']);
        $this->assertSame('Ann Lee', $tokens['{student_fullname}']);
        $this->assertSame('Tom Ray', $tokens['{approver_fullname}']);
        $this->assertSame('Tom Ray', $tokens['{course_teachers}']);
        $this->assertSame('Unreadable', $tokens['{rejection_reason}']);
        $this->assertSame('S101', $tokens['{course_shortname}']);
        $this->assertStringNotContainsString('<b>', $tokens['{course_fullname}']);
        $this->assertSame('CPR', $tokens['{document_name}']);
        $this->assertSame(get_string('notapplicable', 'mod_documentcompliance'), $tokens['{document_id}']);
        $this->assertSame('', $tokens['{document_issuedate}']);
        $this->assertNotSame('', $tokens['{document_expirationdate}']);
        $this->assertStringContainsString('/mod/documentcompliance/view.php?id=' . $activity->cmid, $tokens['{activity_url}']);
        $this->assertSame('x', $tokens['{extra}']);
    }

    /**
     * The template is used when set, the fallback when it is blank.
     */
    public function test_render(): void {
        $tokens = ['{name}' => 'Ann', '{doc}' => 'CPR'];
        $this->assertSame('Hi Ann, CPR', message_template::render('Hi {name}, {doc}', 'fallback', $tokens));
        $this->assertSame('Dear Ann', message_template::render("  \n ", 'Dear {name}', $tokens));
        $this->assertSame('Dear Ann', message_template::render(null, 'Dear {name}', $tokens));
        $this->assertSame('{unknown}', message_template::render('{unknown}', '', $tokens));
    }

    /**
     * The HTML version escapes the text and links the URL, in place or appended.
     */
    public function test_html(): void {
        $url = new \moodle_url('/mod/documentcompliance/view.php', ['id' => 5]);
        $html = message_template::html("<script>x</script>\nSee " . $url->out(false), $url, 'Open');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<br />', $html);
        $this->assertSame(1, substr_count($html, '<a '));
        $this->assertStringNotContainsString('<p>', $html);

        $appended = message_template::html('No link here', $url, 'Open <now>');
        $this->assertStringContainsString('<p><a href=', $appended);
        $this->assertStringContainsString('Open &lt;now&gt;', $appended);
    }
}
