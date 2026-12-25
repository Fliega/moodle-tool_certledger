@tool @tool_certledger @javascript @accessibility
Feature: Signed files and PIN
  In order to prove what I have learned to people of my choice
  As a learner
  I need signed files and a PIN that shows my name

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And the following "tool_certledger > credentials" exist:
      | user |
      | ada  |

  Scenario: Create, replace and withdraw keys, then download a file
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Signing keys" in site administration
    And the page should meet accessibility standards
    When I press "Create keys"
    Then I should see "New keys were created."
    And the page should meet accessibility standards
    And I press "Replace keys"
    And I should see "Replaced" in the "certledger-keys" "table"
    And I click on "Withdraw" "button" in the "Replaced" "table_row"
    And I should see "This cannot be undone."
    And I press "Continue"
    And I should see "The key was withdrawn."
    And I should see "Withdrawn" in the "certledger-keys" "table"
    And I log out
    And I log in as "ada"
    And I follow "Profile" in the user menu
    And I follow "My credentials"
    And I click on "Signed files for wallets and verifiers" "text"
    And "Download Open Badge (JSON)" "button" should be visible
    And the "Download Open Badge (JSON)" button should download a file with "credentialStatus"
    And I set the field "Full name" to "1"
    And "Download SD-JWT" "button" should be visible
    And the "Download SD-JWT" button should download a file with "~"
    And the page should meet accessibility standards

  Scenario: The name appears only with the PIN
    Given the following config values are set as admin:
      | showname | 2 | tool_certledger |
    And I log in as "ada"
    And I follow "Profile" in the user menu
    And I follow "My credentials"
    And I should see "PIN:"
    And I press "New PIN"
    And I should see "You have a new PIN."
    When I click on "Check" "link" in the ".card" "css_element"
    Then I should not see "Ada Lovelace" in the "certledger-result" "region"
    And the page should meet accessibility standards
    And I set the field "PIN" to "wrong"
    And I press "Show the name"
    And I should see "The PIN is wrong."
    And I should not see "Ada Lovelace" in the "certledger-result" "region"
    And I set the field "PIN" to the PIN of "ada"
    And I press "Show the name"
    And I should see "Ada Lovelace" in the "certledger-result" "region"
