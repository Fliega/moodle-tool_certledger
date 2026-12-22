@tool @tool_certledger @javascript @accessibility
Feature: Connections to other systems
  In order to keep other systems up to date
  As an administrator
  I need to set up connections and see whether they work

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |

  Scenario: Set up a webhook that cannot be reached
    When I am on the "tool_certledger > Connections" page logged in as "admin"
    And I should see "There are no connections."
    And I follow "New connection"
    And the page should meet accessibility standards
    And I set the following fields to these values:
      | Name    | HR system             |
      | Address | http://localhost/hook |
    And I press "Save changes"
    Then I should see "Enter a complete address that starts with https://."
    And I set the field "Address" to "https://localhost/hook"
    And I press "Save changes"
    And I should see "whsec_"
    And I should see "Nothing was sent in the last 30 days."
    And the page should meet accessibility standards
    And I press "Send test message"
    And I should see "The other system did not accept the data"
    And I should not see "whsec_"
    And the following "tool_certledger > credentials" exist:
      | user |
      | ada  |
    And I run the scheduled task "\tool_certledger\task\send_webhooks"
    And I am on the "tool_certledger > Connections" page
    And I should see "Waiting: 1" in the "HR system" "table_row"
    And the page should meet accessibility standards
    And I click on "Details" "link" in the "HR system" "table_row"
    And I should see "Next attempt" in the "Issued" "table_row"
    And the page should meet accessibility standards
    And I press "Replace secret"
    And I press "Continue"
    And I should see "whsec_"
    And I press "Delete connection"
    And I press "Continue"
    And I should see "There are no connections."

  Scenario: Files for a regulator start with older credentials
    When I am on the "tool_certledger > Connections" page logged in as "admin"
    And I follow "New connection"
    And I should not see "Start with older credentials"
    And I set the field "Way" to "Files by https"
    And I should not see "Send name and email address"
    And I set the following fields to these values:
      | Name                         | Safety board             |
      | Address                      | https://localhost/upload |
      | Start with older credentials | 1                        |
    And I press "Save changes"
    Then I should see "Last file sent"
    And I should see "Files by https"

  Scenario: ESCO terms are shown to the public
    Given the following "tool_certledger > templates" exist:
      | name        |
      | Fire safety |
    When I am on the "tool_certledger > Connections" page logged in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I click on "Edit" "link" in the "Fire safety" "table_row"
    And I expand all fieldsets
    And I set the following fields to these values:
      | ESCO skills and occupations | fire safety |
      | EQF level                   | 4           |
    And I press "Save changes"
    Then I should see "This line is not an address from ESCO"
    And I set the field "ESCO skills and occupations" to "http://data.europa.eu/esco/skill/1234 fire safety regulations"
    And I press "Save changes"
    And I am on the "tool_certledger > Issue" page
    And I set the field "Recipient" to "Ada Lovelace"
    And I press "Issue credential"
    And "fire safety regulations" "link" should exist in the "#certledger-result" "css_element"
    And I should see "EQF level" in the "#certledger-result" "css_element"
    And the page should meet accessibility standards
