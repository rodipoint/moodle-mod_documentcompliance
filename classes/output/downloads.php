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
 * Downloads offered under a list of documents.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use mod_documentcompliance\local\compliance_report;
use moodle_url;
use renderer_base;

/**
 * The downloads section: the list in a spreadsheet or other data format, the PDF report, and the uploaded files.
 *
 * Moodle's own PDF data format is left out of the list's formats, so that there is only one PDF to choose.
 *
 * @package    mod_documentcompliance
 */
class downloads implements \renderable, \templatable {
    /** @var string Data format the PDF report takes the place of. */
    private const REPLACED_FORMAT = 'pdf';

    /**
     * Constructor.
     *
     * @param moodle_url $url The page with its filter, which the downloads keep.
     * @param moodle_url|null $filesurl Where to post the request for the uploaded files (the page must handle
     *     the POST action 'export'), or null not to offer them.
     */
    public function __construct(
        /** @var moodle_url The page with its filter. */
        private readonly moodle_url $url,
        /** @var moodle_url|null Where to post the request for the uploaded files, or null not to offer them. */
        private readonly ?moodle_url $filesurl = null,
    ) {
    }

    /**
     * Data for the downloads template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $hidden = [];
        foreach ($this->url->params() as $name => $value) {
            $hidden[] = ['name' => $name, 'value' => $value];
        }
        return [
            'action' => $this->url->out_omit_querystring(),
            'hidden' => $hidden,
            'formats' => self::formats(),
            'groupings' => [
                ['value' => compliance_report::BY_STUDENT, 'label' => get_string('pdfbystudent', 'mod_documentcompliance')],
                ['value' => compliance_report::BY_COURSE, 'label' => get_string('pdfbycourse', 'mod_documentcompliance')],
            ],
            'hasfiles' => $this->filesurl !== null,
            'filesurl' => $this->filesurl?->out(false),
            'sesskey' => sesskey(),
            'uniqid' => \html_writer::random_id('documentcompliance-downloads'),
        ];
    }

    /**
     * The site's data formats, in the order the administrator set.
     *
     * @return array[] Each with value and label.
     */
    private static function formats(): array {
        $formats = [];
        foreach (\core\plugin_manager::instance()->get_plugins_of_type('dataformat') as $format) {
            if ($format->is_enabled() && $format->name !== self::REPLACED_FORMAT) {
                $formats[] = ['value' => $format->name, 'label' => get_string('dataformat', $format->component)];
            }
        }
        return $formats;
    }
}
