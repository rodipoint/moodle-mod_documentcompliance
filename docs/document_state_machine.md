# Document state machine

How a document moves between states in `mod_documentcompliance`, as of version 2026121412.

Each upload is its own record in `documentcompliance_documents`. Renewing a document creates a new record; the old one
stays as a history of what was accepted.

A document always shows exactly one state. Six are **stored** in its `status` column. Two, **Expiring** and
**Replaced**, are **calculated** each time documents are read, from the date and the student's other documents.

| What | Where |
|---|---|
| Stored statuses | `classes/local/status.php` |
| Calculated states, and the SQL every list uses | `classes/local/document_state.php` |
| Changes of status by the student (draft, submit, delete) | `classes/local/document_actions.php` |
| Changes of status by a reviewer (approve, reject, finalize) | `classes/local/document_review.php` |
| Warnings and expiry | `classes/local/expiry_processor.php` |

## Diagram

Dashed states are calculated.

```mermaid
stateDiagram-v2
    state "Draft" as draft
    state "Submitted" as submitted
    state "Pending approval" as pending
    state "Approved" as approved
    state "Rejected" as rejected
    state "Expiring" as expiring
    state "Expired" as expired
    state "Replaced" as replaced

    [*] --> draft: Student saves a draft
    [*] --> submitted: Student submits
    [*] --> approved: Reviewer uploads for a student

    draft --> submitted: Student submits
    draft --> pending: Reviewer approves
    draft --> rejected: Reviewer rejects
    submitted --> pending: Reviewer approves
    submitted --> rejected: Reviewer rejects
    rejected --> draft: Student saves changes
    rejected --> submitted: Student resubmits
    rejected --> pending: Reviewer approves after all
    pending --> approved: Background task

    approved --> expiring: Warning period starts
    expiring --> approved: Expiration date or lead time changed
    expiring --> expired: Daily task, past expiration date
    approved --> replaced: Newer copy accepted
    expiring --> replaced: Newer copy accepted
    expired --> replaced: Newer copy accepted

    classDef calculated stroke-dasharray: 5 5
    class expiring calculated
    class replaced calculated
```

Not shown, to keep the diagram readable:

- **Without sign-off**, a Submitted document counts as accepted, so it can become Expiring, Expired or Replaced just as
  an Approved one does.
- **Replaced can return to Approved or Expiring** in one rare case: the newer copy expires first while this one is
  still valid.
- Draft, Submitted and Rejected documents can be deleted, which removes the record.

## States

| State | Kind | Meaning | Counts towards completion | Teacher action |
|---|---|---|---|---|
| Draft | Stored | Saved, not sent for review | No | None |
| Submitted | Stored | Sent for review, or self-certified if the activity doesn't require sign-off | Only without sign-off | Review it, if sign-off is required |
| Pending approval | Stored | Approved; the background task hasn't finished it yet | No | None |
| Approved | Stored | Accepted, valid, not close to expiring | Yes | None |
| Expiring | Calculated | Accepted and valid, inside the warning period | Yes | Follow up on the renewal |
| Rejected | Stored | Turned down; the student can correct and resubmit it | No | None |
| Expired | Stored | Past its expiration date, with nothing in its place | No | Follow up now |
| Replaced | Calculated | Another accepted document counts instead | No; the other one does | None |

"Not submitted" appears in the reports and the student's checklist, but it isn't a state. It means no document exists.

## Rules

**Accepted** means Approved, or Submitted when the activity doesn't require sign-off. An accepted document is **valid**
until it is marked Expired.

1. **Which document counts.** For each student and item it is the newest valid document or, if none is valid, the newest
   Expired one. Drafts, documents under review and rejected documents never count, and never replace another.
2. **Replaced.** Every other accepted or Expired document for that student and item. This takes priority over Expiring
   and Expired, so Expired only lists students who still need to act.
3. **Expiring.** The document that counts, once its expiration date is within the activity's **Expiring notification
   lead time** (30 days by default), whether or not warning messages are on. A document without an expiration date is never
   Expiring and never expires.
4. **Completion.** A required item is met while the student has any valid document for it. Starting a renewal changes
   nothing until it is accepted. A set of only optional items needs one of them.
5. **Permissions** depend on the stored status, not on the calculated state.

## Transitions

| From | To | Trigger | What else happens |
|---|---|---|---|
| (new) | Draft | Student saves the upload form as a draft | |
| (new) | Submitted | Student submits the upload form | Reviewers notified*; completion recalculated |
| (new) | Approved | Reviewer uploads on a student's behalf | Completion recalculated; the student isn't messaged |
| Draft, Rejected | Draft | Student saves changes | |
| Draft, Rejected | Submitted | Student submits | Any earlier decision is cleared; reviewers notified*; completion recalculated |
| Draft, Submitted, Rejected | Pending approval | Reviewer approves | Decision recorded; `finalize_approval` task queued |
| Draft, Submitted, Rejected | Rejected | Reviewer rejects | Decision recorded; student notified*; completion recalculated |
| Pending approval | Approved | `finalize_approval` task, or the daily task if that was missed | Student always notified; completion recalculated |
| Approved | Expiring | The warning period starts | The daily task warns the student once* |
| Approved, Expiring, Expired | Replaced | A newer document for the item is accepted | Nothing: no messages, and no course reset when it expires |
| Approved, Expiring (still valid) | (unchanged) | Daily task, once the reset lead time before the expiration date is reached, if that setting is on | The course is reset once if the item is required and the document hasn't been replaced; the document stays valid, and its expiry doesn't reset the course again |
| Any valid document | Expired | Daily task, once the expiration date has passed | Completion recalculated; the student is told once* if they have no other valid document for the item; the course is reset if that setting is on, the item is required and the student has no other valid document for it |
| Draft, Submitted, Rejected | (deleted) | Owner deletes it, or a reviewer deletes the student's latest one | File and notification history removed; completion recalculated |

\* If the activity's setting for that notification is on. Reviewers are told about each document once, so a
resubmission doesn't notify them again.

Deleting the activity, resetting the course with the "delete all documents" option, and privacy deletion requests
remove documents whatever their state.

## What each stored status allows

| Stored status | Student can edit | Can be deleted | Reviewer can decide | Student can start another copy |
|---|---|---|---|---|
| Draft | Yes | Yes | Yes | No |
| Submitted | No | Yes | Yes | Only without sign-off |
| Pending approval | No | No | No | No |
| Approved | No | No | No | Yes |
| Rejected | Yes | Yes | Yes | No |
| Expired | No | No | No | Yes |

- Bulk approval on the dashboard only accepts documents whose stored status is Submitted.
- Reviewers can correct a document's details in any status. This never changes the stored status, so moving the
  expiration date of an Expired document into the future doesn't make it valid again.

## Example: renewing a first aid certificate, with sign-off required

| Step | Old document | New document | Item met? |
|---|---|---|---|
| Old certificate is valid for months | Approved | | Yes |
| Warning period starts | Expiring | | Yes |
| Student drafts, submits, or has a renewal rejected | Expiring | Draft, Submitted or Rejected | Yes |
| Renewal is approved | Replaced | Approved | Yes |

If the old certificate's date passes while the renewal is still waiting for review, the old certificate becomes
Expired, the item is no longer met, and the course is reset if that setting is on. Approving the renewal then meets
the item again.

## Background work

| Task | When | Status changes |
|---|---|---|
| `finalize_approval` | Queued by each approval; runs at the next cron | Pending approval to Approved |
| `process_notifications` | Daily at 02:00 by default | Finishes missed approvals and expires documents; also sends the expiring and expired messages |

A document can therefore show as Expiring for up to a day after its expiration date.
