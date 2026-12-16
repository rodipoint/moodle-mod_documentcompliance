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
 * Form for a reviewer to correct a document's details.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Correct a document's name, identity number and dates without changing its status.
 *
 * Custom data: documentid (int).
 *
 * @package    mod_documentcompliance
 */
class correction_form extends \moodleform {
    /** @var int Longest value the database accepts for the name and identity number. */
    private const MAX_LENGTH = 255;

    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', $this->_customdata['documentid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'correct');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('text', 'documentname', get_string('documentname', 'mod_documentcompliance'), ['size' => 60]);
        $mform->setType('documentname', PARAM_TEXT);
        $mform->addRule('documentname', null, 'required', null, 'client');
        $mform->addRule(
            'documentname',
            get_string('maximumchars', '', self::MAX_LENGTH),
            'maxlength',
            self::MAX_LENGTH,
            'client'
        );

        $mform->addElement('text', 'documentid', get_string('documentid', 'mod_documentcompliance'), ['size' => 40]);
        $mform->setType('documentid', PARAM_TEXT);
        $mform->addRule(
            'documentid',
            get_string('maximumchars', '', self::MAX_LENGTH),
            'maxlength',
            self::MAX_LENGTH,
            'client'
        );

        $mform->addElement('date_selector', 'issuedate', get_string('issuedate', 'mod_documentcompliance'), ['optional' => true]);
        $mform->addElement(
            'date_selector',
            'expirationdate',
            get_string('expirationdate', 'mod_documentcompliance'),
            ['optional' => true]
        );

        $this->add_action_buttons(false, get_string('savecorrections', 'mod_documentcompliance'));
    }

    /**
     * Check the values.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Field name => error message.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim((string) $data['documentname']) === '') {
            $errors['documentname'] = get_string('required');
        }
        if (!empty($data['issuedate']) && !empty($data['expirationdate']) && $data['issuedate'] > $data['expirationdate']) {
            $errors['expirationdate'] = get_string('expirationbeforeissue', 'mod_documentcompliance');
        }
        return $errors;
    }
}
