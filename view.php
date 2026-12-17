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
 * The activity's main page: add documents, see your own and, for reviewers, everyone's.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\filter_preferences;
use mod_documentcompliance\local\permissions;
use mod_documentcompliance\output\documents_table;
use mod_documentcompliance\output\set_checklist;
use mod_documentcompliance\output\status_filter;
use mod_documentcompliance\output\view_page;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'documentcompliance');

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/documentcompliance:view', $context);

$manager = document_manager::for_cm($cm);
$documentcompliance = $manager->get_activity();
$permissions = new permissions($context, (int) $USER->id);

$pageurl = new moodle_url('/mod/documentcompliance/view.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(format_string($documentcompliance->name));
$PAGE->set_heading(format_string($course->fullname));

// Log the view and mark the activity viewed for completion.
$event = \mod_documentcompliance\event\course_module_viewed::create(['objectid' => $cm->instance, 'context' => $context]);
$event->add_record_snapshot('course_modules', $cm);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('documentcompliance', $documentcompliance);
$event->trigger();
(new completion_info($course))->set_module_viewed($cm);

$page = new view_page();
$latestids = $manager->queries()->latest_ids();
$items = $manager->document_set()->items();

if ($permissions->can_submit()) {
    $page->with_checklist(new set_checklist(
        $items,
        $manager->queries()->progress_for_user((int) $USER->id),
        $permissions,
        (int) $cm->id
    ));
    $mydocuments = $manager->queries()->get_for_user((int) $USER->id);
    $page->with_my_documents(new documents_table($mydocuments, $permissions, $latestids, $items));
}

if ($permissions->can_review()) {
    foreach ($items as $item) {
        $page->with_upload_link(
            format_string($item->name, true, ['escape' => false]),
            new moodle_url('/mod/documentcompliance/add_document.php', ['id' => $cm->id, 'itemid' => $item->id, 'forstudent' => 1])
        );
    }
}

if ($permissions->can_view_report()) {
    $preferences = new filter_preferences((int) $USER->id);
    $selected = optional_param('filter', 0, PARAM_BOOL) && confirm_sesskey()
        ? $preferences->save(optional_param_array('status', [], PARAM_ALPHAEXT))
        : $preferences->get();
    $studentid = optional_param('studentid', 0, PARAM_INT);
    $students = get_enrolled_users($context, 'mod/documentcompliance:submit', 0, 'u.*', 'u.lastname, u.firstname');
    $studentnames = array_map('fullname', $students);
    if (!isset($studentnames[$studentid])) {
        $studentid = 0;
    }
    $filter = new status_filter(new moodle_url($pageurl, ['sesskey' => sesskey()]), $selected, $studentnames, $studentid);
    $documents = $manager->queries()->find($selected, $studentid);
    $page->with_all_documents($filter, new documents_table(
        $documents,
        $permissions,
        $latestids,
        $items,
        $manager->queries()->owners($documents)
    ));
}

echo $OUTPUT->header();
echo $OUTPUT->render($page);
echo $OUTPUT->footer();
