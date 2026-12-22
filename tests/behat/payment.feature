@tool @tool_certledger @javascript @accessibility
Feature: Paid renewal
  In order to cover the cost of a renewal
  As an administrator
  I need holders to pay before they get the next credential

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |

  Scenario: Set a fee for renewal
    Given the following "core_payment > payment accounts" exist:
      | name     | gateways |
      | Training | paypal   |
    And the following "tool_certledger > templates" exist:
      | name        | validitydays |
      | Fire safety | 365          |
    When I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I click on "Edit" "link" in the "Fire safety" "table_row"
    And I expand all fieldsets
    And I set the field "Fee for renewal" to "25"
    And I press "Save changes"
    Then I should see "There is no time in which the fee could be paid."
    And I set the following fields to these values:
      | Renewal before expiry (days) | 60       |
      | Currency                     | Euro     |
      | Payment account              | Training |
    And I press "Save changes"
    And I should see "Fee for renewal:" in the "Fire safety" "table_row"
    And I should see "25.00" in the "Fire safety" "table_row"
    And the page should meet accessibility standards

  Scenario: Pay for a renewal
    Given the following "tool_certledger > paid templates" exist:
      | name        | validitydays | renewaldays |
      | Fire safety | 30           | 30          |
    And the following "tool_certledger > credentials" exist:
      | user | template    |
      | ada  | Fire safety |
    And the following "tool_certledger > approval stages" exist:
      | template    | role    |
      | Fire safety | manager |
    When I am on the "tool_certledger > My credentials" page logged in as "ada"
    Then I should see "You can renew this credential now. The renewal costs"
    And I should see "25.00"
    And the page should meet accessibility standards
    And I press "Pay for renewal"
    And I should see "PayPal" in the "Select payment type" "dialogue"
    And I should see "25.00" in the "Select payment type" "dialogue"
    And the following "tool_certledger > renewal payments" exist:
      | user |
      | ada  |
    And I reload the page
    And I should see "The renewal is paid."
    And I should not see "Pay for renewal"
    And I log out
    And I am on the "tool_certledger > Payments" page logged in as "admin"
    And I should see "Waiting" in the "Ada Lovelace" "table_row"
    And the page should meet accessibility standards
    And I click on "Mark as refunded" "button" in the "Ada Lovelace" "table_row"
    And I should see "The payment is marked as refunded."
    And I should see "Refunded" in the "Ada Lovelace" "table_row"
    And "Mark as refunded" "button" should not exist
