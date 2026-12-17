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
 * One document: its file, details and sign-off.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_documentcompliance\output;

use context_module;
use mod_documentcompliance\local\document_manager;
use mod_documentcompliance\local\document_state;
use mod_documentcompliance\local\status;
use moodle_url;
use renderer_base;
use stdClass;

/**
 * The document page. The page script adds the forms and links the viewer may use.
 *
 * @package    mod_documentcompliance
 */
class document_page implements \renderable, \templatable {
    /** @var string|null Rendered correction form, for reviewers. */
    private ?string $correctionform = null;

    /** @var string|null Rendered decision form, for reviewers. */
    private ?string $decisionform = null;

    /** @var moodle_url|null Delete link, when the viewer may delete. */
    private ?moodle_url $deleteurl = null;

    /** @var string|null Name of the set item the document is for. */
    private ?string $requirement = null;

    /**
     * Constructor.
     *
     * @param stdClass $document Document record.
     * @param context_module $context Activity context.
     * @param stdClass $owner The document's owner.
     * @param bool $showowner Whether to show the owner's name (the viewer isn't the owner).
     * @param moodle_url $backurl Link back to the activity.
     */
    public function __construct(
        /** @var stdClass Document record. */
        private readonly stdClass $document,
        /** @var context_module Activity context. */
        private readonly context_module $context,
        /** @var stdClass The document's owner. */
        private readonly stdClass $owner,
        /** @var bool Whether to show the owner's name. */
        private readonly bool $showowner,
        /** @var moodle_url Link back to the activity. */
        private readonly moodle_url $backurl,
    ) {
    }

    /**
     * Show the correction form.
     *
     * @param string $html Rendered form.
     * @return self
     */
    public function with_correction_form(string $html): self {
        $this->correctionform = $html;
        return $this;
    }

    /**
     * Show the decision form.
     *
     * @param string $html Rendered form.
     * @return self
     */
    public function with_decision_form(string $html): self {
        $this->decisionform = $html;
        return $this;
    }

    /**
     * Show which set item the document is for.
     *
     * @param string $name Set item name.
     * @return self
     */
    public function with_requirement(string $name): self {
        $this->requirement = $name;
        return $this;
    }

    /**
     * Show the delete link.
     *
     * @param moodle_url $url Delete page.
     * @return self
     */
    public function with_delete_link(moodle_url $url): self {
        $this->deleteurl = $url;
        return $this;
    }

    /**
     * Data for the document_page template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'files' => $this->files(),
            'details' => $this->details(),
            'correctionform' => $this->correctionform,
            'decision' => $this->decision(),
            'pending' => $this->document->status === status::PENDING_APPROVAL,
            'decisionform' => $this->decisionform,
            'decisionhint' => $this->decisionform ? $this->decision_hint() : null,
            'deleteurl' => $this->deleteurl?->out(false),
            'backurl' => $this->backurl->out(false),
        ];
    }

    /**
     * The document's uploaded files, with how to show each.
     *
     * @return array[] Each with url, downloadurl, filename, isimage, ispdf and canopen.
     */
    private function files(): array {
        $files = get_file_storage()->get_area_files(
            $this->context->id,
            'mod_documentcompliance',
            document_manager::FILEAREA,
            $this->document->id,
            'sortorder, filename',
            false
        );
        $result = [];
        foreach ($files as $file) {
            $mimetype = $file->get_mimetype();
            $isimage = str_starts_with($mimetype, 'image/');
            $ispdf = $mimetype === 'application/pdf';
            $result[] = [
                'url' => self::file_url($file, false),
                'downloadurl' => self::file_url($file, true),
                'filename' => $file->get_filename(),
                'isimage' => $isimage,
                'ispdf' => $ispdf,
                'canopen' => $isimage || $ispdf,
            ];
        }
        return $result;
    }

    /**
     * Link to an uploaded file.
     *
     * @param \stored_file $file File.
     * @param bool $download Whether the browser should save the file rather than show it.
     * @return string
     */
    public static function file_url(\stored_file $file, bool $download): string {
        return moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename(),
            $download
        )->out(false);
    }

    /**
     * The document's details as label/value rows.
     *
     * @return array[] Each with label and value.
     */
    private function details(): array {
        $dateformat = get_string('strftimedate', 'langconfig');
        $rows = [
            ['label' => get_string('documentuniqueref', 'mod_documentcompliance'), 'value' => $this->document->uniqueid],
        ];
        if ($this->showowner) {
            $rows[] = ['label' => get_string('student', 'mod_documentcompliance'), 'value' => fullname($this->owner)];
        }
        if ($this->requirement !== null) {
            $rows[] = ['label' => get_string('requirement', 'mod_documentcompliance'), 'value' => $this->requirement];
        }
        return array_merge($rows, [
            ['label' => get_string('documentname', 'mod_documentcompliance'), 'value' => $this->document->documentname],
            ['label' => get_string('documentid', 'mod_documentcompliance'), 'value' => $this->document->documentid ?: '-'],
            ['label' => get_string('issuedate', 'mod_documentcompliance'),
                'value' => $this->document->issuedate ? userdate($this->document->issuedate, $dateformat) : '-'],
            ['label' => get_string('expirationdate', 'mod_documentcompliance'),
                'value' => $this->document->expirationdate ? userdate($this->document->expirationdate, $dateformat) : '-'],
            ['label' => get_string('status', 'mod_documentcompliance'),
                'value' => document_state::label(document_state::for_document($this->document))],
        ]);
    }

    /**
     * The recorded decision as label/value rows, or null if there is none.
     *
     * @return array[]|null
     */
    private function decision(): ?array {
        // A draft or resubmitted document has no current decision, even if an earlier one is still stored.
        $undecided = in_array($this->document->status, [status::DRAFT, status::SUBMITTED], true);
        if ($this->document->signoffdecision === null || $undecided) {
            return null;
        }
        $reviewer = $this->document->signoffuserid ? \core_user::get_user($this->document->signoffuserid) : null;
        $rows = [
            ['label' => get_string('decision', 'mod_documentcompliance'),
                'value' => get_string($this->document->signoffdecision ? 'approved' : 'rejected', 'mod_documentcompliance')],
            ['label' => get_string('signoffby', 'mod_documentcompliance'), 'value' => $reviewer ? fullname($reviewer) : '-'],
            ['label' => get_string('signofftime', 'mod_documentcompliance'),
                'value' => $this->document->signofftime ? userdate($this->document->signofftime) : '-'],
        ];
        if ((string) $this->document->signoffcomment !== '') {
            $rows[] = ['label' => get_string('comment', 'mod_documentcompliance'), 'value' => $this->document->signoffcomment];
        }
        return $rows;
    }

    /**
     * What a decision means for this document, shown above the decision form.
     *
     * @return string
     */
    private function decision_hint(): string {
        $key = $this->document->status === status::SUBMITTED ? 'signoffsubmittedinfo' : 'signoffapprovescompleteinfo';
        return get_string($key, 'mod_documentcompliance');
    }
}
