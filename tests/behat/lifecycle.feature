@tool @tool_certledger @javascript @accessibility
Feature: Expiry, credits and legal hold
  In order to meet the rules of regulators
  As an administrator
  I need to control how long credentials and their data are kept

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |

  Scenario: Set up renewal
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I follow "New template"
    And I set the field "Name" to "Fire safety"
    And I expand all fieldsets
    And I set the field "Grace period (days)" to "30"
    And I set the field "Reset courses for renewal" to "1"
    When I press "Save changes"
    Then I should see "This has no effect, as the credentials never expire."
    And I set the following fields to these values:
      | Valid for (days)              | 365 |
      | Renewal before expiry (days)  | 60  |
      | Reset courses for renewal     | 0   |
    And I press "Save changes"
    And I should see "Grace period: 30 days" in the "Fire safety" "table_row"
    And I should see "Renewal: 60 days before expiry" in the "Fire safety" "table_row"
    And the page should meet accessibility standards

  Scenario: Credits and legal hold
    Given the following "tool_certledger > credentials" exist:
      | user |
      | ada  |
    When I am on the "tool_certledger > Credits" page logged in as "admin"
    Then I should see "1.5" in the "Ada Lovelace" "table_row"
    And the page should meet accessibility standards
    And I am on the "tool_certledger > Ledger" page
    And I click on "Place legal hold" "link" in the "Fire safety" "table_row"
    And I set the field "Internal note" to "Case 17"
    And I press "Place legal hold"
    And I should see "Legal hold" in the "Fire safety" "table_row"
    And the page should meet accessibility standards
    And I click on "End legal hold" "link" in the "Fire safety" "table_row"
    And I should see "Case 17"
    And I press "End legal hold"
    And I should see "The legal hold has ended."
    And I log out
    And I am on the "tool_certledger > My credentials" page logged in as "ada"
    And I should see "1.5" in the "#certledger-years" "css_element"
    And the page should meet accessibility standards
