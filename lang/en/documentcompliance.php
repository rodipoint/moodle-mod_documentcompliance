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
 * English strings.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['actions'] = 'Actions';
$string['adddocument'] = 'Add document';
$string['additem'] = 'Add another document';
$string['allactivities'] = 'All activities';
$string['allcourses'] = 'All courses';
$string['allstudents'] = 'All students';
$string['allstudentsubmissions'] = 'All student submissions';
$string['apply'] = 'Apply';
$string['approvalpending'] = 'This approval is being finalized. The student will be notified shortly.';
$string['approve'] = 'Approve';
$string['approved'] = 'Approved';
$string['approvedmessage'] = 'Your document has been approved.';
$string['approveselected'] = 'Approve selected';
$string['autodetect_ambiguous'] = 'The day and month on this image was read, but check them carefully.';
$string['autodetect_calculated'] = 'The certificate shows no expiration date, so it was calculated from how long this credential is valid.';
$string['autodetect_check'] = 'Please check the dates are correct before submitting.';
$string['autodetect_clamped'] = 'The certificate shows an expiration date of {date}, which is later than this activity allows, so the latest allowed date was used instead.';
$string['autodetect_failed'] = 'Something went wrong while reading this image. Please enter the dates yourself.';
$string['autodetect_found'] = 'Filled in from your image:';
$string['autodetect_notfound'] = 'The dates could not be read from this image. Please enter them yourself.';
$string['autodetect_reading'] = 'Reading the dates from your image…';
$string['autodetect_uploadfirst'] = 'Upload your certificate first. The dates will be read from it and filled in for you to check.';
$string['autodetectdateorder'] = 'Date order on certificates';
$string['autodetectdateorder_desc'] = 'How to read a date such as 03/04/2025 when nothing else on the certificate shows the order. A date such as 15/03/2025 can only be read one way and is always read correctly.';
$string['autodetectdateorder_dmy'] = 'Day/month/year (03/04/2025 is 3 April 2025)';
$string['autodetectdateorder_mdy'] = 'Month/day/year (03/04/2025 is 4 March 2025)';
$string['autodetectdates'] = 'Read dates from uploaded certificates';
$string['autodetectdates_desc'] = 'When a student uploads a computer-generated certificate (PDF, PNG or JPG), read its issue and expiration dates in the student\'s browser and fill them in on the form. Nothing is sent to an outside service. Students can change the dates before submitting. Photos taken with a camera are skipped.';
$string['bulkapproved'] = 'Documents approved: {$a}.';
$string['bulkapprovednone'] = 'No documents were approved. Only submitted documents in activities where you can sign off can be approved in bulk.';
$string['cachedef_dashboardaccess'] = 'Whether a user has any Document Compliance activity to review, for the top menu link';
$string['cannotdeletedocument'] = 'You can\'t delete this document. Owners can delete their documents until they are approved; reviewers can delete only a student\'s latest unapproved document.';
$string['cannoteditdocument'] = 'Only drafts and rejected documents can be edited.';
$string['choosedocument'] = 'Choose a document';
$string['comment'] = 'Comment';
$string['completiondetail:approval'] = 'Have all required documents approved';
$string['completiononapproval'] = 'Mark complete on approval';
$string['completiononapproval_help'] = 'If enabled, the activity is complete when every required document in the set is approved (or submitted, when sign-off isn\'t required).';
$string['completionsettings'] = 'Completion settings';
$string['configurationsettings'] = 'Configuration defaults';
$string['confirmdeletedocument'] = 'Delete the document "{$a}"? This can\'t be undone.';
$string['correctdetails'] = 'Correct details';
$string['correctionsaved'] = 'Document details corrected.';
$string['coursecompleterenew'] = 'Reset course completion when a document expires';
$string['coursecompleterenew_help'] = 'When a required document passes its expiration date and the student has not replaced it, their completion of the whole course is reset, so they must provide a renewed document and complete the course again.';
$string['coursecompleterenew_note'] = 'The reset happens on the expiration date, or as early as set above, even if the expiring and expired notifications are turned off. When they are on, they tell the student about it.';
$string['coursecompleterenewtime'] = 'Reset before the expiration date';
$string['coursecompleterenewtime_help'] = 'Reset the student\'s course completion this long before their document expires, so they are re-registered while it is still valid and have time to complete the course again. The document itself stays valid until its expiration date. The reset is skipped if the student has already provided an accepted replacement, and it happens only once for each document. When this is off, the reset happens on the expiration date.';
$string['dashboard'] = 'Document Compliance dashboard';
$string['dashboardinmenu'] = 'Dashboard in the top menu';
$string['dashboardinmenu_desc'] = 'Show a Document Compliance link in the top menu to users who can review documents in at least one activity. The dashboard lists their documents across courses, with bulk approval, report downloads and ZIP exports.';
$string['dashboardmenu'] = 'Document Compliance';
$string['decision'] = 'Decision';
$string['default_notifyapprovedmsg'] = '{user_firstname},

Your document "{document_name}" (ID: {document_id}) has been APPROVED.

Course: {course_fullname}
Document: {document_name} - ID: {document_id}
Issued Date: {document_issuedate}
Expiration Date: {document_expirationdate}
Approver: {approver_fullname}
Document Link: {activity_url}';
$string['default_notifyapprovedsubject'] = 'APPROVED: {course_fullname} - {document_name}';
$string['default_notifyexpiredmsg'] = '{user_firstname},

Your document "{document_name}" (ID: {document_id}) expired on {document_expirationdate} and is no longer valid. Please upload a new copy as soon as possible.

Course: {course_fullname}
Document: {document_name} - ID: {document_id}
Issued Date: {document_issuedate}
Expiration Date: {document_expirationdate}
Document Link: {activity_url}';
$string['default_notifyexpiredsubject'] = 'EXPIRED: {course_fullname} - {document_name}';
$string['default_notifyexpirymsg'] = '{user_firstname},

Your document "{document_name}" (ID: {document_id}) expires on {document_expirationdate}. Please provide updated documentation as soon as possible to maintain your eligibility.

Course: {course_fullname}
Document: {document_name} - ID: {document_id}
Issued Date: {document_issuedate}
Expiration Date: {document_expirationdate}
Document Link: {activity_url}';
$string['default_notifyexpirysubject'] = 'EXPIRING: {course_fullname} - {document_name}';
$string['default_notifyrejectedmsg'] = '{user_firstname},

Your document "{document_name}" (ID: {document_id}) has been REJECTED. Please upload a corrected document as soon as possible.

Course: {course_fullname}
Document: {document_name} - ID: {document_id}
Issued Date: {document_issuedate}
Expiration Date: {document_expirationdate}
Reviewer: {approver_fullname}
Rejection Comment: {rejection_reason}
Document Link: {activity_url}';
$string['default_notifyrejectedsubject'] = 'REJECTED: {course_fullname} - {document_name}';
$string['default_notifysubmissionmsg'] = '{assigned_teachers},

A document "{document_name}" has been submitted for review. Please review and approve/reject as soon as possible.

Course: {course_fullname}
Student: {student_fullname}
Document: {document_name} - ID: {document_id}
Issued Date: {document_issuedate}
Expiration Date: {document_expirationdate}
Document Link: {activity_url}';
$string['default_notifysubmissionsubject'] = 'SUBMITTED: {course_fullname} - {document_name}';
$string['defaultsettingdesc'] = 'Default setting for new activities.';
$string['delete'] = 'Delete';
$string['deletedocument'] = 'Delete document';
$string['document'] = 'Document';
$string['documentcompliance:addinstance'] = 'Add a new Document Compliance activity';
$string['documentcompliance:manage'] = 'Manage documents in a Document Compliance activity';
$string['documentcompliance:signoff'] = 'Approve or reject submitted documents';
$string['documentcompliance:submit'] = 'Submit documents';
$string['documentcompliance:view'] = 'View a Document Compliance activity';
$string['documentcompliance:viewreport'] = 'View Document Compliance reports';
$string['documentdeleted'] = 'Document deleted.';
$string['documentdetails'] = 'Document details';
$string['documentfile'] = 'File to upload';
$string['documentfileinvalid'] = 'This file can\'t be opened as a PDF or image. It may be damaged, or be another kind of file renamed. Check that it opens on your device, then upload it again.';
$string['documentfilerequired'] = 'Upload a file for this document.';
$string['documentid'] = 'Document ID';
$string['documentidrequired'] = 'Document identity number required';
$string['documentidrequired_help'] = 'Require students to provide a document identity number (such as a certificate ID or serial number) for each submission.';
$string['documentname'] = 'Document name';
$string['documentsaved'] = 'Document saved as a draft.';
$string['documentsubmitted'] = 'Document submitted for review successfully.';
$string['documentuniqueref'] = 'Document unique reference';
$string['documentuploadedforstudent'] = 'Document uploaded and approved for the student.';
$string['downloadfile'] = 'Download {$a}';
$string['downloadfiles'] = 'Student data and document files';
$string['downloadfilesinfo'] = 'A ZIP file holding both the student data and the uploaded documents (images, PDFs and other files) for the submitted documents the filter finds. The documents are in a folder for each student, and index.csv lists each one with its student, dates, status and review.';
$string['downloadformat'] = 'Format';
$string['downloadlist'] = 'List above';
$string['downloadlistbutton'] = 'Download list';
$string['downloadlistinfo'] = 'Everything the filter finds, on every page, as a spreadsheet or other data file, without images.';
$string['downloadpdf'] = 'Download PDF';
$string['downloadpdfreport'] = 'PDF report';
$string['downloads'] = 'Downloads';
$string['editdocument'] = 'Edit document';
$string['editrenewal'] = 'Edit renewal';
$string['eventdocument_approved'] = 'Document approved';
$string['eventdocument_deleted'] = 'Document deleted';
$string['eventdocument_rejected'] = 'Document rejected';
$string['eventdocument_submitted'] = 'Document submitted';
$string['eventdocument_updated'] = 'Document details corrected';
$string['eventdocuments_exported'] = 'Documents exported';
$string['eventnotification_failed'] = 'Notification not sent';
$string['expirationafterlifespan'] = 'This credential is valid for {$a->validity}, so the expiration date cannot be later than {$a->date}.';
$string['expirationbeforeissue'] = 'The expiration date cannot be before the issue date.';
$string['expirationdate'] = 'Expiration date';
$string['expirationdaterequired'] = 'Enter the expiration date shown on the document. It must be later than today. If the document never expires, select "{$a}".';
$string['expiredresetnotice'] = 'Your completion of the whole course has been reset, so you will need to complete it again.';
$string['expiryresetearlynotice'] = 'If you have not provided an accepted replacement by {$a}, your completion of the whole course will be reset that day and you will need to complete it again.';
$string['expiryresetnotice'] = 'If you have not provided an accepted replacement by the time it expires, your completion of the whole course will be reset and you will need to complete it again.';
$string['exportdocuments'] = 'Download files (ZIP)';
$string['exportfilemissing'] = '{$a} (file missing from the server)';
$string['exportfiles'] = 'Files in this export';
$string['filteractivity'] = 'Activity';
$string['filterbystatus'] = 'Show';
$string['filterbystudent'] = 'Student';
$string['filtercourse'] = 'Course';
$string['includeimages'] = 'Include document images';
$string['invaliddocumentname'] = 'Choose one of the document names offered.';
$string['invaliditem'] = 'That document is not part of this activity.';
$string['invalidnumber'] = 'Please enter a valid number.';
$string['invalidvalidityperiod'] = 'Enter a whole number of days, months or years (0 for no limit).';
$string['issuedate'] = 'Issue date';
$string['itemacceptednames'] = 'Names to choose from';
$string['itemacceptednames_help'] = 'Optional. One name per line, when more than one document is acceptable (for example Standard check or Enhanced check); the student picks one. Leave empty to name the document after this requirement.';
$string['itemhasdocuments'] = 'Students have uploaded {$a}, so it can\'t be removed from the set.';
$string['itemname'] = 'Document {no}';
$string['itemname_help'] = 'A document students must provide, such as a first aid certificate. Each document is uploaded and reviewed separately. Leave the name blank to remove the document from the set.';
$string['itemrequired'] = 'Required';
$string['itemrequired_help'] = 'Required documents must all be approved to complete the activity. Optional documents are collected and tracked but don\'t affect completion.';
$string['itemsintro'] = 'List each document students must provide. Each one has its own validity period and is reviewed separately.';
$string['itemsrequired'] = 'Add at least one document to the set.';
$string['messagenotsent'] = 'The message system did not send the message.';
$string['messageprovider:expirednotification'] = 'Document expired notification';
$string['messageprovider:expirynotification'] = 'Document expiring notification';
$string['messageprovider:signoffdecision'] = 'Sign-off decision notification';
$string['messageprovider:submission'] = 'Document submission notification';
$string['messagetokenguide'] = 'Available message tokens';
$string['messagetokenguide_desc'] = '<ul>
<li><strong>{activity_url}</strong>: URL to the activity</li>
<li><strong>{approver_fullname}</strong>: Full name of the approver/reviewer</li>
<li><strong>{rejection_reason}</strong>: Reason/comment provided for rejection</li>
<li><strong>{assigned_teachers}</strong>: Comma-separated list of all teachers assigned to this activity</li>
<li><strong>{course_fullname}</strong>: Full name of the course</li>
<li><strong>{course_shortname}</strong>: Short name of the course</li>
<li><strong>{course_teachers}</strong>: Comma-separated list of all teachers in the course</li>
<li><strong>{document_expirationdate}</strong>: Expiration date of the document</li>
<li><strong>{document_id}</strong>: Document identity number (if provided)</li>
<li><strong>{document_issuedate}</strong>: Issue date of the document</li>
<li><strong>{document_name}</strong>: Name of the submitted document</li>
<li><strong>{student_fullname}</strong>: Full name of the student (document owner)</li>
<li><strong>{student_name}</strong>: Name of the student (alias for student_fullname)</li>
<li><strong>{user_firstname}</strong>: First name of the user</li>
<li><strong>{user_fullname}</strong>: Full name of the user</li>
</ul>
This is the global guidance for available message tokens. You can use these tokens in notification subjects and messages. They will be replaced with actual values when the message is sent.';
$string['modulename'] = 'Document Compliance';
$string['modulename_help'] = 'Use the Document Compliance activity to collect, review and track the documents learners must hold, such as certifications and licenses, and to remind them before the documents expire.';
$string['modulenameplural'] = 'Document Compliance activities';
$string['mysubmissions'] = 'Your submission history';
$string['mysubmissions_desc'] = 'Every document you have uploaded to this activity, including earlier copies and ones that were replaced.';
$string['name'] = 'Activity name';
$string['nodashboardaccess'] = 'You don\'t review documents in any Document Compliance activity, so you have no dashboard.';
$string['nodocuments'] = 'No documents found';
$string['noexpirationdate'] = 'This document never expires';
$string['notapplicable'] = 'N/A';
$string['nothingtoshow'] = 'Nothing to show';
$string['notificationsettings'] = 'Notification defaults';
$string['notificationtask'] = 'Document Compliance notifications and expiry';
$string['notifyapprovedmsg'] = 'Approval notification message';
$string['notifyapprovedmsg_help'] = 'Message template for approval notification.';
$string['notifyapprovedsubject'] = 'Approval notification subject';
$string['notifyapprovedsubject_help'] = 'Subject for approval notification email.';
$string['notifyexpired'] = 'Notify when a document has expired';
$string['notifyexpired_help'] = 'Tell the student once when their document passes its expiration date, unless they have another valid copy.';
$string['notifyexpiredmsg'] = 'Expired notification message';
$string['notifyexpiredmsg_help'] = 'Message template for expired notification.';
$string['notifyexpiredsubject'] = 'Expired notification subject';
$string['notifyexpiredsubject_help'] = 'Subject for expired notification email.';
$string['notifyexpiry'] = 'Notify when a document is expiring';
$string['notifyexpiry_help'] = 'Warn the student once when their document starts to show as Expiring, unless they have already replaced it.';
$string['notifyexpirymsg'] = 'Expiring notification message';
$string['notifyexpirymsg_help'] = 'Message template for expiring notification.';
$string['notifyexpirysubject'] = 'Expiring notification subject';
$string['notifyexpirysubject_help'] = 'Subject for expiring notification email.';
$string['notifyexpirytime'] = 'Expiring notification lead time';
$string['notifyexpirytime_help'] = 'How long before its expiration date a document shows as Expiring. If expiring notifications are on, the student is warned then.';
$string['notifyrejectedmsg'] = 'Rejection notification message';
$string['notifyrejectedmsg_help'] = 'Message template for rejection notification.';
$string['notifyrejectedsubject'] = 'Rejection notification subject';
$string['notifyrejectedsubject_help'] = 'Subject for rejection notification email.';
$string['notifyrejection'] = 'Notify on rejection';
$string['notifyrejection_help'] = 'Send notification when a document is rejected.';
$string['notifysubmission'] = 'Notify on submission';
$string['notifysubmission_help'] = 'Send notification when a document is submitted.';
$string['notifysubmissionmsg'] = 'Submission notification message';
$string['notifysubmissionmsg_help'] = 'Message template for submission notification.';
$string['notifysubmissionsubject'] = 'Submission notification subject';
$string['notifysubmissionsubject_help'] = 'Subject for submission notification email.';
$string['notsubmitted'] = 'Not submitted';
$string['notsubmittedoptional'] = 'Not submitted (optional)';
$string['openfullsize'] = 'Open full size';
$string['optional'] = 'Optional';
$string['pdfbycourse'] = 'By course';
$string['pdfbystudent'] = 'By student';
$string['pdfgroupby'] = 'Group PDF report by';
$string['pdfoptionsinfo'] = 'Everything the filter finds, as a table for each student or course, with images if they are included above. Images make it larger and slower to create.';
$string['pdfpage'] = 'Page {$a->number} of {$a->total}';
$string['pdfpreviewfailed'] = 'This PDF can\'t be shown here. Open it full size or download it instead.';
$string['pluginadministration'] = 'Document Compliance administration';
$string['pluginname'] = 'Document Compliance';
$string['privacy:documentpath'] = 'Documents';
$string['privacy:metadata:core_files'] = 'The file uploaded with each document.';
$string['privacy:metadata:core_message'] = 'Notifications about submissions, decisions, and expiring and expired documents.';
$string['privacy:metadata:documents'] = 'Documents submitted for the activity.';
$string['privacy:metadata:documents:documentid'] = 'The document\'s identity number, such as a certificate number.';
$string['privacy:metadata:documents:documentname'] = 'The name of the document.';
$string['privacy:metadata:documents:expirationdate'] = 'When the document expires.';
$string['privacy:metadata:documents:issuedate'] = 'When the document was issued.';
$string['privacy:metadata:documents:signoffcomment'] = 'The reviewer\'s comment.';
$string['privacy:metadata:documents:signofftime'] = 'When the reviewer decided.';
$string['privacy:metadata:documents:signoffuserid'] = 'The reviewer who approved or rejected the document.';
$string['privacy:metadata:documents:status'] = 'The document\'s status.';
$string['privacy:metadata:documents:timecreated'] = 'When the document was created.';
$string['privacy:metadata:documents:timemodified'] = 'When the document was last changed.';
$string['privacy:metadata:documents:uniqueid'] = 'The document\'s unique reference.';
$string['privacy:metadata:documents:userid'] = 'The user the document belongs to.';
$string['privacy:metadata:notifications'] = 'Notifications sent about documents, so they aren\'t sent twice.';
$string['privacy:metadata:notifications:notificationtype'] = 'Which notification was sent.';
$string['privacy:metadata:notifications:timecreated'] = 'When it was sent.';
$string['privacy:metadata:notifications:userid'] = 'The user the document belongs to.';
$string['privacy:metadata:preference:filter'] = 'Whether the user shows documents with this status on the activity page.';
$string['recordscount'] = 'Documents found: {$a}';
$string['reject'] = 'Reject';
$string['rejected'] = 'Rejected';
$string['rejectedmessage'] = 'Your document "{$a->name}" has been rejected. Reason: {$a->comment}';
$string['rejectionreasonrequired'] = 'Give a reason, so the student knows what to correct.';
$string['renewalstatus'] = 'Renewal: {$a}';
$string['report'] = 'Report';
$string['report_activity'] = 'Activity';
$string['report_course'] = 'Course';
$string['report_documentid'] = 'Document ID';
$string['report_documentname'] = 'Document name';
$string['report_expirationdate'] = 'Expires';
$string['report_issuedate'] = 'Issued';
$string['report_requirement'] = 'Requirement';
$string['report_reviewer'] = 'Reviewer';
$string['report_signoffcomment'] = 'Reviewer\'s comment';
$string['report_signofftime'] = 'Decided';
$string['report_status'] = 'Status';
$string['report_student'] = 'Student';
$string['reportactivity'] = 'Activity: {$a}';
$string['reportcontinued'] = '{$a} (continued)';
$string['reportcourse'] = 'Course: {$a}';
$string['reportgroupedby'] = 'Grouped by: {$a}';
$string['reportmissingcount'] = 'Documents not submitted: {$a}';
$string['reportnoimage'] = 'No preview available: {$a}';
$string['reportpdftitle'] = 'Document Compliance Report';
$string['reportrunby'] = 'Run by: {$a}';
$string['reportrunon'] = 'Run on: {$a}';
$string['reportstatuses'] = 'Showing: {$a}';
$string['reportstudent'] = 'Student: {$a}';
$string['requiredprogress'] = '{$a->done} of {$a->total} required documents provided';
$string['requirement'] = 'Requirement';
$string['requiresignoff'] = 'Require teacher signoff';
$string['requiresignoff_help'] = 'If enabled, a teacher must approve each submission.';
$string['resetdocuments'] = 'Delete all documents';
$string['review'] = 'Review';
$string['savecorrections'] = 'Save corrections';
$string['savedraft'] = 'Save as draft';
$string['selectastudent'] = 'Select a student';
$string['selectdocument'] = 'Select {$a}';
$string['signoffapprovescompleteinfo'] = 'The student hasn\'t submitted this document. Approving it marks it approved and completes the activity for them.';
$string['signoffby'] = 'Signed off by';
$string['signoffcomment'] = 'Comment';
$string['signoffcomment_help'] = 'Shown to the student. Required when rejecting, so they know what to correct.';
$string['signoffdecision'] = 'Sign-off decision';
$string['signoffinfo'] = 'Sign-off information';
$string['signoffrecorded'] = 'Decision recorded.';
$string['signoffrecorded_pending'] = 'Approval recorded. The student will be notified shortly.';
$string['signoffsubmittedinfo'] = 'The student submitted this document for review.';
$string['signofftime'] = 'Sign-off time';
$string['signoffverbiage'] = 'Signoff verbiage';
$string['signoffverbiage_default'] = 'By submitting this document, I certify that all information provided is complete, accurate, and true to the best of my knowledge.';
$string['signoffverbiage_help'] = 'Text shown to users when submitting a document.';
$string['status'] = 'Status';
$string['status_approved'] = 'Approved';
$string['status_draft'] = 'Draft';
$string['status_expired'] = 'Expired';
$string['status_expiring'] = 'Expiring';
$string['status_pending_approval'] = 'Pending approval';
$string['status_rejected'] = 'Rejected';
$string['status_replaced'] = 'Replaced';
$string['status_submitted'] = 'Submitted';
$string['strftimedate'] = '%d %B %Y';
$string['student'] = 'Student';
$string['student_help'] = 'Select the student this document submission is for.';
$string['studentsignoffaccept'] = 'I acknowledge and accept the above statement.';
$string['studentsignoffaccept_required'] = 'You must acknowledge and accept the statement before submitting.';
$string['submissionnotallowed'] = 'You already have a document in progress. Finish or delete it before adding another.';
$string['submitdecision'] = 'Submit decision';
$string['submitdocument'] = 'Submit document';
$string['uploaddocument'] = 'Upload';
$string['uploadforstudent'] = 'Upload a document for a student';
$string['uploaditem'] = 'Upload: {$a}';
$string['uploaditemforstudent'] = 'Upload {$a} for a student';
$string['uploadnewcopy'] = 'Upload a new copy';
$string['validity_compound'] = '{$a->years}, {$a->remainder}';
$string['validity_day'] = '{$a} day';
$string['validity_days'] = '{$a} days';
$string['validity_month'] = '{$a} month';
$string['validity_months'] = '{$a} months';
$string['validity_year'] = '{$a} year';
$string['validity_years'] = '{$a} years';
$string['validitynote'] = 'This credential is valid for {$a} from its issue date. The expiration date cannot be later than that.';
$string['validityperiod'] = 'Credential valid for';
$string['validityperiod_help'] = 'How long a credential stays valid after its issue date. Students cannot enter an expiration date later than the issue date plus this period, and new submissions default to the full period. Set to 0 for no limit.';
$string['validityunit'] = 'Validity period unit';
$string['validityunit_days'] = 'days';
$string['validityunit_months'] = 'months';
$string['validityunit_years'] = 'years';
$string['view'] = 'View';
$string['viewdocument'] = 'View document';
$string['viewrenewal'] = 'View renewal';
$string['yourdocuments'] = 'Your current documents';
