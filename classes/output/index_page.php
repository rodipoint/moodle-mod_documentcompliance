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
 * The list of this module's activities in a course.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use cm_info;
use moodle_url;
use renderer_base;

/**
 * Lists the activities the viewer can see, with a report link where they may view it.
 *
 * @package    mod_documentcompliance
 */
class index_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param cm_info[] $cms The course's activities of this module.
     */
    public function __construct(
        /** @var cm_info[] The course's activities of this module. */
        private readonly array $cms,
    ) {
    }

    /**
     * Data for the index_page template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $rows = [];
        foreach ($this->cms as $cm) {
            if (!$cm->uservisible) {
                continue;
            }
            $canreport = has_capability('mod/documentcompliance:viewreport', $cm->context);
            $rows[] = [
                'name' => $cm->get_formatted_name(),
                'url' => $cm->url->out(false),
                'reporturl' => $canreport
                    ? (new moodle_url('/mod/documentcompliance/report.php', ['id' => $cm->id]))->out(false) : null,
            ];
        }
        return ['rows' => $rows, 'hasrows' => !empty($rows)];
    }
}
