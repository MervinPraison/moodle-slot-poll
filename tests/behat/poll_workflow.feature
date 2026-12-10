@mod @mod_praisonslotpoll
Feature: Slot poll voting, retraction, reporting, and confirmation workflow
  In order to schedule a meeting time that works for course participants
  As a teacher and a student
  I need to vote on candidate slots, review the report, and confirm the winning slot

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: Teacher creates poll, student votes and retracts, teacher reviews report and confirms slot
    Given the following "activities" exist:
      | activity        | name            | intro                            | course | idnumber | section | allowmultiple | allowretract | showresults | slotlabels                       |
      | praisonslotpoll | Team Sync Poll  | Choose all slots that work best. | C1     | poll1    | 1       | 1             | 1            | 1           | Morning Session, Afternoon Slot  |
    When I am on the "Team Sync Poll" "praisonslotpoll activity" page logged in as student1
    Then I should see "Morning Session"
    And I should see "Afternoon Slot"
    And I set the field "Morning Session" to "1"
    And I press "Submit availability"
    Then I should see "Your availability has been saved."
    And "Update my availability" "button" should exist
    And "Retract my votes" "button" should exist
    When I press "Retract my votes"
    Then I should see "Your votes have been retracted."
    And "Submit availability" "button" should exist
    When I set the field "Afternoon Slot" to "1"
    And I press "Submit availability"
    Then I should see "Your availability has been saved."
    When I am on the "Team Sync Poll" "praisonslotpoll activity" page logged in as teacher1
    And I follow "View report"
    Then I should see "Sam Student"
    And I should see "Afternoon Slot"
    When I follow "Back to poll"
    And I set the field "Confirmation note" to "Please bring your sprint demo slides."
    And I press "Confirm slot"
    Then I should see "The selected time slot has been confirmed."
    And I should see "Confirmed time slot"
    And I should see "Please bring your sprint demo slides."
    And I should see "Download calendar invite (.ics)"
    When I am on the "Team Sync Poll" "praisonslotpoll activity" page logged in as student1
    Then I should see "Confirmed time slot"
    And I should see "Afternoon Slot"
    And I should see "Please bring your sprint demo slides."
    And I should see "Download calendar invite (.ics)"
    And "Submit availability" "button" should not exist
    And "Update my availability" "button" should not exist
    And "Retract my votes" "button" should not exist
