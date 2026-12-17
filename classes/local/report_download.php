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
 * A filtered report as a PDF or data file.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\local;

use stdClass;

/**
 * Turns what a filter finds into a PDF, or rows for one of Moodle's data formats. Both say which filter was used.
 *
 * @package    mod_documentcompliance
 */
class report_download {
    /** @var string Download that is the PDF report rather than a data format. */
    public const PDF = 'pdf';

    /** @var string Data format read by programs, where lines about the filter would look like documents. */
    private const DATA_ONLY_FORMAT = 'json';

    /**
     * Constructor.
     *
     * @param compliance_report $report Report over the activities.
     * @param stdClass[] $activities Activities keyed by id.
     * @param stdClass[] $documents Submitted documents found.
     * @param stdClass[] $missing Documents not submitted found, from {@see compliance_report::missing()}.
     * @param string[] $filterlines The filter in words, from {@see dashboard_filter::describe()}.
     */
    public function __construct(
        /** @var compliance_report Report over the activities. */
        private readonly compliance_report $report,
        /** @var stdClass[] Activities keyed by id. */
        private readonly array $activities,
        /** @var stdClass[] Submitted documents found. */
        private readonly array $documents,
        /** @var stdClass[] Documents not submitted found. */
        private readonly array $missing,
        /** @var string[] The filter in words. */
        private readonly array $filterlines,
    ) {
    }

    /**
     * The PDF report, with the filter on its cover.
     *
     * @param string $groupby compliance_report::BY_STUDENT or BY_COURSE.
     * @param bool $withimages Whether to show the documents.
     * @param string $runby Name of the person running it.
     * @param int $now When it is run.
     * @return \pdf
     */
    public function pdf(string $groupby, bool $withimages, string $runby, int $now): \pdf {
        $coverlines = [
            ...$this->filterlines,
            get_string('reportrunby', 'mod_documentcompliance', $runby),
            get_string('reportrunon', 'mod_documentcompliance', userdate($now)),
        ];
        $groups = $this->report->groups($this->documents, $this->missing, $groupby);
        return (new report_pdf($groupby, $withimages))->build($groups, $coverlines);
    }

    /**
     * Rows for a data format. The filter goes under the documents, so the headings stay in the first row.
     *
     * @param string $format Data format name.
     * @return array[] Rows of column key => text.
     */
    public function rows(string $format): array {
        $rows = [
            ...report::rows_for($this->documents, $this->activities),
            ...array_column($this->missing, 'cells'),
        ];
        if ($format !== self::DATA_ONLY_FORMAT) {
            $blank = array_fill_keys(array_keys(report::columns()), '');
            foreach (['', ...$this->filterlines] as $line) {
                $rows[] = [array_key_first($blank) => $line] + $blank;
            }
        }
        return $format === 'csv' ? array_map([report::class, 'csv_safe'], $rows) : $rows;
    }

    /**
     * Send the download to the browser.
     *
     * The response is complete afterwards: the calling page must stop rather than print anything more.
     *
     * @param string $format PDF or a data format name.
     * @param string $filename File name without extension.
     * @param string $groupby How to group the PDF.
     * @param bool $withimages Whether the PDF shows the documents.
     */
    public function send(string $format, string $filename, string $groupby, bool $withimages): void {
        global $USER;
        // Drawing many documents takes a while; don't block the user's other pages meanwhile.
        \core_php_time_limit::raise();
        raise_memory_limit(MEMORY_HUGE);
        \core\session\manager::write_close();
        if ($format === self::PDF) {
            $now = \core\di::get(\core\clock::class)->time();
            $this->pdf($groupby, $withimages, fullname($USER), $now)->Output($filename . '.pdf', 'D');
        } else {
            \core\dataformat::download_data($filename, $format, report::columns(), $this->rows($format));
        }
    }
}
