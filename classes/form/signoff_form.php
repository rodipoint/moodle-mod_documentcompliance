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
 * Form for a reviewer's approve/reject decision.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Approve or reject a document, with a comment for its owner.
 *
 * Custom data: documentid (int).
 *
 * @package    mod_documentcompliance
 */
class signoff_form extends \moodleform {
    /** @var int Value of the decision field meaning "approve". */
    public const APPROVE = 1;

    /** @var int Value of the decision field meaning "reject". */
    public const REJECT = 0;

    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', $this->_customdata['documentid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'decide');
        $mform->setType('action', PARAM_ALPHA);

        $options = [
            self::APPROVE => get_string('approve', 'mod_documentcompliance'),
            self::REJECT => get_string('reject', 'mod_documentcompliance'),
        ];
        $mform->addElement('select', 'signoffdecision', get_string('decision', 'mod_documentcompliance'), $options);
        $mform->setDefault('signoffdecision', self::APPROVE);

        $mform->addElement(
            'textarea',
            'signoffcomment',
            get_string('comment', 'mod_documentcompliance'),
            ['rows' => 4, 'cols' => 60]
        );
        $mform->setType('signoffcomment', PARAM_TEXT);
        $mform->addHelpButton('signoffcomment', 'signoffcomment', 'mod_documentcompliance');

        $this->add_action_buttons(true, get_string('submitdecision', 'mod_documentcompliance'));
    }

    /**
     * A rejection needs a reason, so the owner knows what to fix.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Field name => error message.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ((int) $data['signoffdecision'] === self::REJECT && trim((string) $data['signoffcomment']) === '') {
            $errors['signoffcomment'] = get_string('rejectionreasonrequired', 'mod_documentcompliance');
        }
        return $errors;
    }
}
