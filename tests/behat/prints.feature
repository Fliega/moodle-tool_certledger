@tool @tool_certledger @javascript @accessibility
Feature: Printed copies
  In order to give people a credential on paper
  As an administrator
  I need to order copies from a print service

  Scenario: Order a printed copy and cancel the order
    Given the following "users" exist:
      | username | firstname | lastname | email           | address      | city   | country |
      | ada      | Ada       | Lovelace | ada@example.com | 12 St James  | London | GB      |
    And the following "tool_certledger > credentials" exist:
      | user |
      | ada  |
    When I am on the "tool_certledger > Ledger" page logged in as "admin"
    Then I should not see "Order printed copy"
    And I am on the "tool_certledger > Connections" page
    And I follow "New connection"
    And I set the field "Way" to "Print service"
    And I should not see "Send name and email address"
    And I set the following fields to these values:
      | Name    | Paper Works              |
      | Address | https://localhost/orders |
    And I press "Save changes"
    And I should see "whsec_"
    And the page should meet accessibility standards
    And I am on the "tool_certledger > Ledger" page
    And I click on "Order printed copy" "link" in the "Ada Lovelace" "table_row"
    And I should see "will be printed by Paper Works"
    And the field "Name on the parcel" matches value "Ada Lovelace"
    And the page should meet accessibility standards
    And I set the following fields to these values:
      | Copies         | 2                           |
      | Postal address | 12 St James's Square London |
    And I press "Order printed copy"
    And I should see "The order will be sent the next time cron runs."
    And I should see "Waiting" in the "Ada Lovelace" "table_row"
    And I should see "12 St James's Square London" in the "Ada Lovelace" "table_row"
    And the page should meet accessibility standards
    And I click on "Cancel order" "button" in the "Ada Lovelace" "table_row"
    And I should see "Cancelled" in the "Ada Lovelace" "table_row"
    And I should not see "12 St James's Square London"
