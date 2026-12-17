# Document Compliance activity module (`mod_documentcompliance`)

A Moodle activity module for collecting, reviewing and tracking the documents learners must hold: certifications,
licenses and other externally issued credentials that learners submit inside a course.

The plugin is shown as **Document Compliance**.

This repository holds one plugin, and its root is the plugin directory.

## Plugin metadata

| | |
|---|---|
| Component | `mod_documentcompliance` |
| Release | `1.0` |
| Version | `2026121412` |
| Requires | `2025100600` (Moodle 5.1) |
| Maturity | `MATURITY_BETA` |
| Source | https://github.com/rodipoint/moodle-mod_documentcompliance |
| Bug reports | https://github.com/rodipoint/moodle-mod_documentcompliance/issues |

## Requirements

- Moodle 5.1 or later.
- Tested on PostgreSQL. MySQL and MariaDB have not been tested yet.
- Optional: Ghostscript, for previews of uploaded PDFs and for showing them in the PDF report
  (**Site administration > Server > System paths > Path to ghostscript**).

## Features

- Course activities for tracking the documents learners must hold.
- **Document sets**: an activity asks for one or more documents, for example a volunteer set asking for both a
  background check and a first aid certificate. Each document in the set is required or optional, has its own
  validity period and ID-number rule, and can offer a list of accepted names (e.g. "Standard check" or
  "Enhanced check").
- Learners see a checklist of the set with the status of each document, and upload each one separately,
  as a draft or for review. A PDF or image is refused unless its content really is one (a PDF must start with
  `%PDF-`, and an image must be readable), so a renamed or damaged file is caught before a reviewer opens it.
- Reviewers approve or reject each document separately; a rejection needs a reason, and the learner can correct and
  resubmit. Reviewers can also correct a document's details, or upload a document on a learner's behalf (approved on
  upload).
- Optional self-certification instead of review.
- Status tracking: draft, submitted, pending approval, approved, expiring, rejected, expired and replaced
  (see `docs/document_state_machine.md`).
- Activity completion rule: the learner has a valid, approved document for every required item in the set
  (or a submitted one, when no review is required). A renewal under review doesn't affect one that is still valid.
- Two expiration messages to the learner, each sent once per document, with its own switch and custom text: one when the
  document starts to show as expiring (a set time before its expiration date), and one when it has expired.
- On its expiration date a document expires and the activity becomes incomplete; optionally the learner's completion of
  the whole course is reset too, if the document was required. Documents the learner already replaced expire without
  messages or a reset. Self-certified documents are handled the same way as approved ones.
- The course reset can instead come a set time before the expiration date ("Reset before the expiration date"), so the
  learner is re-registered while the document is still valid. Each document resets the course once, and the expiry
  warning gives the reset date.
- A **dashboard** (`dashboard.php`), linked from the top menu for anyone who reviews documents somewhere. It lists
  documents across all the reviewer's activities, filtered by course, activity, status (including documents not
  submitted) and student (anyone enrolled in those courses): a site manager sees every activity, a category manager
  their categories, a teacher their own courses (whoever has `mod/documentcompliance:viewreport` in the activity).
  From it reviewers approve submitted documents in bulk, download the report (CSV and other data formats, or a PDF,
  below) and export documents as a ZIP of the uploaded files in Course/Activity/Student folders with an `index.csv`.
  The ZIP is built as it downloads and no copy is kept on the server. The top-menu link can be turned off in the
  plugin's site settings.
- A report (`report.php`) with downloads in every Moodle data format (CSV cells are guarded against formula
  injection) and a PDF.
- The PDF report, from the dashboard or an activity's report, is a table grouped by student or by course, each starting
  a new page. It lists what the page's filter finds, which can include documents not submitted by enrolled students who
  can reach the activity, and names the filter on its cover. It can show each document under its details; showing
  uploaded PDFs needs Ghostscript (see Requirements).
- Lists and the PDF report show a small JPEG preview of each document, made by an ad-hoc task after the upload (or when
  first needed) and kept in the `preview` file area. It is served with the same checks as the document and deleted with
  it. PDFs need Ghostscript for this; without it, lists draw them in the browser. SVG files are shown as they are, and
  are left out of the PDF report.
- Notifications are sent by ad-hoc tasks straight after the action; the scheduled task
  `\mod_documentcompliance\task\process_notifications` catches anything missed and handles expiry.
- Message providers: sign-off decision, expiring document, expired document and submission (to reviewers).
- The document page adapts to the screen: the file sits beside its details when there is room and above them when not.
  On touch devices PDFs are drawn with the bundled PDF.js, because mobile browsers can't show them in a page.
- Downloads and exports from the dashboard are logged (`\mod_documentcompliance\event\documents_exported`).
- A cap on how long each document is valid (days, months or years), so learners cannot enter an expiration date
  beyond it. The site settings give the default for new documents.
- Reads the issue and expiration dates from uploaded computer-generated certificates (PDF, PNG, JPG) and pre-fills
  the form. This runs in the learner's browser using bundled copies of PDF.js and Tesseract.js
  (see `thirdpartylibs.xml`); nothing is sent to outside services. It can be turned off in the plugin's site settings.
- Privacy API, backup and restore (with or without user data), course reset and event logging.

## Capabilities

- `mod/documentcompliance:addinstance`: add the activity to a course
- `mod/documentcompliance:view`: see the activity
- `mod/documentcompliance:submit`: submit your own documents
- `mod/documentcompliance:viewreport`: see everyone's documents and the report
- `mod/documentcompliance:signoff`: approve or reject documents, correct them, upload for learners
- `mod/documentcompliance:manage`: correct, upload for learners and delete other people's documents

## Data model

- `documentcompliance`: activity configuration
- `documentcompliance_items`: the documents in each activity's set, with their per-document settings
- `documentcompliance_documents`: learner document submissions, the set item each is for,
  and their status
- `documentcompliance_notifications`: notification history

## Installation

### From a ZIP file

1. Build the ZIP: archive the repository contents inside a top-level `documentcompliance/` folder, for example
   `git archive --prefix=documentcompliance/ -o mod_documentcompliance.zip HEAD`.
2. Upload it under **Site administration > Plugins > Install plugins** and follow the prompts.

### With git

1. Clone the repository into `public/mod/documentcompliance` under your Moodle code directory:
   `git clone https://github.com/rodipoint/moodle-mod_documentcompliance.git public/mod/documentcompliance`
2. Visit **Site administration > Notifications** to run the install.

After either method, check the plugin is enabled under **Site administration > Plugins > Activity modules >
Document Compliance**. No other setup is needed; the site defaults are under the same page's settings.

## Usage

1. Add a **Document Compliance** activity to a course.
2. Under **Configuration defaults**, list the documents in the set (**Add another document** adds a row; clear a
   name to remove it), then configure the sign-off and notification settings.
3. Learners upload each document from the checklist on the activity page.
4. Teachers review and approve or reject each document.

## Development

- PHPUnit (from the Moodle root): `vendor/bin/phpunit --testsuite mod_documentcompliance_testsuite`
- Behat features are in `tests/behat/`; documents can be created with
  `the following "mod_documentcompliance > documents" exist`.
- Date-detection unit tests (Node.js 18+): `node --test 'tests/js/*.test.mjs'`
- JavaScript is in `amd/src/`; rebuild `amd/build/` with `npx grunt amd` from the plugin directory inside a Moodle
  checkout that has its npm dependencies installed.

## Documentation and support

- User guides: [teacher](docs/teacher_user_guide.md), [student](docs/student_user_guide.html).
- How a document moves between states: [document state machine](docs/document_state_machine.md).
- Report bugs and suggest improvements on the
  [issue tracker](https://github.com/rodipoint/moodle-mod_documentcompliance/issues).

## License

Copyright 2026 Rodi Point Solutions LLC.

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied
warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this program (see `COPYING.txt`).
If not, see <https://www.gnu.org/licenses/>.

Bundled third-party libraries keep their own licenses; see `thirdpartylibs.xml`.
