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
 * Global settings for the Document Compliance module.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    // Moodle automatically creates the settings page for activity modules.
    // We just add our settings to the existing $settings object.

    // Configuration defaults.
    $settings->add(new admin_setting_heading(
        'documentcompliance_config_defaults',
        get_string('configurationsettings', 'mod_documentcompliance'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'mod_documentcompliance/validityperiod',
        get_string('validityperiod', 'mod_documentcompliance'),
        get_string('validityperiod_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        0,
        PARAM_INT,
        4
    ));

    $settings->add(new admin_setting_configselect(
        'mod_documentcompliance/validityunit',
        get_string('validityunit', 'mod_documentcompliance'),
        get_string('defaultsettingdesc', 'mod_documentcompliance'),
        'years',
        [
            'days' => get_string('validityunit_days', 'mod_documentcompliance'),
            'months' => get_string('validityunit_months', 'mod_documentcompliance'),
            'years' => get_string('validityunit_years', 'mod_documentcompliance'),
        ]
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/autodetectdates',
        get_string('autodetectdates', 'mod_documentcompliance'),
        get_string('autodetectdates_desc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configselect(
        'mod_documentcompliance/autodetectdateorder',
        get_string('autodetectdateorder', 'mod_documentcompliance'),
        get_string('autodetectdateorder_desc', 'mod_documentcompliance'),
        'mdy',
        [
            'mdy' => get_string('autodetectdateorder_mdy', 'mod_documentcompliance'),
            'dmy' => get_string('autodetectdateorder_dmy', 'mod_documentcompliance'),
        ]
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/dashboardinmenu',
        get_string('dashboardinmenu', 'mod_documentcompliance'),
        get_string('dashboardinmenu_desc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/requiresignoff',
        get_string('requiresignoff', 'mod_documentcompliance'),
        get_string('requiresignoff_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configtextarea(
        'mod_documentcompliance/signoffverbiage',
        get_string('signoffverbiage', 'mod_documentcompliance'),
        get_string('signoffverbiage_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('signoffverbiage_default', 'mod_documentcompliance'),
        PARAM_RAW,
        60,
        5
    ));

    // Notification defaults.
    $settings->add(new admin_setting_heading(
        'documentcompliance_notification_defaults',
        get_string('notificationsettings', 'mod_documentcompliance'),
        ''
    ));

    // Message token guide as styled text below the Notification Defaults header.
    $settings->add(new admin_setting_heading(
        'mod_documentcompliance/tokenguide',
        get_string('messagetokenguide', 'mod_documentcompliance'),
        get_string('messagetokenguide_desc', 'mod_documentcompliance')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/notifyexpiry',
        get_string('notifyexpiry', 'mod_documentcompliance'),
        get_string('notifyexpiry_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configduration(
        'mod_documentcompliance/notifyexpirytime',
        get_string('notifyexpirytime', 'mod_documentcompliance'),
        get_string('notifyexpirytime_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        \mod_documentcompliance\local\defaults::EXPIRY_WARNING,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'mod_documentcompliance/notifyexpirysubject',
        get_string('notifyexpirysubject', 'mod_documentcompliance'),
        get_string('notifyexpirysubject_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyexpirysubject', 'mod_documentcompliance'),
        PARAM_TEXT,
        80
    ));

    $settings->add(new admin_setting_configtextarea(
        'mod_documentcompliance/notifyexpirymsg',
        get_string('notifyexpirymsg', 'mod_documentcompliance'),
        get_string('notifyexpirymsg_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyexpirymsg', 'mod_documentcompliance'),
        PARAM_RAW,
        80,
        10
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/notifyexpired',
        get_string('notifyexpired', 'mod_documentcompliance'),
        get_string('notifyexpired_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'mod_documentcompliance/notifyexpiredsubject',
        get_string('notifyexpiredsubject', 'mod_documentcompliance'),
        get_string('notifyexpiredsubject_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyexpiredsubject', 'mod_documentcompliance'),
        PARAM_TEXT,
        80
    ));

    $settings->add(new admin_setting_configtextarea(
        'mod_documentcompliance/notifyexpiredmsg',
        get_string('notifyexpiredmsg', 'mod_documentcompliance'),
        get_string('notifyexpiredmsg_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyexpiredmsg', 'mod_documentcompliance'),
        PARAM_RAW,
        80,
        10
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/notifysubmission',
        get_string('notifysubmission', 'mod_documentcompliance'),
        get_string('notifysubmission_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'mod_documentcompliance/notifysubmissionsubject',
        get_string('notifysubmissionsubject', 'mod_documentcompliance'),
        get_string('notifysubmissionsubject_help', 'mod_documentcompliance') . ' '
            . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifysubmissionsubject', 'mod_documentcompliance'),
        PARAM_TEXT,
        80
    ));

    $settings->add(new admin_setting_configtextarea(
        'mod_documentcompliance/notifysubmissionmsg',
        get_string('notifysubmissionmsg', 'mod_documentcompliance'),
        get_string('notifysubmissionmsg_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifysubmissionmsg', 'mod_documentcompliance'),
        PARAM_RAW,
        80,
        10
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_documentcompliance/notifyrejection',
        get_string('notifyrejection', 'mod_documentcompliance'),
        get_string('notifyrejection_help', 'mod_documentcompliance') . ' ' .
            get_string('defaultsettingdesc', 'mod_documentcompliance'),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'mod_documentcompliance/notifyapprovedsubject',
        get_string('notifyapprovedsubject', 'mod_documentcompliance'),
        get_string('notifyapprovedsubject_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyapprovedsubject', 'mod_documentcompliance'),
        PARAM_TEXT,
        80
    ));

    $settings->add(new admin_setting_configtextarea(
        'mod_documentcompliance/notifyapprovedmsg',
        get_string('notifyapprovedmsg', 'mod_documentcompliance'),
        get_string('notifyapprovedmsg_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyapprovedmsg', 'mod_documentcompliance'),
        PARAM_RAW,
        80,
        10
    ));

    $settings->add(new admin_setting_configtext(
        'mod_documentcompliance/notifyrejectedsubject',
        get_string('notifyrejectedsubject', 'mod_documentcompliance'),
        get_string('notifyrejectedsubject_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyrejectedsubject', 'mod_documentcompliance'),
        PARAM_TEXT,
        80
    ));

    $settings->add(new admin_setting_configtextarea(
        'mod_documentcompliance/notifyrejectedmsg',
        get_string('notifyrejectedmsg', 'mod_documentcompliance'),
        get_string('notifyrejectedmsg_help', 'mod_documentcompliance')
            . ' ' . get_string('defaultsettingdesc', 'mod_documentcompliance'),
        get_string('default_notifyrejectedmsg', 'mod_documentcompliance'),
        PARAM_RAW,
        80,
        10
    ));
}
