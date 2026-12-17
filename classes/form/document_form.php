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
 * Form for adding or editing a document.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use html_writer;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\pdfjs;
use mod_documentcompliance\local\uploaded_file_check;
use mod_documentcompliance\local\validity;
use moodle_url;
use stdClass;

/**
 * The document details form: name, identity number, file, dates and the owner's certification.
 *
 * Custom data:
 * - documentcompliance (stdClass): the activity record;
 * - item (stdClass): the document set item being uploaded, which sets the name choices, ID rule and validity;
 * - context (\context_module): the activity context;
 * - params (array): hidden page parameters to post back, e.g. ['id' => $cmid];
 * - students (array, optional): user id => name. When given, a reviewer is uploading on someone's behalf
 *   and must choose whose document it is.
 *
 * @package    mod_documentcompliance
 */
class document_form extends \moodleform {
    /** @var int Longest value the database accepts for the name and identity number. */
    private const MAX_LENGTH = 255;

    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $documentcompliance = $this->_customdata['documentcompliance'];
        $item = $this->_customdata['item'];

        foreach ($this->_customdata['params'] as $name => $value) {
            $mform->addElement('hidden', $name, $value);
            $mform->setType($name, PARAM_INT);
        }

        if (!empty($this->_customdata['students'])) {
            $options = ['' => get_string('selectastudent', 'mod_documentcompliance')] + $this->_customdata['students'];
            $mform->addElement('select', 'studentid', get_string('student', 'mod_documentcompliance'), $options);
            $mform->addHelpButton('studentid', 'student', 'mod_documentcompliance');
            $mform->addRule('studentid', null, 'required', null, 'client');
        } else if (empty($documentcompliance->requiresignoff)) {
            // Without a reviewer, the owner certifies the document themselves.
            $verbiage = trim((string) $documentcompliance->signoffverbiage) !== '' ? $documentcompliance->signoffverbiage
                : get_string('signoffverbiage_default', 'mod_documentcompliance');
            $mform->addElement(
                'static',
                'signoffverbiage',
                get_string('signoffverbiage', 'mod_documentcompliance'),
                format_text($verbiage, FORMAT_MOODLE, ['context' => $this->_customdata['context']])
            );
            $accept = get_string('studentsignoffaccept', 'mod_documentcompliance');
            $mform->addElement('advcheckbox', 'studentsignoffaccepted', '', $accept);
        }

        $this->add_name_element($item);

        if (!empty($item->documentidrequired)) {
            $mform->addElement('text', 'documentid', get_string('documentid', 'mod_documentcompliance'));
            $mform->setType('documentid', PARAM_TEXT);
            $mform->addRule('documentid', null, 'required', null, 'client');
            $mform->addRule(
                'documentid',
                get_string('maximumchars', '', self::MAX_LENGTH),
                'maxlength',
                self::MAX_LENGTH,
                'client'
            );
        }

        $mform->addElement(
            'filepicker',
            'documentfile',
            get_string('documentfile', 'mod_documentcompliance'),
            null,
            document_manager::file_options()
        );
        $mform->addRule('documentfile', null, 'required', null, 'client');

        // Upload comes before the dates, so the dates read from the file can be checked after uploading.
        if (get_config('mod_documentcompliance', 'autodetectdates')) {
            $mform->addElement(
                'static',
                'autodetectstatus',
                '',
                html_writer::div('', '', ['id' => 'documentcompliance-autodetect', 'aria-live' => 'polite'])
            );
            $this->add_autodetect_js($item);
        }

        $this->add_date_elements($item);

        $buttons = [
            $mform->createElement('submit', 'savebutton', get_string('savedraft', 'mod_documentcompliance')),
            $mform->createElement('submit', 'submitbutton', get_string('submitdocument', 'mod_documentcompliance')),
            $mform->createElement('cancel'),
        ];
        if (!empty($this->_customdata['students'])) {
            // Uploads for someone else are approved immediately, so there is no draft.
            unset($buttons[0]);
        }
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Whether the owner chose to submit the document rather than save a draft.
     *
     * @return bool
     */
    public function is_submitting(): bool {
        $data = $this->get_submitted_data();
        return $data && !empty($data->submitbutton);
    }

    /**
     * The submitted values, with no expiration date when the document is marked as never expiring.
     *
     * @return stdClass|null Null when nothing valid was submitted.
     */
    public function get_data(): ?stdClass {
        $data = parent::get_data();
        if ($data && !empty($data->noexpirationdate)) {
            $data->expirationdate = 0;
        }
        return $data;
    }

    /**
     * Check the submitted values.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Field name => error message.
     */
    public function validation($data, $files): array {
        $item = $this->_customdata['item'];
        $errors = parent::validation($data, $files) + $this->validate_details($item, $data) + $this->validate_owner($data);
        $errors += $this->validate_file((int) ($data['documentfile'] ?? 0));
        return $errors + $this->validate_expiry($item, $data);
    }

    /**
     * Check a file was uploaded, and that a PDF or image really is one.
     *
     * @param int $draftitemid The file picker's draft area.
     * @return array Field name => error message.
     */
    private function validate_file(int $draftitemid): array {
        global $USER;
        $files = get_file_storage()->get_area_files(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftitemid,
            'id',
            false
        );
        if (!$files) {
            return ['documentfile' => get_string('documentfilerequired', 'mod_documentcompliance')];
        }
        // Refuse it now, while the uploader can pick another file, rather than leave the reviewer one that won't open.
        foreach ($files as $file) {
            if (!uploaded_file_check::is_genuine($file)) {
                return ['documentfile' => get_string('documentfileinvalid', 'mod_documentcompliance')];
            }
        }
        return [];
    }

    /**
     * Check the name is one the item accepts, and the identity number is given when the item asks for one.
     *
     * @param stdClass $item Document set item.
     * @param array $data Submitted values.
     * @return array Field name => error message.
     */
    private function validate_details(stdClass $item, array $data): array {
        $errors = [];
        $names = document_set::names_for($item);
        if (count($names) > 1 && !in_array(trim((string) ($data['documentname'] ?? '')), $names, true)) {
            $errors['documentname'] = get_string('required');
        }
        if (!empty($item->documentidrequired) && trim((string) ($data['documentid'] ?? '')) === '') {
            $errors['documentid'] = get_string('required');
        }
        return $errors;
    }

    /**
     * Check whose document it is: a reviewer uploading for someone must pick one of the students offered,
     * and an owner submitting without sign-off must certify the document.
     *
     * @param array $data Submitted values.
     * @return array Field name => error message.
     */
    private function validate_owner(array $data): array {
        $students = $this->_customdata['students'] ?? [];
        if ($students) {
            return array_key_exists((int) ($data['studentid'] ?? 0), $students) ? [] : ['studentid' => get_string('required')];
        }
        $mustcertify = empty($this->_customdata['documentcompliance']->requiresignoff) && !empty($data['submitbutton']);
        if ($mustcertify && empty($data['studentsignoffaccepted'])) {
            return ['studentsignoffaccepted' => get_string('studentsignoffaccept_required', 'mod_documentcompliance')];
        }
        return [];
    }

    /**
     * Check the dates, and that a submitted document without a validity period has an expiration date
     * or is marked as never expiring.
     *
     * @param stdClass $item Document set item, which sets the validity period.
     * @param array $data Submitted values.
     * @return array Field name => error message.
     */
    private function validate_expiry(stdClass $item, array $data): array {
        // Only items without a validity period offer the "never expires" choice, so it's ignored for the others.
        $unlimited = validity::describe($item) === '';
        if ($unlimited && !empty($data['noexpirationdate'])) {
            return [];
        }
        $expirationdate = (int) ($data['expirationdate'] ?? 0);
        $errors = $this->validate_dates($item, (int) ($data['issuedate'] ?? 0), $expirationdate);
        // Without a validity period the date starts at today, so this catches a date nobody filled in.
        $today = validity::end_of_day(\core\di::get(\core\clock::class)->time());
        if ($unlimited && !empty($data['submitbutton']) && $expirationdate <= $today) {
            $label = get_string('noexpirationdate', 'mod_documentcompliance');
            $errors += ['expirationdate' => get_string('expirationdaterequired', 'mod_documentcompliance', $label)];
        }
        return $errors;
    }

    /**
     * Check the expiration date is after the issue date and within the validity period.
     *
     * @param stdClass $item Document set item, which sets the validity period.
     * @param int $issuedate Issue date timestamp.
     * @param int $expirationdate Expiration date timestamp.
     * @return array Field name => error message.
     */
    private function validate_dates(stdClass $item, int $issuedate, int $expirationdate): array {
        if (!$issuedate || !$expirationdate) {
            return [];
        }
        if ($issuedate > $expirationdate) {
            return ['expirationdate' => get_string('expirationbeforeissue', 'mod_documentcompliance')];
        }
        $max = validity::max_expiration($item, $issuedate);
        if ($max !== null && $expirationdate > $max) {
            return ['expirationdate' => get_string('expirationafterlifespan', 'mod_documentcompliance', (object) [
                'validity' => validity::describe($item),
                'date' => userdate($max, get_string('strftimedate', 'langconfig')),
            ])];
        }
        return [];
    }

    /**
     * Add the document name: fixed to the item's name, or a choice from the item's accepted names.
     *
     * @param stdClass $item Document set item.
     */
    private function add_name_element(stdClass $item): void {
        $mform = $this->_form;
        $label = get_string('documentname', 'mod_documentcompliance');
        $names = document_set::names_for($item);
        if (count($names) === 1) {
            $mform->addElement('text', 'documentname', $label, ['size' => min(80, max(20, \core_text::strlen($names[0]) + 2))]);
            $mform->setType('documentname', PARAM_TEXT);
            $mform->setConstant('documentname', $names[0]);
            $mform->freeze('documentname');
            return;
        }
        $options = ['' => get_string('choosedocument', 'mod_documentcompliance')] + array_combine($names, $names);
        $mform->addElement('select', 'documentname', $label, $options);
        $mform->addRule('documentname', null, 'required', null, 'client');
    }

    /**
     * Add the issue and expiration dates, limiting the expiration date to the validity period.
     * Without a validity period, the document can be marked as never expiring instead.
     *
     * @param stdClass $item Document set item, which sets the validity period.
     */
    private function add_date_elements(stdClass $item): void {
        $mform = $this->_form;
        $mform->addElement('date_selector', 'issuedate', get_string('issuedate', 'mod_documentcompliance'));

        $validity = validity::describe($item);
        $options = [];
        $latest = null;
        if ($validity !== '') {
            // No credential issued up to today can expire after today + the validity period, so the year list stops there.
            $today = \core\di::get(\core\clock::class)->time();
            $latest = validity::max_expiration($item, $today);
            $options['stopyear'] = max(validity::year_of($latest), validity::year_of($today));
        }
        $mform->addElement('date_selector', 'expirationdate', get_string('expirationdate', 'mod_documentcompliance'), $options);

        if ($latest !== null) {
            // New documents default to the full validity period from today (the default issue date).
            $mform->setDefault('expirationdate', $latest);
            $mform->addElement(
                'static',
                'validitynote',
                '',
                html_writer::span(get_string('validitynote', 'mod_documentcompliance', $validity), 'text-muted')
            );
            $this->get_page()->requires->js_call_amd(
                'mod_documentcompliance/expiryclamp',
                'init',
                [(int) $item->validityperiod, (string) $item->validityunit]
            );
        } else {
            $mform->addElement('advcheckbox', 'noexpirationdate', '', get_string('noexpirationdate', 'mod_documentcompliance'));
            $mform->hideIf('expirationdate', 'noexpirationdate', 'checked');
        }
    }

    /**
     * Load the in-browser date detection for uploaded certificates.
     *
     * @param stdClass $item Document set item, which sets the validity period.
     */
    private function add_autodetect_js(stdClass $item): void {
        $version = get_config('mod_documentcompliance', 'version');
        $url = fn(string $path) => (new moodle_url('/mod/documentcompliance/' . $path))->out(false);
        $versioned = fn(string $path) => (new moodle_url('/mod/documentcompliance/' . $path, ['v' => $version]))->out(false);
        $period = (int) ($item->validityperiod ?? 0);
        $this->get_page()->requires->js_call_amd('mod_documentcompliance/autodetect', 'init', [[
            ...pdfjs::urls(),
            'tesseractUrl' => $versioned('thirdparty/tesseract/tesseract.esm.min.js'),
            'tesseractWorkerUrl' => $versioned('thirdparty/tesseract/worker.min.js'),
            // Tesseract appends file names to these two, so they cannot carry a query string.
            'tesseractCorePath' => $url('thirdparty/tesseract/core'),
            'tesseractLangPath' => $url('thirdparty/tesseract/lang'),
            'dayFirst' => get_config('mod_documentcompliance', 'autodetectdateorder') === 'dmy',
            'validity' => $period > 0 ? ['period' => $period, 'unit' => (string) $item->validityunit] : null,
            'locale' => str_replace('_', '-', current_language()),
        ]]);
    }

    /**
     * The page the form is on, for loading its JavaScript.
     *
     * @return \moodle_page
     */
    private function get_page(): \moodle_page {
        global $PAGE;
        return $PAGE;
    }
}
