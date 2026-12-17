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
 * Activity report: documents filtered by status and student, viewable or downloadable.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_documentcompliance\local\compliance_report;
use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\dashboard_listing;
use mod_documentcompliance\local\dashboard_query;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\pdfjs;
use mod_documentcompliance\local\report_download;
use mod_documentcompliance\local\status;
use mod_documentcompliance\output\listing_page;
use mod_documentcompliance\output\report_page;
use mod_documentcompliance\output\status_filter;

$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$studentid = optional_param('studentid', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$requested = optional_param_array('status', [], PARAM_ALPHAEXT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'documentcompliance');

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/documentcompliance:viewreport', $context);

$documentcompliance = document_manager::for_cm($cm)->get_activity();
$activity = (object) [
    'id' => (int) $documentcompliance->id,
    'name' => format_string($documentcompliance->name, true, ['context' => $context, 'escape' => false]),
    'course' => (int) $course->id,
    'coursename' => format_string(
        $course->fullname,
        true,
        ['context' => context_course::instance($course->id), 'escape' => false]
    ),
    'cmid' => (int) $cm->id,
    'contextid' => (int) $context->id,
];

// Unknown statuses and students are ignored; with no status chosen the report shows valid documents.
$students = array_map(
    'fullname',
    get_enrolled_users($context, 'mod/documentcompliance:submit', 0, 'u.*', 'u.lastname, u.firstname')
);
if (!isset($students[$studentid])) {
    $studentid = 0;
}
$filter = dashboard_filter::from_array([
    'activityid' => $activity->id,
    'statuses' => array_intersect([...document_state::all(), dashboard_filter::NOT_SUBMITTED], $requested)
        ?: [status::APPROVED, document_state::EXPIRING],
    'userid' => $studentid,
    'images' => optional_param('images', false, PARAM_BOOL),
]);

$params = ['id' => $cm->id, 'studentid' => $studentid] + $filter->display_params();
$pageurl = new moodle_url('/mod/documentcompliance/report.php', $params);
$PAGE->set_url(new moodle_url($pageurl, ['page' => $page]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('report', 'mod_documentcompliance'));
$PAGE->set_heading(format_string($course->fullname));

$compliance = new compliance_report([$activity->id => $activity]);
$query = new dashboard_query([$activity->id], $filter);
// Students' gaps are worked out from everything they handed in, not only the statuses being shown.
$missing = [];
if ($filter->notsubmitted) {
    $handedin = (new dashboard_query([$activity->id], $filter->with_all_statuses()))->outline();
    $missing = $compliance->missing($handedin, $studentid);
}

if ($download !== '') {
    $now = \core\di::get(\core\clock::class)->time();
    $filename = clean_filename($activity->name . '-' . userdate($now, '%Y%m%d-%H%M'));
    $groupby = compliance_report::clean_grouping(optional_param('groupby', '', PARAM_ALPHA));
    $lines = $filter->describe([$activity->id => $activity], $students[$studentid] ?? '');
    (new report_download($compliance, [$activity->id => $activity], $query->all(), $missing, $lines))
        ->send($download, $filename, $groupby, $filter->images);
    die();
}

$filterform = new status_filter(
    new moodle_url('/mod/documentcompliance/report.php', ['id' => $cm->id]),
    $filter->statuses,
    $students,
    $studentid,
    $filter
);
$listing = new dashboard_listing($query, $missing);
$reportpage = new report_page($filterform, new listing_page($listing, $page, $pageurl), $activity, $filter->images);
if ($filter->images) {
    $PAGE->requires->js_call_amd('mod_documentcompliance/pdfviewer', 'initPreviews', [pdfjs::urls()]);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_documentcompliance'));
echo $OUTPUT->render($reportpage);
echo $OUTPUT->footer();
