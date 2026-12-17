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
 * Document Compliance dashboard: every document a reviewer can see, across their courses.
 *
 * Reachable from the top menu. Site managers see every activity, teachers the activities in their courses
 * (see \mod_documentcompliance\local\dashboard_scope). Reviewers approve submitted documents in bulk, download
 * reports and export the uploaded files as a ZIP here.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core_files\archive_writer;
use mod_documentcompliance\event\documents_exported;
use mod_documentcompliance\hook_callbacks;
use mod_documentcompliance\local\bulk_approver;
use mod_documentcompliance\local\compliance_report;
use mod_documentcompliance\local\dashboard_filter;
use mod_documentcompliance\local\dashboard_listing;
use mod_documentcompliance\local\dashboard_query;
use mod_documentcompliance\local\dashboard_scope;
use mod_documentcompliance\local\dashboard_students;
use mod_documentcompliance\local\document_exporter;
use mod_documentcompliance\local\pdfjs;
use mod_documentcompliance\local\report_download;
use mod_documentcompliance\output\dashboard_page;
use mod_documentcompliance\output\listing_page;

require_login(null, false);
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/mod/documentcompliance/dashboard.php');

// Only reviewers have a dashboard: someone who can view reports in no activity is refused.
$scope = new dashboard_scope((int) $USER->id);
if (!$scope->activities()) {
    throw new moodle_exception('nodashboardaccess', 'mod_documentcompliance');
}
// Only the reviewer's own students can be chosen, or named in a download.
$students = (new dashboard_students($scope))->names();
$studentid = optional_param('studentid', 0, PARAM_INT);

$filter = dashboard_filter::from_array([
    'courseid' => optional_param('courseid', 0, PARAM_INT),
    'activityid' => optional_param('activityid', 0, PARAM_INT),
    'statuses' => optional_param_array('status', [], PARAM_ALPHAEXT),
    'userid' => isset($students[$studentid]) ? $studentid : 0,
    'images' => optional_param('images', false, PARAM_BOOL),
]);
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);

$pageurl = new moodle_url('/mod/documentcompliance/dashboard.php', $filter->url_params());
$PAGE->set_url(new moodle_url($pageurl, ['page' => $page]));
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('dashboard', 'mod_documentcompliance'));
$PAGE->set_heading(get_string('dashboard', 'mod_documentcompliance'));
$PAGE->set_primary_active_tab(hook_callbacks::DASHBOARD_NODE);

$activityids = $filter->activity_ids($scope);
$compliance = new compliance_report(array_intersect_key($scope->activities(), array_flip($activityids)));
$query = new dashboard_query($activityids, $filter);

if ($action === 'approve') {
    require_sesskey();
    $approved = (new bulk_approver($scope))->approve(optional_param_array('documentids', [], PARAM_INT));
    $message = $approved ? get_string('bulkapproved', 'mod_documentcompliance', $approved)
        : get_string('bulkapprovednone', 'mod_documentcompliance');
    redirect($pageurl, $message, null, $approved ? \core\output\notification::NOTIFY_SUCCESS
        : \core\output\notification::NOTIFY_WARNING);
}
if ($action === 'export') {
    require_sesskey();
    $documents = $query->all();
    documents_exported::create(['other' => ['format' => 'zip', 'count' => count($documents)]])->trigger();
    // The ZIP goes straight to the browser and is never stored. A large one takes a while to send, so lift the
    // time limit and release the session, which would otherwise block the user's other pages until it finishes.
    core_php_time_limit::raise();
    \core\session\manager::write_close();
    $exporter = new document_exporter(\core\di::get(\core\clock::class));
    $archive = archive_writer::get_stream_writer($exporter->filename(), archive_writer::ZIP_WRITER);
    $exporter->write($archive, $documents, $scope->activities());
    die();
}

// Students' gaps are worked out from everything they handed in, not only the statuses being shown.
$missing = [];
if ($filter->notsubmitted) {
    $handedin = (new dashboard_query($activityids, $filter->with_all_statuses()))->outline();
    $missing = $compliance->missing($handedin, $filter->userid);
}
if ($download !== '') {
    $documents = $query->all();
    documents_exported::create(['other' => ['format' => $download, 'count' => count($documents)]])->trigger();
    $now = \core\di::get(\core\clock::class)->time();
    $filename = get_string('reportpdftitle', 'mod_documentcompliance') . '-' . userdate($now, '%Y%m%d-%H%M');
    $groupby = compliance_report::clean_grouping(optional_param('groupby', '', PARAM_ALPHA));
    $lines = $filter->describe($scope->activities(), $students[$filter->userid] ?? '');
    (new report_download($compliance, $scope->activities(), $documents, $missing, $lines))
        ->send($download, clean_filename($filename), $groupby, $filter->images);
    die();
}

$dashboard = new dashboard_page(
    $scope,
    $filter,
    $students,
    new listing_page(new dashboard_listing($query, $missing), max(0, $page), $pageurl)
);

$PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
if ($filter->images) {
    $PAGE->requires->js_call_amd('mod_documentcompliance/pdfviewer', 'initPreviews', [pdfjs::urls()]);
}
echo $OUTPUT->header();
echo $OUTPUT->render($dashboard);
echo $OUTPUT->footer();
