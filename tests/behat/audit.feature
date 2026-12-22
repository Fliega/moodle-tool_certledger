@tool @tool_certledger @javascript @accessibility
Feature: Alerts and binder for auditors
  In order to notice problems and to prove that credentials are correct
  As a manager
  I need alerts and a file for auditors

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
      | mia      | Mia       | Manager  | mia@example.com |
    And the following "system role assigns" exist:
      | user | role    |
      | mia  | manager |
    And the following "tool_certledger > templates" exist:
      | name        |
      | Fire safety |

  Scenario: See an alert and close it
    When I am on the "tool_certledger > Alerts" page logged in as "mia"
    Then I should see "There are no alerts."
    And I should see "Never"
    And the page should meet accessibility standards
    And there is an alert that "admin" issued "300" credentials
    And there is an alert that "mia" issued "200" credentials
    And I run the scheduled task "\tool_certledger\task\check_ledger"
    And I reload the page
    And I should see "Admin User issued 300 credentials within an hour."
    And "Close alert" "button" should not exist in the "Mia Manager issued 200 credentials" "table_row"
    And the page should meet accessibility standards
    And I press "Close alert"
    And I should see "The alert is closed."
    And I should see "Mia Manager" in the "Admin User issued 300 credentials" "table_row"
    And "Close alert" "button" should not exist in the "Admin User issued 300 credentials" "table_row"
    And the page should meet accessibility standards

  Scenario: Ask for a binder
    Given the following "tool_certledger > credentials" exist:
      | user | template    |
      | ada  | Fire safety |
    When I am on the "tool_certledger > Binder" page logged in as "mia"
    Then I should see "Auditors can check it without access to this site."
    And the page should meet accessibility standards
    And I set the following fields to these values:
      | Issued from  | ## 1 January 2026 ## |
      | Issued until | ## 1 January 2025 ## |
    And I press "Download"
    And I should see "This date has to be after the first one."
    And the page should meet accessibility standards
