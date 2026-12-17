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
 * Delete an unapproved document, after confirmation.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\output\notification;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\permissions;

$documentid = required_param('id', PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$document = $DB->get_record(document_manager::TABLE, ['id' => $documentid], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($document->documentcompliance, 'documentcompliance');

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/documentcompliance:view', $context);
$manager = document_manager::for_cm($cm);
if (!(new permissions($context, (int) $USER->id))->can_delete($document, $manager->queries()->is_latest($document))) {
    throw new moodle_exception('cannotdeletedocument', 'mod_documentcompliance');
}

$viewurl = new moodle_url('/mod/documentcompliance/view.php', ['id' => $cm->id]);
$pageurl = new moodle_url('/mod/documentcompliance/delete_document.php', ['id' => $document->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('deletedocument', 'mod_documentcompliance'));
$PAGE->set_heading(format_string($course->fullname));

if ($confirm) {
    require_sesskey();
    $manager->actions()->delete($document, (int) $USER->id);
    redirect($viewurl, get_string('documentdeleted', 'mod_documentcompliance'), null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('deletedocument', 'mod_documentcompliance'));
echo $OUTPUT->confirm(
    get_string('confirmdeletedocument', 'mod_documentcompliance', format_string($document->documentname)),
    new moodle_url($pageurl, ['confirm' => 1, 'sesskey' => sesskey()]),
    $viewurl
);
echo $OUTPUT->footer();
