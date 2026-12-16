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
 * Notification templates: {token} replacement and the HTML version of a message.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use context_course;
use html_writer;
use moodle_url;
use stdClass;

/**
 * Builds the {token} values for a document and fills them into teacher-configured templates.
 *
 * Templates are plain text. The HTML version escapes the text and only adds line breaks and links,
 * so nothing a student or teacher types becomes markup.
 *
 * @package    mod_documentcompliance
 */
final class message_template {
    /**
     * Token values describing a document, its owner, its course and its reviewers.
     *
     * @param stdClass $recipient User the message is addressed to ({user_*} tokens).
     * @param stdClass $course Course record.
     * @param stdClass $document Document record.
     * @param int $cmid Course module id, for {activity_url}.
     * @param array $extras More token => value pairs to add or override.
     * @return array<string, string> Token => value.
     */
    public static function tokens(
        stdClass $recipient,
        stdClass $course,
        stdClass $document,
        int $cmid,
        array $extras = []
    ): array {
        $coursecontext = context_course::instance($course->id);
        $owner = \core_user::get_user($document->userid);
        $dateformat = get_string('strftimedate', 'mod_documentcompliance');
        $ownername = $owner ? fullname($owner) : '';
        $reviewer = !empty($document->signoffuserid) ? \core_user::get_user($document->signoffuserid) : null;
        $teachers = implode(', ', array_map(
            'fullname',
            get_enrolled_users($coursecontext, 'mod/documentcompliance:signoff', 0, 'u.*', 'u.lastname, u.firstname')
        ));

        $tokens = [
            '{user_fullname}' => fullname($recipient),
            '{user_firstname}' => (string) ($recipient->firstname ?? ''),
            '{student_fullname}' => $ownername,
            '{student_name}' => $ownername,
            '{approver_fullname}' => $reviewer ? fullname($reviewer) : '',
            '{rejection_reason}' => (string) ($document->signoffcomment ?? ''),
            '{course_teachers}' => $teachers,
            '{assigned_teachers}' => $teachers,
            '{course_fullname}' => format_string($course->fullname, true, ['context' => $coursecontext]),
            '{course_shortname}' => format_string($course->shortname, true, ['context' => $coursecontext]),
            '{document_name}' => (string) $document->documentname,
            '{document_id}' => ($document->documentid ?? '') !== '' ? (string) $document->documentid
                : get_string('notapplicable', 'mod_documentcompliance'),
            '{document_issuedate}' => !empty($document->issuedate) ? userdate($document->issuedate, $dateformat, $owner) : '',
            '{document_expirationdate}' => !empty($document->expirationdate)
                ? userdate($document->expirationdate, $dateformat, $owner) : '',
            '{activity_url}' => (new moodle_url('/mod/documentcompliance/view.php', ['id' => $cmid]))->out(false),
        ];
        return array_merge($tokens, $extras);
    }

    /**
     * Fill tokens into a template, or into the fallback when the template is empty.
     *
     * @param string|null $template Teacher-configured template.
     * @param string $fallback Text to use when the template is empty.
     * @param array $tokens Token => value.
     * @return string
     */
    public static function render(?string $template, string $fallback, array $tokens): string {
        $text = trim((string) $template);
        if ($text === '') {
            $text = $fallback;
        }
        return str_replace(array_keys($tokens), array_values($tokens), $text);
    }

    /**
     * The HTML version of a plain-text message: escaped, with line breaks kept and a link to $url.
     *
     * If the text contains the URL it becomes a link; otherwise a link is added at the end.
     *
     * @param string $text Plain-text message.
     * @param moodle_url $url Page the message is about.
     * @param string $linktext Text of the added link.
     * @return string
     */
    public static function html(string $text, moodle_url $url, string $linktext): string {
        $html = nl2br(s($text));
        $escapedurl = s($url->out(false));
        $link = html_writer::link($url, s($linktext));
        if (strpos($html, $escapedurl) !== false) {
            return str_replace($escapedurl, $link, $html);
        }
        return $html . html_writer::tag('p', $link);
    }
}
