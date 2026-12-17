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
 * Edit your own draft or rejected document, and optionally submit it.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\output\notification;
use mod_documentcompliance\form\document_form;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\permissions;

$documentid = required_param('id', PARAM_INT);
$document = $DB->get_record(document_manager::TABLE, ['id' => $documentid], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($document->documentcompliance, 'documentcompliance');

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/documentcompliance:submit', $context);
if (!(new permissions($context, (int) $USER->id))->can_edit($document)) {
    throw new moodle_exception('cannoteditdocument', 'mod_documentcompliance');
}

$manager = document_manager::for_cm($cm);
$item = $manager->document_set()->get((int) $document->itemid);
$viewurl = new moodle_url('/mod/documentcompliance/view.php', ['id' => $cm->id]);
$pageurl = new moodle_url('/mod/documentcompliance/edit_document.php', ['id' => $document->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('editdocument', 'mod_documentcompliance'));
$PAGE->set_heading(format_string($course->fullname));

$draftitemid = file_get_submitted_draft_itemid('documentfile');
file_prepare_draft_area(
    $draftitemid,
    $context->id,
    'mod_documentcompliance',
    document_manager::FILEAREA,
    $document->id,
    document_manager::file_options()
);

$form = new document_form($pageurl, [
    'documentcompliance' => $manager->get_activity(),
    'item' => $item,
    'context' => $context,
    'params' => ['id' => $document->id],
]);
$form->set_data([
    'documentname' => $document->documentname,
    'documentid' => $document->documentid,
    'issuedate' => $document->issuedate,
    'expirationdate' => $document->expirationdate,
    'noexpirationdate' => empty($document->expirationdate),
    'documentfile' => $draftitemid,
]);

if ($form->is_cancelled()) {
    redirect($viewurl);
} else if ($data = $form->get_data()) {
    $submitting = $form->is_submitting();
    $manager->actions()->update($document, $data, $submitting);
    redirect(
        $viewurl,
        get_string($submitting ? 'documentsubmitted' : 'documentsaved', 'mod_documentcompliance'),
        null,
        notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('editdocument', 'mod_documentcompliance'));
$form->display();
echo $OUTPUT->footer();
