@report @report_rubricgrading
Feature: Student identities in the rubric grading report under blind marking
  In order to keep marking anonymous
  As a teacher
  I need the report to hide student identities unless I am allowed to see them

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | manager1 | Manager   | 1        | manager1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | manager1 | C1     | manager        |
      | student1 | C1     | student        |
    And the following "activity" exists:
      | activity                          | assign          |
      | course                            | C1              |
      | name                              | Test assignment |
      | blindmarking                      | 1               |
      | assignfeedback_comments_enabled   | 1               |
      | advancedgradingmethod_submissions | rubric          |
    And the following config values are set as admin:
      | supported_plugins | assign | report_rubricgrading |
    # Admin can view blind details, so the grading table lists the student by name.
    And I log in as "admin"
    And I am on "Course 1" course homepage
    And I go to "Test assignment" advanced grading definition page
    And I set the following fields to these values:
      | Name | Test rubric |
    And I define the following rubric:
      | Spelling | Poor spelling | 1 | Good spelling | 2 |
      | Pictures | No pictures   | 1 | Some pictures | 2 |
    And I press "Save rubric and make it ready"
    And I go to "Student 1" "Test assignment" activity advanced grading page
    And I grade by filling the rubric with:
      | Spelling | 2 | Several spelling mistakes. |
      | Pictures | 1 |                            |
    And I save the advanced grading form
    And I log out

  @javascript
  Scenario: A teacher without view blind details sees a participant number
    Given I am on the "Test assignment" "assign activity" page logged in as "teacher1"
    When I navigate to "Rubric grading report" in current page administration
    Then I should see "Participant"
    And I should not see "Student 1"
    And I should see "Several spelling mistakes."

  @javascript
  Scenario: A manager with view blind details sees the student name
    Given I am on the "Test assignment" "assign activity" page logged in as "manager1"
    When I navigate to "Rubric grading report" in current page administration
    Then I should see "Student 1"
    And I should see "Several spelling mistakes."
