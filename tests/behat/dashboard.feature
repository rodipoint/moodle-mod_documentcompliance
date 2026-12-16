@mod @mod_documentcompliance
Feature: Reviewers manage documents across courses from the dashboard
  In order to keep on top of submissions in every course I teach
  As a teacher
  I need one page listing my students' documents, with bulk approval, reports and exports

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Student  | student1@example.com |
      | student2 | Alex      | Other    | student2@example.com |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
      | Course 2 | C2        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | teacher1 | C1     | teacher |
      | student2 | C2     | student |
    And the following "activities" exist:
      | activity      | name      | course | idnumber | documents |
      | documentcompliance | Licenses  | C1     | ext1     | First aid |
      | documentcompliance | Clearance | C2     | ext2     | Police    |
    And the following "mod_documentcompliance > documents" exist:
      | activity | user     | documentname | status    |
      | ext1     | student1 | First aid    | submitted |
      | ext2     | student2 | Police       | submitted |

  Scenario: A teacher sees only their own courses and approves in bulk
    Given I log in as "teacher1"
    When I click on "Document Compliance" "link" in the ".primary-navigation" "css_element"
    Then I should see "Document Compliance dashboard"
    And I should see "Sam Student"
    And I should not see "Alex Other"
    And I set the field with xpath "//input[@name='documentids[]']" to "1"
    And I press "Approve selected"
    And I should see "Documents approved: 1."
    And "Sam Student" "table_row" should not exist

  @javascript
  Scenario: A site manager approves everything listed with the select-all box
    Given I log in as "admin"
    And I click on "Document Compliance" "link" in the ".primary-navigation" "css_element"
    When I click on ".mod-documentcompliance-dashboard-table thead input[type=checkbox]" "css_element"
    And I press "Approve selected"
    Then I should see "Documents approved: 2."

  Scenario: A site manager sees every course
    Given I log in as "admin"
    When I click on "Document Compliance" "link" in the ".primary-navigation" "css_element"
    Then I should see "Sam Student"
    And I should see "Alex Other"

  Scenario: Students have no dashboard
    When I log in as "student1"
    Then "Document Compliance" "link" should not exist in the ".primary-navigation" "css_element"

  Scenario: A teacher lists documents that students have not submitted
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student3 | Nina      | Newcomer | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student3 | C1     | student |
    And I log in as "teacher1"
    And I click on "Document Compliance" "link" in the ".primary-navigation" "css_element"
    And "Nina Newcomer" "table_row" should not exist
    When I set the field "Submitted" to ""
    And I set the field "Not submitted" to "1"
    And I press "Apply"
    Then I should see "Not submitted" in the "Nina Newcomer" "table_row"
    And "Review" "link" should not exist in the "Nina Newcomer" "table_row"
    And I should see "Documents not submitted: 1"
    And "Sam Student" "table_row" should not exist
    And "Download files (ZIP)" "button" should not exist

  Scenario: Downloads are offered below the list, with one choice of PDF
    Given I log in as "teacher1"
    When I click on "Document Compliance" "link" in the ".primary-navigation" "css_element"
    Then "Download list" "button" should appear after "Approve selected" "button"
    And "Download PDF" "button" should appear after "Download list" "button"
    And "Download files (ZIP)" "button" should appear after "Download PDF" "button"
    And the "Group PDF report by" select box should contain "By course"
    And the field "Include document images" matches value ""
    And "Include document images" "field" should appear before "Approve selected" "button"
    And the "Format" select box should not contain "Portable Document Format (.pdf)"

  Scenario: A teacher picks one of their own students from a list
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student3 | Nina      | Newcomer | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student3 | C1     | student |
    And I log in as "teacher1"
    And I click on "Document Compliance" "link" in the ".primary-navigation" "css_element"
    And the "Student" select box should contain "Sam Student"
    And the "Student" select box should not contain "Alex Other"
    And the "Student" select box should not contain "Terry Teacher"
    When I set the field "Student" to "Nina Newcomer"
    And I set the field "Not submitted" to "1"
    And I press "Apply"
    Then the field "Student" matches value "Nina Newcomer"
    And I should see "Documents not submitted: 1"
    And "Sam Student" "table_row" should not exist
