@local @local_studenthub
Feature: Admin setup of the hub
  In order to roll the hub out to my institution
  As an Admin
  I need a status page, blueprints and the Admin view

  Scenario: The status page shows the setup and rolls out a blueprint
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > StudentHub > Status and rollout" in site administration
    Then I should see "Hub switched on"
    And I should see "Roll out blueprints"
    And I click on "Roll out" "link" in the "Student" "table_row"
    And I press "Continue"
    And I should see "The Student blueprint now applies to everyone."

  Scenario: The Admin view prepares the KPIs in the background
    Given I log in as "admin"
    When I visit "/local/studenthub/index.php?view=admin"
    Then I should see "System and compliance health"
    And I should see "The site figures are being calculated by cron"
    And I run all adhoc tasks
    And I reload the page
    And I should see "Active users (7 days)"
