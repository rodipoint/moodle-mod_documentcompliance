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
 * Add a document: your own, or (for reviewers) an approved one on a student's behalf.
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

$id = required_param('id', PARAM_INT);
$itemid = required_param('itemid', PARAM_INT);
$forstudent = optional_param('forstudent', 0, PARAM_BOOL);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'documentcompliance');

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
$permissions = new permissions($context, (int) $USER->id);
$manager = document_manager::for_cm($cm);
$item = $manager->document_set()->get($itemid);
$viewurl = new moodle_url('/mod/documentcompliance/view.php', ['id' => $cm->id]);

$students = [];
if ($forstudent) {
    if (!$permissions->can_review()) {
        throw new required_capability_exception($context, 'mod/documentcompliance:signoff', 'nopermissions', '');
    }
    $students = array_map(
        'fullname',
        get_enrolled_users($context, 'mod/documentcompliance:submit', 0, 'u.*', 'u.lastname, u.firstname', 0, 0, true)
    );
} else {
    require_capability('mod/documentcompliance:submit', $context);
    if (!$manager->queries()->can_start_new((int) $USER->id, (int) $item->id)) {
        redirect($viewurl, get_string('submissionnotallowed', 'mod_documentcompliance'), null, notification::NOTIFY_ERROR);
    }
}

$pageurl = new moodle_url(
    '/mod/documentcompliance/add_document.php',
    ['id' => $cm->id, 'itemid' => $item->id, 'forstudent' => (int) $forstudent]
);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('adddocument', 'mod_documentcompliance'));
$PAGE->set_heading(format_string($course->fullname));

$form = new document_form($pageurl, [
    'documentcompliance' => $manager->get_activity(),
    'item' => $item,
    'context' => $context,
    'params' => ['id' => $cm->id, 'itemid' => $item->id, 'forstudent' => (int) $forstudent],
    'students' => $students,
]);

if ($form->is_cancelled()) {
    redirect($viewurl);
} else if ($data = $form->get_data()) {
    if ($forstudent) {
        $manager->actions()->create_approved((int) $data->studentid, $item, $data, (int) $USER->id);
        $message = get_string('documentuploadedforstudent', 'mod_documentcompliance');
    } else {
        $submitting = $form->is_submitting();
        $manager->actions()->create((int) $USER->id, $item, $data, $submitting);
        $message = get_string($submitting ? 'documentsubmitted' : 'documentsaved', 'mod_documentcompliance');
    }
    redirect($viewurl, $message, null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string(
    $forstudent ? 'uploaditemforstudent' : 'uploaditem',
    'mod_documentcompliance',
    format_string($item->name)
));
$form->display();
echo $OUTPUT->footer();
