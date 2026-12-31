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

  Scenario: A teacher answers a request for more time in the grading queue
    Given the following "activities" exist:
      | activity | name    | course | assignsubmission_onlinetext_enabled | duedate      |
      | assign   | Essay 1 | NET1   | 1                                   | ##tomorrow## |
      | assign   | Essay 2 | NET1   | 1                                   | ##tomorrow## |
    And I log in as "student1"
    And I visit "/local/studenthub/index.php"
    And I click on "Ask for more time: Essay 1 is due" "button"
    And I set the field "Why do you need more time? (optional)" to "I was ill for a week."
    And the page should meet accessibility standards
    And I press "Send"
    And I should see "More time requested until"
    And I click on "Ask for more time: Essay 2 is due" "button"
    And I press "Send"
    And I should not see "Ask for more time" in the "section[data-widget='student_tabs']" "css_element"
    When I am on the "Homepage" page logged in as "teacher1"
    And I visit "/local/studenthub/index.php?view=teacher"
    Then I should see "Requests for more time"
    And I should see "I was ill for a week."
    And the page should meet accessibility standards
    And I click on "Approve: Lena Müller, Essay 1" "button"
    And I should see "Approved until"
    And I should not see "I was ill for a week."
    And I click on "Decline: Lena Müller, Essay 2" "button"
    And I should see "Decline the request of Lena Müller?"
    And I click on "Decline" "button" in the "Decline" "dialogue"
    And I should not see "Requests for more time"
    And I am on the "Homepage" page logged in as "student1"
    And I visit "/local/studenthub/index.php?view=student"
    And I should see "Extended"
    And I should see "Your request for more time was declined."
    And I am on the "Essay 1" "assign activity" page
    And I should see "Extension due date"

  Scenario: A course without requests for more time
    Given the following "activities" exist:
      | activity | name    | course | assignsubmission_onlinetext_enabled | duedate      |
      | assign   | Essay 1 | NET1   | 1                                   | ##tomorrow## |
    And I am on the "NET1" "course editing" page logged in as "teacher1"
    And I expand all fieldsets
    And I set the field "Requests for more time" to "No"
    And I press "Save and display"
    When I am on the "Homepage" page logged in as "student1"
    And I visit "/local/studenthub/index.php"
    Then I should see "Essay 1 is due"
    And I should not see "Ask for more time"
