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
 * Moodle callbacks for the Document Compliance activity.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_documentcompliance\completion\custom_completion;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\permissions;
use mod_documentcompliance\local\preview_image;
use mod_documentcompliance\local\set_form_data;

/**
 * Which Moodle features the activity supports.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True or false if the feature is known, null otherwise.
 */
function documentcompliance_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ASSESSMENT;
        default:
            return null;
    }
}

/**
 * Save a new activity.
 *
 * @param stdClass $data Data from mod_form.php.
 * @param mod_documentcompliance_mod_form|null $mform The form.
 * @return int New activity id.
 */
function documentcompliance_add_instance(stdClass $data, $mform = null): int {
    global $DB;
    $data->timecreated = \core\di::get(\core\clock::class)->time();
    $data->timemodified = $data->timecreated;
    $id = $DB->insert_record('documentcompliance', $data);
    $items = set_form_data::to_items($data) ?: set_form_data::default_items((string) $data->name);
    document_set::for_activity($id)->save($items);
    return $id;
}

/**
 * Save changes to an activity.
 *
 * @param stdClass $data Data from mod_form.php.
 * @param mod_documentcompliance_mod_form|null $mform The form.
 * @return bool
 */
function documentcompliance_update_instance(stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    $DB->update_record('documentcompliance', $data);
    $items = set_form_data::to_items($data);
    if ($items !== null) {
        document_set::for_activity((int) $data->id)->save($items);
    }
    return true;
}

/**
 * Delete an activity and its documents. Moodle deletes the files with the activity's context.
 *
 * @param int $id Activity id.
 * @return bool
 */
function documentcompliance_delete_instance($id): bool {
    global $DB;
    if (!$DB->record_exists('documentcompliance', ['id' => $id])) {
        return false;
    }
    $DB->delete_records('documentcompliance_notifications', ['documentcompliance' => $id]);
    $DB->delete_records(document_manager::TABLE, ['documentcompliance' => $id]);
    document_set::for_activity((int) $id)->delete_all();
    $DB->delete_records('documentcompliance', ['id' => $id]);
    return true;
}

/**
 * Information Moodle caches about each activity: the settings the completion rules need.
 *
 * @param stdClass $coursemodule Course module record.
 * @return cached_cm_info|false
 */
function documentcompliance_get_coursemodule_info($coursemodule) {
    global $DB;
    $documentcompliance = $DB->get_record(
        'documentcompliance',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, requiresignoff, ' . custom_completion::RULE
    );
    if (!$documentcompliance) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $documentcompliance->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('documentcompliance', $documentcompliance, $coursemodule->id, false);
    }
    $info->customdata = ['requiresignoff' => (int) $documentcompliance->requiresignoff];
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $rule = custom_completion::RULE;
        $info->customdata['customcompletionrules'] = [$rule => (int) $documentcompliance->{$rule}];
    }
    return $info;
}

/**
 * Add the "delete all documents" option to the course reset form.
 *
 * @param MoodleQuickForm $mform Course reset form.
 */
function documentcompliance_reset_course_form_definition($mform): void {
    $mform->addElement('header', 'documentcomplianceheader', get_string('modulenameplural', 'mod_documentcompliance'));
    $mform->addElement('advcheckbox', 'reset_documentcompliance_documents', get_string('resetdocuments', 'mod_documentcompliance'));
}

/**
 * Default for the course reset option.
 *
 * @param stdClass $course Course.
 * @return array
 */
function documentcompliance_reset_course_form_defaults($course): array {
    return ['reset_documentcompliance_documents' => 1];
}

/**
 * Delete documents when a course is reset with that option chosen.
 *
 * @param stdClass $data Course reset form data.
 * @return array Status rows for the reset report.
 */
function documentcompliance_reset_userdata($data): array {
    global $DB;
    if (empty($data->reset_documentcompliance_documents)) {
        return [];
    }
    $fs = get_file_storage();
    foreach (get_coursemodules_in_course('documentcompliance', $data->courseid) as $cm) {
        $context = context_module::instance($cm->id);
        $fs->delete_area_files($context->id, 'mod_documentcompliance', document_manager::FILEAREA);
        preview_image::delete((int) $context->id);
        $DB->delete_records('documentcompliance_notifications', ['documentcompliance' => $cm->instance]);
        $DB->delete_records(document_manager::TABLE, ['documentcompliance' => $cm->instance]);
    }
    return [[
        'component' => get_string('modulenameplural', 'mod_documentcompliance'),
        'item' => get_string('resetdocuments', 'mod_documentcompliance'),
        'error' => false,
    ]];
}

/**
 * Add the report link to the activity's navigation.
 *
 * @param settings_navigation $settingsnav Settings navigation.
 * @param navigation_node|null $node The activity's node.
 */
function documentcompliance_extend_settings_navigation(settings_navigation $settingsnav, ?navigation_node $node = null): void {
    $cm = $settingsnav->get_page()->cm;
    if (!$node || !$cm || !has_capability('mod/documentcompliance:viewreport', $cm->context)) {
        return;
    }
    $node->add(
        get_string('report', 'mod_documentcompliance'),
        new moodle_url('/mod/documentcompliance/report.php', ['id' => $cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'documentcompliancereport',
        new pix_icon('i/report', '')
    );
}

/**
 * Serve an uploaded document file, or its preview, to its owner or to someone who can view reports.
 *
 * @param stdClass $course Course.
 * @param stdClass $cm Course module.
 * @param context $context Context of the file.
 * @param string $filearea File area.
 * @param array $args Remaining path: item id, then the file path and name.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options Extra send_stored_file() options.
 * @return bool False if the file can't be served; otherwise the file is sent and the script ends.
 */
function documentcompliance_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;
    $areas = [document_manager::FILEAREA, preview_image::FILEAREA];
    if ($context->contextlevel != CONTEXT_MODULE || !in_array($filearea, $areas, true)) {
        return false;
    }
    require_login($course, true, $cm);

    $documentid = (int) array_shift($args);
    $document = $DB->get_record(document_manager::TABLE, ['id' => $documentid, 'documentcompliance' => $cm->instance]);
    if (!$document || !(new permissions($context, (int) $USER->id))->can_view($document)) {
        return false;
    }

    $filename = array_pop($args);
    if ($filearea === preview_image::FILEAREA) {
        $original = preview_image::original((int) $context->id, $documentid, (string) $filename);
        // Making a preview can take a moment; don't hold up the user's other requests meanwhile.
        \core\session\manager::write_close();
        $preview = $original ? preview_image::get($original) : null;
        if (!$preview) {
            return false;
        }
        // The address changes with the content, so the user's own browser can keep it without asking again, but only for
        // a day because it is personal data. (Moodle's 'immutable' option would make that 90 days.)
        send_stored_file($preview, DAYSECS, 0, false, ['cacheability' => 'private'] + $options);
    }
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_documentcompliance', $filearea, $documentid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
