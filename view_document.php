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
 * View one document; reviewers can also correct its details and approve or reject it.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\output\notification;
use mod_documentcompliance\form\correction_form;
use mod_documentcompliance\form\signoff_form;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\pdfjs;
use mod_documentcompliance\local\permissions;
use mod_documentcompliance\output\document_page;

$documentid = required_param('id', PARAM_INT);
$document = $DB->get_record(document_manager::TABLE, ['id' => $documentid], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($document->documentcompliance, 'documentcompliance');

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/documentcompliance:view', $context);
$permissions = new permissions($context, (int) $USER->id);
if (!$permissions->can_view($document)) {
    throw new required_capability_exception($context, 'mod/documentcompliance:viewreport', 'nopermissions', '');
}

$manager = document_manager::for_cm($cm);
$pageurl = new moodle_url('/mod/documentcompliance/view_document.php', ['id' => $document->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('viewdocument', 'mod_documentcompliance'));
$PAGE->set_heading(format_string($course->fullname));

// Reviewers' forms. moodleform checks the sesskey on submission.
$correctionform = null;
if ($permissions->can_review()) {
    $correctionform = new correction_form($pageurl, ['documentid' => $document->id]);
    $correctionform->set_data([
        'documentname' => $document->documentname,
        'documentid' => $document->documentid,
        'issuedate' => $document->issuedate,
        'expirationdate' => $document->expirationdate,
    ]);
    if (optional_param('action', '', PARAM_ALPHA) === 'correct' && ($data = $correctionform->get_data())) {
        $manager->review()->correct($document, $data, (int) $USER->id);
        redirect($pageurl, get_string('correctionsaved', 'mod_documentcompliance'), null, notification::NOTIFY_SUCCESS);
    }
}

$decisionform = null;
if ($permissions->can_decide($document)) {
    $decisionform = new signoff_form($pageurl, ['documentid' => $document->id]);
    if ($decisionform->is_cancelled()) {
        redirect($pageurl);
    }
    if (optional_param('action', '', PARAM_ALPHA) === 'decide' && ($data = $decisionform->get_data())) {
        $approve = (int) $data->signoffdecision === signoff_form::APPROVE;
        $manager->review()->decide($document, $approve, (string) $data->signoffcomment, (int) $USER->id);
        redirect(
            $pageurl,
            get_string($approve ? 'signoffrecorded_pending' : 'signoffrecorded', 'mod_documentcompliance'),
            null,
            notification::NOTIFY_SUCCESS
        );
    }
}

$owner = core_user::get_user($document->userid, '*', MUST_EXIST);
$document->state = $manager->queries()->state_of($document);
$page = new document_page(
    $document,
    $context,
    $owner,
    !$permissions->is_owner($document),
    new moodle_url('/mod/documentcompliance/view.php', ['id' => $cm->id])
);
$items = $manager->document_set()->items();
if (isset($items[(int) $document->itemid])) {
    $page->with_requirement(format_string($items[(int) $document->itemid]->name, true, ['escape' => false]));
}
if ($correctionform) {
    $page->with_correction_form($correctionform->render());
}
if ($decisionform) {
    $page->with_decision_form($decisionform->render());
}
if ($permissions->can_delete($document, $manager->queries()->is_latest($document))) {
    $page->with_delete_link(new moodle_url('/mod/documentcompliance/delete_document.php', ['id' => $document->id]));
}

$PAGE->requires->js_call_amd('mod_documentcompliance/pdfviewer', 'init', [pdfjs::urls()]);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('viewdocument', 'mod_documentcompliance'));
echo $OUTPUT->render($page);
echo $OUTPUT->footer();
