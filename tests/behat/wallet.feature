@tool @tool_certledger @javascript @accessibility
Feature: Wallets and smartcards
  In order to have my credentials with me
  As a learner
  I need to add them to a wallet

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And the following "tool_certledger > credentials" exist:
      | user |
      | ada  |

  Scenario: Make an offer for a digital identity wallet
    Given credentials can be added to wallets
    And I am on the "tool_certledger > My credentials" page logged in as "ada"
    When I click on "Add to a wallet" "link" in the ".card" "css_element"
    Then "Add to Apple Wallet" "button" should be visible
    And the "Add to Apple Wallet" button should download a file with "pass.json"
    And "Add to Google Wallet" "button" should be visible
    And the page should meet accessibility standards
    And I press "Show the code"
    And I should see "PIN:" in the "#certledger-offer" "css_element"
    And "#certledger-offer [alt='QR code for your wallet']" "css_element" should be visible
    And "Open the wallet on this device" "link" should be visible
    And the page should meet accessibility standards
    And I press "Make a new code"
    And I should see "PIN:" in the "#certledger-offer" "css_element"

  Scenario: Without wallets there is no button
    When I am on the "tool_certledger > My credentials" page logged in as "ada"
    Then I should see "Fire safety"
    And I should not see "Add to a wallet"

  Scenario: Administrators see the state of the wallets and the form for smartcards
    Given credentials can be added to wallets
    When I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Signing keys" in site administration
    Then I should see "pass.com.example.credentials" in the "#certledger-wallets" "css_element"
    And I should see "wallet@example.com" in the "#certledger-wallets" "css_element"
    And the page should meet accessibility standards
    And I am on the "tool_certledger > Cards" page
    And the field "Template" matches value "Fire safety"
    And "Download" "button" should be visible
    And the page should meet accessibility standards
