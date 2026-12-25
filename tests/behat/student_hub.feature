@local @local_studenthub @javascript @accessibility
Feature: Student view of the hub
  In order to continue my studies quickly
  As a student
  I need my next activity, my courses and my deadlines on one page

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Lena      | Müller   | student1@example.com |
      | teacher1 | James     | Carter   | teacher1@example.com |
    And the following "courses" exist:
      | fullname                 | shortname | enablecompletion |
      | Grundlagen der Statistik | STAT1     | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | STAT1  | student        |
      | teacher1 | STAT1  | editingteacher |
    And the following "activities" exist:
      | activity | name      | course | completion |
      | page     | Kapitel 1 | STAT1  | 1          |
      | page     | Kapitel 2 | STAT1  | 1          |

  Scenario: The hub shows the student's courses and is accessible
    Given I log in as "student1"
    When I visit "/local/studenthub/index.php"
    Then I should see "Welcome back, Lena"
    And I should see "Continue where you left off"
    And I should see "Grundlagen der Statistik" in the "section[data-widget='course_grid']" "css_element"
    And I should see "Timeline" in the "section[data-widget='student_tabs']" "css_element"
    And I should not see "This widget could not be loaded"
    And I should not see "Needs grading"
    And I should not see "Switch view"
    And the page should meet accessibility standards

  Scenario: A hidden widget stays hidden after a reload
    Given I log in as "student1"
    And I visit "/local/studenthub/index.php"
    And I click on "Customize hub" "checkbox"
    And I click on "Show Learning momentum" "checkbox"
    And I wait until "Saved to profile" "text" exists
    When I reload the page
    Then "section[data-widget='momentum']" "css_element" should not be visible

  Scenario: The locked widget cannot be hidden
    Given I log in as "student1"
    And I visit "/local/studenthub/index.php"
    When I click on "Customize hub" "checkbox"
    Then I should see "Locked by Admin"
    And the "Show Continue where you left off" "checkbox" should be disabled

  Scenario: The Dashboard leads to the hub
    Given I log in as "student1"
    When I visit "/my/"
    Then I should see "Continue where you left off"
    And I should not see "Customise this page"
