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
 * The activity settings form for the Document Compliance module.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once(__DIR__ . '/lib.php');

use mod_documentcompliance\completion\custom_completion;
use mod_documentcompliance\local\defaults;
use mod_documentcompliance\local\document_set;
use mod_documentcompliance\local\set_form_data;
use mod_documentcompliance\local\validity;

/**
 * Document Compliance activity settings form.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_documentcompliance_mod_form extends moodleform_mod {
    /**
     * Defines forms elements
     */
    public function definition() {
        $mform = $this->_form;
        $config = get_config('mod_documentcompliance');

        // General section.
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name', 'mod_documentcompliance'));
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->setType('name', PARAM_TEXT);

        // Add standard intro and introformat elements that most modules will use.
        $this->standard_intro_elements();

        // Set showdescription to checked by default.
        $mform->setDefault('showdescription', 1);

        // Configuration section.
        $mform->addElement('header', 'configurationsettings', get_string('configurationsettings', 'mod_documentcompliance'));

        $this->add_item_elements($config);

        // Signoff requirement.
        $mform->addElement('advcheckbox', 'requiresignoff', get_string('requiresignoff', 'mod_documentcompliance'));
        $mform->addHelpButton('requiresignoff', 'requiresignoff', 'mod_documentcompliance');
        $mform->setDefault('requiresignoff', isset($config->requiresignoff) ? $config->requiresignoff : 0);

        // Signoff verbiage shown only when students self-sign (i.e. no teacher signoff required).
        $mform->addElement('textarea', 'signoffverbiage', get_string('signoffverbiage', 'mod_documentcompliance'));
        $mform->addHelpButton('signoffverbiage', 'signoffverbiage', 'mod_documentcompliance');
        $mform->setType('signoffverbiage', PARAM_RAW_TRIMMED);
        $mform->setDefault('signoffverbiage', isset($config->signoffverbiage) ? $config->signoffverbiage : '');
        $mform->hideIf('signoffverbiage', 'requiresignoff', 'checked');

        // Notification section.
        $mform->addElement('header', 'notificationsettings', get_string('notificationsettings', 'mod_documentcompliance'));
        // Add a comprehensive message token guide below the header, styled like a setting value.
        $mform->addElement(
            'static',
            'messagetokenguide',
            get_string('messagetokenguide', 'mod_documentcompliance'),
            get_string('messagetokenguide_desc', 'mod_documentcompliance')
        );

        // Expiring notifications.
        $mform->addElement('advcheckbox', 'notifyexpiry', get_string('notifyexpiry', 'mod_documentcompliance'));
        $mform->addHelpButton('notifyexpiry', 'notifyexpiry', 'mod_documentcompliance');
        $mform->setDefault('notifyexpiry', $config->notifyexpiry ?? 1);
        $this->add_message_fields($config, 'notifyexpiry', 'notifyexpiry');

        // Length of the warning period. It also decides when documents show as expiring, so it applies without messages too.
        $mform->addElement('duration', 'notifyexpirytime', get_string('notifyexpirytime', 'mod_documentcompliance'));
        $mform->addHelpButton('notifyexpirytime', 'notifyexpirytime', 'mod_documentcompliance');
        $mform->setDefault('notifyexpirytime', $config->notifyexpirytime ?? defaults::EXPIRY_WARNING);

        // Expired notifications.
        $mform->addElement('advcheckbox', 'notifyexpired', get_string('notifyexpired', 'mod_documentcompliance'));
        $mform->addHelpButton('notifyexpired', 'notifyexpired', 'mod_documentcompliance');
        $mform->setDefault('notifyexpired', $config->notifyexpired ?? 1);
        $this->add_message_fields($config, 'notifyexpired', 'notifyexpired');

        // Submission notifications.
        $mform->addElement('advcheckbox', 'notifysubmission', get_string('notifysubmission', 'mod_documentcompliance'));
        $mform->addHelpButton('notifysubmission', 'notifysubmission', 'mod_documentcompliance');
        $mform->setDefault('notifysubmission', $config->notifysubmission ?? 1);
        $this->add_message_fields($config, 'notifysubmission', 'notifysubmission');

        // Decision notifications: one switch covers both the approval and the rejection message.
        $mform->addElement('advcheckbox', 'notifyrejection', get_string('notifyrejection', 'mod_documentcompliance'));
        $mform->addHelpButton('notifyrejection', 'notifyrejection', 'mod_documentcompliance');
        $mform->setDefault('notifyrejection', $config->notifyrejection ?? 1);
        $this->add_message_fields($config, 'notifyapproved', 'notifyrejection');
        $this->add_message_fields($config, 'notifyrejected', 'notifyrejection');

        $this->add_course_reset_elements();

        // Standard buttons.
        $this->standard_coursemodule_elements();

        // Add action buttons to ensure form can be submitted.
        $this->add_action_buttons();
    }

    /**
     * Add the course completion section: whether an expiring document resets the student's course, and when.
     */
    private function add_course_reset_elements(): void {
        $mform = $this->_form;

        $mform->addElement('header', 'completionsettings', get_string('completionsettings', 'mod_documentcompliance'));

        // Reset the course when a needed document expires.
        $mform->addElement('advcheckbox', 'coursecompleterenew', get_string('coursecompleterenew', 'mod_documentcompliance'));
        $mform->addHelpButton('coursecompleterenew', 'coursecompleterenew', 'mod_documentcompliance');
        $mform->setDefault('coursecompleterenew', 1);
        // Left off, the reset happens on the expiration date; on, that long before it, so the student is
        // re-registered while their document is still valid.
        $mform->addElement(
            'duration',
            'coursecompleterenewtime',
            get_string('coursecompleterenewtime', 'mod_documentcompliance'),
            ['optional' => true, 'defaultunit' => DAYSECS]
        );
        $mform->addHelpButton('coursecompleterenewtime', 'coursecompleterenewtime', 'mod_documentcompliance');
        $mform->hideIf('coursecompleterenewtime', 'coursecompleterenew', 'notchecked');
        $mform->addElement(
            'static',
            'coursecompleterenewnote',
            '',
            get_string('coursecompleterenew_note', 'mod_documentcompliance')
        );
    }

    /** @var int Item rows added by the "add another document" button. */
    private const ITEMS_ADDED_PER_CLICK = 1;

    /**
     * Add the "Documents in this set" rows: one per item, each with its own name, rules and validity period.
     *
     * A row left with a blank name is removed from the set when saved.
     *
     * @param \stdClass $config Plugin settings, giving the defaults for new rows.
     */
    private function add_item_elements(\stdClass $config): void {
        $mform = $this->_form;
        $mform->addElement('static', 'itemsintro', '', get_string('itemsintro', 'mod_documentcompliance'));

        $unitoptions = [];
        foreach (validity::units() as $unit) {
            $unitoptions[$unit] = get_string('validityunit_' . $unit, 'mod_documentcompliance');
        }
        $elements = [
            $mform->createElement('hidden', 'itemid', 0),
            $mform->createElement('text', 'itemname', get_string('itemname', 'mod_documentcompliance'), ['size' => 50]),
            $mform->createElement('advcheckbox', 'itemrequired', get_string('itemrequired', 'mod_documentcompliance')),
            $mform->createElement(
                'advcheckbox',
                'itemdocumentidrequired',
                get_string('documentidrequired', 'mod_documentcompliance')
            ),
            $mform->createElement('group', 'itemvaliditygroup', get_string('validityperiod', 'mod_documentcompliance'), [
                $mform->createElement(
                    'text',
                    'itemvalidityperiod',
                    get_string('validityperiod', 'mod_documentcompliance'),
                    ['size' => 4]
                ),
                $mform->createElement(
                    'select',
                    'itemvalidityunit',
                    get_string('validityunit', 'mod_documentcompliance'),
                    $unitoptions
                ),
            ], ' ', false),
            $mform->createElement(
                'textarea',
                'itemacceptednames',
                get_string('itemacceptednames', 'mod_documentcompliance'),
                ['rows' => 3, 'cols' => 50]
            ),
        ];
        $options = [
            'itemid' => ['type' => PARAM_INT],
            'itemname' => ['type' => PARAM_TEXT, 'helpbutton' => ['itemname', 'mod_documentcompliance']],
            'itemrequired' => ['default' => 1, 'helpbutton' => ['itemrequired', 'mod_documentcompliance']],
            'itemdocumentidrequired' => ['default' => 0, 'helpbutton' => ['documentidrequired', 'mod_documentcompliance']],
            'itemvaliditygroup' => ['helpbutton' => ['validityperiod', 'mod_documentcompliance']],
            'itemvalidityperiod' => ['type' => PARAM_INT, 'default' => (int) ($config->validityperiod ?? 0)],
            'itemvalidityunit' => ['default' => $config->validityunit ?? validity::DEFAULT_UNIT],
            'itemacceptednames' => [
                'type' => PARAM_TEXT,
                'advanced' => true,
                'helpbutton' => ['itemacceptednames', 'mod_documentcompliance'],
            ],
        ];
        $existing = $this->_instance ? count(document_set::for_activity((int) $this->_instance)->items()) : 0;
        $this->repeat_elements(
            $elements,
            max(1, $existing),
            $options,
            'itemrepeats',
            'itemadd',
            self::ITEMS_ADDED_PER_CLICK,
            get_string('additem', 'mod_documentcompliance'),
            true
        );
    }

    /**
     * Check the document set rows: at least one document, whole-number validity periods,
     * and no removing a document that students have already uploaded.
     *
     * @param array $data Submitted values.
     * @return array Field name => error message.
     */
    private function validate_items(array $data): array {
        $errors = [];
        $items = set_form_data::to_items($data) ?? [];
        if (!$items) {
            $errors['itemname[0]'] = get_string('itemsrequired', 'mod_documentcompliance');
        }
        foreach ($items as $row => $item) {
            if ((int) $item->validityperiod < 0 || !in_array($item->validityunit, validity::units(), true)) {
                $errors['itemvaliditygroup[' . $row . ']'] = get_string('invalidvalidityperiod', 'mod_documentcompliance');
            }
        }
        return $errors + ($this->_instance ? $this->validate_removed_items($data, $items) : []);
    }

    /**
     * Refuse to remove a document from the set once students have uploaded it.
     *
     * @param array $data Submitted values, with itemid, the saved id of each row (0 for a new row).
     * @param \stdClass[] $items The rows that are kept.
     * @return array Field name => error message.
     */
    private function validate_removed_items(array $data, array $items): array {
        $errors = [];
        $set = document_set::for_activity((int) $this->_instance);
        $kept = array_map(fn(\stdClass $item): int => (int) $item->id, $items);
        foreach (($data['itemid'] ?? []) as $row => $itemid) {
            $itemid = (int) $itemid;
            if ($itemid && !in_array($itemid, $kept, true) && $set->has_documents($itemid)) {
                $name = s($set->get($itemid)->name);
                $errors['itemname[' . $row . ']'] = get_string('itemhasdocuments', 'mod_documentcompliance', $name);
            }
        }
        return $errors;
    }

    /**
     * Add the subject and body fields of one notification message, hidden while its switch is off.
     *
     * Field names are $prefix . 'subject' and $prefix . 'msg'; their defaults come from the site settings,
     * falling back to the default_* language strings.
     *
     * @param \stdClass $config Plugin settings.
     * @param string $prefix Field name prefix, e.g. 'notifyexpiry'.
     * @param string $toggle Checkbox that turns this notification on.
     */
    private function add_message_fields(\stdClass $config, string $prefix, string $toggle): void {
        $mform = $this->_form;

        $subject = $prefix . 'subject';
        $mform->addElement('text', $subject, get_string($subject, 'mod_documentcompliance'), ['size' => 80]);
        $mform->addHelpButton($subject, $subject, 'mod_documentcompliance');
        $mform->setType($subject, PARAM_TEXT);
        $mform->setDefault($subject, self::config_default($config, $subject));
        $mform->hideIf($subject, $toggle, 'notchecked');

        $body = $prefix . 'msg';
        $mform->addElement('textarea', $body, get_string($body, 'mod_documentcompliance'), ['rows' => 10, 'cols' => 80]);
        $mform->addHelpButton($body, $body, 'mod_documentcompliance');
        $mform->setType($body, PARAM_RAW);
        $mform->setDefault($body, self::config_default($config, $body));
        $mform->hideIf($body, $toggle, 'notchecked');
    }

    /**
     * The site setting for a text field, or its default_* language string when the setting is empty.
     *
     * @param \stdClass $config Plugin settings.
     * @param string $name Setting name.
     * @return string
     */
    private static function config_default(\stdClass $config, string $name): string {
        return !empty($config->$name) ? $config->$name : get_string('default_' . $name, 'mod_documentcompliance');
    }

    /**
     * Check the activity settings.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Field name => error message.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        // Validate time before expiry is a non-negative value (allow 0 for no lead time).
        if (($data['notifyexpirytime'] ?? 0) < 0) {
            $errors['notifyexpirytime'] = get_string('invalidnumber', 'mod_documentcompliance');
        }
        if (($data['coursecompleterenewtime'] ?? 0) < 0) {
            $errors['coursecompleterenewtime'] = get_string('invalidnumber', 'mod_documentcompliance');
        }

        $errors += $this->validate_items($data);

        return $errors;
    }

    /**
     * Add the "complete on approval" completion rule.
     *
     * @return string[] Names of the added elements.
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $name = custom_completion::RULE . $this->get_suffix();
        $mform->addElement('advcheckbox', $name, get_string('completiononapproval', 'mod_documentcompliance'));
        $mform->addHelpButton($name, 'completiononapproval', 'mod_documentcompliance');
        $mform->setDefault($name, 1);
        return [$name];
    }

    /**
     * Whether the completion rule is turned on in the submitted data.
     *
     * @param array $data Submitted values.
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        return !empty($data[custom_completion::RULE . $this->get_suffix()]);
    }

    /**
     * Load the document set rows.
     *
     * @param array $defaultvalues Form values, changed in place.
     */
    public function data_preprocessing(&$defaultvalues): void {
        parent::data_preprocessing($defaultvalues);
        if ($this->_instance) {
            $defaultvalues += set_form_data::from_items(document_set::for_activity((int) $this->_instance)->items());
        }
    }
}
