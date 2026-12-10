@mod @mod_praisonslotpoll
Feature: Slot poll JavaScript selection counter, retract modal, and separate groups isolation
  In order to use the slot poll interactively and keep separate groups isolated
  As a student and a teacher
  I need live selection counts, confirmation modals, and group-isolated results

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
      | student2 | Bella     | Beta     | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name        | course | idnumber |
      | Group Alpha | C1     | GA       |
      | Group Beta  | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
      | student2 | GB    |

  @javascript
  Scenario: Student sees live selection counts and cancels then confirms vote retraction in modal
    Given the following "activities" exist:
      | activity        | name                  | intro                           | course | idnumber | section | allowmultiple | allowretract | showresults | slotlabels                      |
      | praisonslotpoll | Interactive Slot Poll | Pick all times that work best.  | C1     | polljs1  | 1       | 1             | 1            | 1           | Morning Session, Afternoon Slot |
    When I am on the "Interactive Slot Poll" "praisonslotpoll activity" page logged in as student1
    Then I should see "0 slot(s) selected"
    When I set the field "Morning Session" to "1"
    Then I should see "1 slot(s) selected"
    When I set the field "Afternoon Slot" to "1"
    Then I should see "2 slot(s) selected"
    When I press "Submit availability"
    Then I should see "Your availability has been saved."
    And "Update my availability" "button" should exist
    And "Retract my votes" "button" should exist
    When I press "Retract my votes"
    And I click on "Cancel" "button" in the "Retract votes" "dialogue"
    Then "Update my availability" "button" should exist
    And I should not see "Your votes have been retracted."
    When I press "Retract my votes"
    And I click on "Retract my votes" "button" in the "Retract votes" "dialogue"
    Then I should see "Your votes have been retracted."
    And "Submit availability" "button" should exist

  Scenario: Separate groups isolate student votes while teacher reviews the report
    Given the following "activities" exist:
      | activity        | name                | intro                         | course | idnumber | section | groupmode | allowmultiple | allowretract | showresults | publishnames | slotlabels                      |
      | praisonslotpoll | Separate Group Poll | Separate groups slot polling. | C1     | pollgrp1 | 1       | 1         | 1             | 1            | 3           | 1            | Morning Session, Afternoon Slot |
    When I am on the "Separate Group Poll" "praisonslotpoll activity" page logged in as student1
    And I set the field "Morning Session" to "1"
    And I press "Submit availability"
    Then I should see "Your availability has been saved."
    And I should see "Sam Student"
    And I should see "1 vote"
    When I am on the "Separate Group Poll" "praisonslotpoll activity" page logged in as student2
    Then I should see "Morning Session"
    And I should not see "Sam Student"
    And I should not see "1 vote"
    When I am on the "Separate Group Poll" "praisonslotpoll activity" page logged in as teacher1
    And I follow "View report"
    Then I should see "Sam Student"
    And I should see "Bella Beta"
    And I should see "Morning Session"
