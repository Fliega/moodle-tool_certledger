@tool @tool_certledger @javascript @accessibility
Feature: Tenants
  In order to issue credentials for other organisations
  As an administrator
  I need to manage tenants and their prepaid credentials

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
      | bob      | Bob       | Builder  | bob@example.com |

  Scenario: Issue in the name of a tenant until the quota is used up
    Given the following "tool_certledger > templates" exist:
      | name        |
      | Fire safety |
    When I am on the "tool_certledger > Tenants" page logged in as "admin"
    And I follow "New tenant"
    And I set the following fields to these values:
      | Name    | Example Academy |
      | Website | example.com     |
      | Colour  | #0f6cbf         |
    And I press "Save changes"
    Then I should see "Enter a complete address"
    And I set the field "Website" to "https://example.com"
    And I press "Save changes"
    And I should see "Unlimited" in the "Example Academy" "table_row"
    And the page should meet accessibility standards
    And I click on "Quota" "link" in the "Example Academy" "table_row"
    And I set the following fields to these values:
      | Limited to prepaid credentials | 1          |
      | Add credentials                | 1          |
      | Reference                      | Invoice 17 |
    And I press "Save changes"
    And I should see "Prepaid credentials left: 1"
    And I should see "+1" in the "Invoice 17" "table_row"
    And the page should meet accessibility standards
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I click on "Edit" "link" in the "Fire safety" "table_row"
    And I set the field "Issuer" to "Example Academy"
    And I press "Save changes"
    And I should see "Example Academy" in the "Fire safety" "table_row"
    And I am on the "tool_certledger > Issue" page
    And I set the field "Recipient" to "Ada Lovelace"
    And I press "Issue credential"
    And I should see "Example Academy" in the "#certledger-result" "css_element"
    And the page should meet accessibility standards
    And I am on the "tool_certledger > Issue" page
    And I set the field "Recipient" to "Bob Builder"
    And I press "Issue credential"
    And I should see "The prepaid credentials of this issuer are used up."
    And I am on the "tool_certledger > Tenants" page
    And I should see "Used up" in the "Example Academy" "table_row"
    And the page should meet accessibility standards
