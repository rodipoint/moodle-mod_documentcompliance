# Document Compliance: Teacher User Guide

This guide covers setting up the documents an activity asks for, and two common teacher workflows:

1. Uploading a document on behalf of a learner
2. Approving or rejecting submitted documents

## Setting Up the Document Set

An activity asks for one or more documents. For example, a volunteer activity might need both a background check and a first aid certificate. In the activity settings, under **Configuration defaults**, each document has a row:

- **Document 1, 2, ...**: the document's name, as students see it in their checklist.
- **Required**: students must have this document approved to complete the activity. Untick it to collect a document without it counting towards completion.
- **Document identity number required**: students must enter the document's number.
- **Credential valid for**: a number of days, months or years (for example, 2 years). Students then cannot enter an expiration date later than the issue date plus that period, and new submissions default to the full period. Leave it at 0 for no limit. Site administrators set the default for new documents in the plugin's site settings.
- **Names to choose from** (under **Show more...**): one name per line, when the document can be one of several kinds (for example Standard check and Enhanced check). Students pick one when they upload.

Use **Add another document** for another row. To remove a document, clear its name; you can't remove a document students have already uploaded.

Each document is approved or rejected on its own.

## Dates Read From Uploaded Certificates

When a student (or you) uploads a computer-generated certificate as a PDF, PNG or JPG, the form reads the issue and expiration dates from it and fills them in, highlighted, with a note asking the student to check them. If the certificate has no expiration date, it is calculated from **Credential valid for**. Photos taken with a camera are skipped. Students can always change the dates, and your sign-off works as before. Site administrators can turn this off, or set whether dates like 03/04/2025 are read month-first or day-first, in the plugin's site settings.

## The Dashboard

**Document Compliance** in the top menu opens a dashboard of the documents in every course you review. It starts with the documents waiting for review (**Submitted**); filter by course, activity, student or status. The student list holds everyone enrolled in the courses you review, including suspended students. Tick **Not submitted** to list the documents students still owe, after any submitted ones. Tick **Include document images** to show each document under its row. The list shows 50 documents to a page.

- **Approve in bulk**: tick the documents (or the box in the heading row for all of them) and press **Approve selected**. Only submitted documents in activities where you can sign off have a box. To reject a document, open it with **Review**: each rejection needs a reason.

Under the list, **Downloads** offers:

- **List above**: everything the filter finds, on every page, as CSV or another data format. The filter used is written under the documents (except in JSON). Images are not included.
- **PDF report**: choose **By student** or **By course**, then press **Download PDF**. It lists everything the filter finds, with each student or course starting on a new page, documents **not submitted** shaded, and the filter used on the cover. If **Include document images** is ticked, each document is shown under its row; for a PDF, its first page is shown. With many documents this takes longer.
- **Student data and document files**: **Download files (ZIP)** collects both the uploaded documents, in Course/Activity/Student folders, and the student data, in an `index.csv` listing each document's student, dates, status and review. It covers the submitted documents the filter finds. It downloads straight away, and no copy is kept on the site.

To see every document and everything still owed, tick all the statuses and **Not submitted**. Each activity's **Report** page has the same filter and downloads for that activity.

## Before You Start

You need access to the activity and teacher permissions in the course. In practice, this means you can open the Document Compliance activity and see the teacher sections (for example, **All student submissions**).

## 1) Upload a Document on Behalf of Another User

### What this does
When a teacher uploads for a selected student, the new record is created for that student and is set to **Approved** immediately.

### Steps

1. Open your course.
2. If not displayed, open the **Document Compliance** activity.
3. Under **Upload a document for a student**, click the document you are uploading, then complete the form:
   - **Student**: select the learner you are uploading for.
   - **Document name**: choose one, if the document has names to choose from.
   - **Document ID**: enter it if required.
   - **Issue date** and **Expiration date**. If the activity has a **Credential valid for** period, the expiration date defaults to the issue date plus that period and cannot be set any later.
   - **File to upload** - select "Choose a file ..."
     - Select "Choose File"
     - Locate the file to upload and select Open
     - Select "Upload this file"
4. Click either:
   - **Save as draft**, or
   - **Submit document**.

### Important behavior for teacher uploads
- If **Student** is selected, the document owner becomes that user.
- Teacher-submitted records for a selected user are automatically marked **Approved**.
- The document appears in the user's submission history in this activity.

### If the Student dropdown is not shown
- Confirm you are in the correct course role and have teacher/report access for the activity.
- Ask a site admin to confirm your permissions for this module.

## 2) Approve or Reject Documents

### Where to review submissions

1. Open your course.
2. If not displayed, open the **Document Compliance** activity.
3. Go to **All student submissions**.
4. Use filters if needed:
   - **Filter by status**
   - **Filter by student**
5. Click **View** on the record you want to review.

### Approve or reject from the document page

1. On the document details page, find **Sign-off information**.
3. Review the document image and document details
    - Optional: Update the Document Details
    - Select "Save document overrides"
2. In **Sign-off decision**, set **Decision** to:
   - **Approve**, or
   - **Reject**.
3. Add a **Comment** (recommended, especially for rejections).
4. Click **Submit decision**.

### What happens after your decision

- **Reject**:
  - Status changes to **Rejected** immediately.
  - Rejection notifications are sent if enabled in activity settings.
  - The submitter can update/resubmit based on activity rules.

- **Approve**:
  - Status first changes to **Pending approval**.
  - A scheduled task finalizes it to **Approved**.
  - Approval notifications/completion updates happen during that scheduled task run which may take up to 24 hours to update.

## Status Reference (Teacher View)

- **Draft**: saved but not fully submitted.
- **Submitted**: ready for teacher review.
- **Pending approval**: teacher approved; waiting for scheduled task finalization.
- **Approved**: fully approved and valid.
- **Expiring**: still valid, but close to its expiration date, and the student has no approved replacement yet. Follow up on the renewal.
- **Rejected**: rejected by teacher.
- **Expired**: accepted before, but now past its expiration date, with nothing in its place. Follow up now.
- **Replaced**: the student has another accepted document for the same item, which counts instead. Nothing to do.

The activity page shows every status except **Approved** and **Replaced** until you change the filter. The activity's **Report** starts with **Approved** and **Expiring**, the valid documents.

## When Documents Expire

A scheduled task checks expiration dates once a day. It covers approved documents, and submitted ones when the activity does not require sign-off.

- **Before it expires**: with **Notify when a document is expiring** on, the student gets one message when the **Expiring notification lead time** starts. The document then shows as **Expiring**, even if messages are off. It stays valid, and the student can upload a new copy without losing completion while you review it.
- **On the expiration date**: the document becomes **Expired** and the activity becomes incomplete if it uses **Mark complete on approval**. With **Notify when a document has expired** on, the student gets one message about it.
- **Your own wording**: each message has its own subject and message fields in the activity settings. They start with the site's defaults, and you can use the listed message tokens in both.
- **No expiration date**: if a document has no validity period set, the student must enter its expiration date or select **This document never expires**. Check that choice when you review.
- **Reset course completion when a document expires**: if this is on and the document was required, the student's completion of every activity in the course, and of the course itself, is cleared. Grades and submitted work are kept. Both messages tell the student about this.
- **Reset before the expiration date**: tick *Enable* and choose a time to reset the course that long before the document expires instead, so the student is re-registered while their document is still valid and has time to complete the course again. The document stays valid until its date. The reset happens once for each document, and the expiry warning gives its date.
- **Already renewed**: if a newer copy was accepted before the old one expires, the student gets no messages and nothing is reset. A new copy still waiting for review does not count, so review renewals before the old document's expiration date.

## Troubleshooting

- You approved a document but still see **Pending approval**:
  - Wait for the module scheduled task to run.
  - If needed, ask an admin to run scheduled tasks manually.

- You cannot see **All student submissions** or **Sign-off decision**:
  - Your course role likely does not have the required module capabilities.
  - Ask an admin to review your permissions for this activity.
