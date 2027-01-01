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

  Scenario: A tutor in separate groups sees and answers only the own group, whatever chat groups there are
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | tutor1   | Amina     | Diallo   | tutor1@example.com   |
      | student2 | Tomás     | O'Brien  | student2@example.com |
    And the following "courses" exist:
      | fullname      | shortname | groupmode | groupmodeforce |
      | Field methods | FIELD     | 1         | 1              |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | tutor1   | FIELD  | teacher |
      | student1 | FIELD  | student |
      | student2 | FIELD  | student |
    And the following "groups" exist:
      | name      | course | idnumber | participation |
      | North     | FIELD  | north    | 1             |
      | Excursion | FIELD  | chat     | 0             |
    And the following "group members" exist:
      | user     | group |
      | tutor1   | north |
      | student1 | north |
      | tutor1   | chat  |
      | student2 | chat  |
    And the following "activities" exist:
      | activity | name      | course | assignsubmission_onlinetext_enabled | submissiondrafts | duedate      |
      | assign   | Soil data | FIELD  | 1                                   | 0                | ##tomorrow## |
    And the following "mod_assign > submissions" exist:
      | assign    | user     | onlinetext |
      | Soil data | student1 | Sand, n>30 |
      | Soil data | student2 | Clay, n<30 |
    And I am on the "Homepage" page logged in as "student2"
    And I visit "/local/studenthub/index.php"
    When I am on the "Homepage" page logged in as "tutor1"
    And I visit "/local/studenthub/index.php?view=teacher"
    Then I should see "Soil data" in the "section[data-widget='grading_queue']" "css_element"
    And I should see "1 waiting" in the "section[data-widget='grading_queue']" "css_element"
    And I should see "1 students" in the "section[data-widget='course_insights']" "css_element"

  Scenario: A message to inactive students survives the end of the login
    Given I log in as "teacher1"
    And I visit "/local/studenthub/index.php?view=teacher"
    And I click on "Message students" "button"
    And I set the field "Message" to "Shall we talk about A & B on Monday?"
    And I open a tab named "Second" on the "Homepage" page
    And I log out
    And I switch to the main window
    When I press "Send"
    Then I should see "You are no longer logged in, so this did not work."
    And the field "Message" matches value "Shall we talk about A & B on Monday?"
    And I switch to "Second" tab
    And I log in as "teacher1"
    And I switch to the main window
    And I press "Send"
    And I should see "1 messages sent."
    And I should not see "Shall we talk about A & B on Monday?"
    And I am on the "Homepage" page logged in as "student1"
    And I visit "/message/index.php"
    And I should see "Shall we talk about A & B on Monday?"
