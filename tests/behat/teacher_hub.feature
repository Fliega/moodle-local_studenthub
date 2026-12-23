@local @local_studenthub @javascript @accessibility
Feature: Teacher view of the hub
  In order to grade on time and reach students who fall behind
  As a teacher
  I need a grading queue and engagement figures across my courses

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | James     | Carter   | teacher1@example.com |
      | student1 | Lena      | Müller   | student1@example.com |
    And the following "courses" exist:
      | fullname             | shortname |
      | Advanced Networking  | NET1      |
      | Ethik der KI         | ETH1      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | NET1   | editingteacher |
      | teacher1 | ETH1   | student        |
      | student1 | NET1   | student        |
    And the following "activities" exist:
      | activity | name           | course | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | Laborbericht 2 | NET1   | 1                                   | 0                |
    And the following "mod_assign > submissions" exist:
      | assign         | user     | onlinetext  |
      | Laborbericht 2 | student1 | Mein Bericht |

  Scenario: The grading queue lists submitted work and a hybrid user can switch views
    Given I log in as "teacher1"
    When I visit "/local/studenthub/index.php?view=teacher"
    Then I should see "Needs grading"
    And I should see "Laborbericht 2"
    And I should see "Course management and insights"
    And I should see "Student" in the ".lsh-switcher" "css_element"
    And the page should meet accessibility standards
    And I follow "Student"
    And I should see "Continue where you left off"
