@mod @mod_documentcompliance @_file_upload
Feature: Students submit credentials and reviewers decide on them
  In order to track who holds a valid credential
  As a teacher
  I need students to upload their documents and to approve or reject each one

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Student  | student1@example.com |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | teacher1 | C1     | teacher |
    And the following "activities" exist:
      | activity      | name     | course | idnumber | requiresignoff | documents |
      | documentcompliance | Licenses | C1     | ext1     | 1              | First aid |
    And the following config values are set as admin:
      | autodetectdates | 0 | mod_documentcompliance |

  @javascript
  Scenario: A student submits a document for review
    Given I am on the "Licenses" "documentcompliance activity" page logged in as "student1"
    And I should see "Not submitted" in the "First aid" "table_row"
    When I click on "Upload" "link" in the "First aid" "table_row"
    And I should see "Upload: First aid"
    And I upload "lib/tests/fixtures/gd-logo.png" file to "File to upload" filemanager
    And I press "Submit document"
    And I should see "Enter the expiration date shown on the document."
    And I set the field "This document never expires" to "1"
    And "#id_expirationdate_year" "css_element" should not be visible
    And I press "Submit document"
    Then I should see "Document submitted for review successfully."
    And I should see "Submitted" in the "First aid" "table_row"
    And "Upload" "link" should not exist in the "First aid" "table_row"

  @javascript
  Scenario: A file that isn't really a PDF is refused
    Given I am on the "Licenses" "documentcompliance activity" page logged in as "student1"
    When I click on "Upload" "link" in the "First aid" "table_row"
    And I upload "mod/documentcompliance/tests/fixtures/not-a-pdf.pdf" file to "File to upload" filemanager
    And I set the field "This document never expires" to "1"
    And I press "Submit document"
    Then I should see "This file can't be opened as a PDF or image."
    And I am on the "Licenses" "documentcompliance activity" page
    And I should see "Not submitted" in the "First aid" "table_row"

  Scenario: A rejection needs a reason, which the student then sees
    Given the following "mod_documentcompliance > documents" exist:
      | activity | user     | documentname | status    |
      | ext1     | student1 | First aid    | submitted |
    And I am on the "Licenses" "documentcompliance activity" page logged in as "teacher1"
    And I click on "View" "link" in the "Sam Student" "table_row"
    When I set the field "Decision" to "Reject"
    And I press "Submit decision"
    Then I should see "Give a reason, so the student knows what to correct."
    And I set the field "Comment" to "The scan is blurred"
    And I press "Submit decision"
    And I should see "Rejected"
    And I am on the "Licenses" "documentcompliance activity" page logged in as "student1"
    And I should see "Rejected" in the "First aid" "table_row"
    And I click on "View" "link" in the "First aid" "table_row"
    And I should see "The scan is blurred"

  Scenario: An approval is finalized and completes the student's document
    Given the following "mod_documentcompliance > documents" exist:
      | activity | user     | documentname | status    |
      | ext1     | student1 | First aid    | submitted |
    And I am on the "Licenses" "documentcompliance activity" page logged in as "teacher1"
    And I click on "View" "link" in the "Sam Student" "table_row"
    When I set the field "Decision" to "Approve"
    And I press "Submit decision"
    And I run all adhoc tasks
    And I am on the "Licenses" "documentcompliance activity" page logged in as "student1"
    Then I should see "Approved" in the "First aid" "table_row"

  Scenario: Students cannot see other students' documents
    Given the following "users" exist:
      | username | firstname | lastname |
      | student2 | Alex      | Other    |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student2 | C1     | student |
    And the following "mod_documentcompliance > documents" exist:
      | activity | user     | documentname | status    |
      | ext1     | student1 | First aid    | submitted |
    When I am on the "Licenses" "documentcompliance activity" page logged in as "student2"
    Then I should not see "Sam Student"
    # The checklist names the document this student still owes, but nothing of the other student's is shown or linked.
    And I should see "Not submitted" in the "First aid" "table_row"
    And "View" "link" should not exist in the "region-main" "region"

  @javascript
  Scenario: A set of two documents is complete only when both are approved
    Given the following "activities" exist:
      | activity      | name         | course | idnumber | requiresignoff | documents | completion | completiononapproval |
      | documentcompliance | EMT document | C1     | emt1     | 1              | EMT, CPR  | 2          | 1                    |
    And the following "mod_documentcompliance > documents" exist:
      | activity | user     | item | documentname | status   |
      | emt1     | student1 | EMT  | EMT          | approved |
    When I am on the "EMT document" "documentcompliance activity" page logged in as "student1"
    Then I should see "Approved" in the "EMT" "table_row"
    And I should see "Not submitted" in the "CPR" "table_row"
    And the "Have all required documents approved" completion condition of "EMT document" is displayed as "todo"
    And I click on "Upload" "link" in the "CPR" "table_row"
    And I should see "Upload: CPR"
    And I upload "lib/tests/fixtures/gd-logo.png" file to "File to upload" filemanager
    And I set the field "This document never expires" to "1"
    And I press "Submit document"
    And I should see "Submitted" in the "CPR" "table_row"
    And I should see "Approved" in the "EMT" "table_row"

  @javascript
  Scenario: A student renews a document early and stays complete until the renewal replaces it
    Given the following "activities" exist:
      | activity      | name         | course | idnumber | requiresignoff | documents | completion | completiononapproval |
      | documentcompliance | CPR document | C1     | cpr1     | 1              | CPR       | 2          | 1                    |
    And the following "mod_documentcompliance > documents" exist:
      | activity | user     | item | documentname | status   | expirationdate  |
      | cpr1     | student1 | CPR  | CPR          | approved | ##now +10 days## |
    When I am on the "CPR document" "documentcompliance activity" page logged in as "student1"
    Then I should see "Expiring" in the "CPR" "table_row"
    And I click on "Upload a new copy" "link" in the "CPR" "table_row"
    And I upload "lib/tests/fixtures/gd-logo.png" file to "File to upload" filemanager
    And I set the field "expirationdate[year]" to "## +2 years ##%Y##"
    And I press "Submit document"
    And I should see "Expiring" in the "CPR" "table_row"
    And I should see "Renewal: Submitted" in the "CPR" "table_row"
    And the "Have all required documents approved" completion condition of "CPR document" is displayed as "done"
    And I am on the "CPR document" "documentcompliance activity" page logged in as "teacher1"
    And I should see "Expiring" in the "region-main" "region"
    And I click on "View" "link" in the "Submitted" "table_row"
    And I set the field "Decision" to "Approve"
    And I press "Submit decision"
    And I run all adhoc tasks
    And I am on the "CPR document" "documentcompliance activity" page logged in as "student1"
    And I should see "Approved" in the "CPR" "table_row"
    And I should see "Replaced" in the "region-main" "region"
    And the "Have all required documents approved" completion condition of "CPR document" is displayed as "done"
