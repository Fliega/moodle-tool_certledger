@tool @tool_certledger @javascript
Feature: Who may see and change credentials
  In order to trust the ledger
  As a learner
  I need others to see and do only what their role allows

  Background:
    Given the following "users" exist:
      | username | firstname  | lastname  | email             |
      | ada      | Ann & Bo   | O'Neill   | ada@example.com   |
      | bob      | Bob        | Babbage   | bob@example.com   |
      | tina     | Tina       | Tutor     | tina@example.com  |
      | max      | Max        | Manager   | max@example.com   |
    And the following "role assigns" exist:
      | user | role    | contextlevel | reference |
      | max  | manager | System       |           |
    And the following "tool_certledger > templates" exist:
      | name          | description      |
      | Gas & "steam" | Leaks <5 % found |
    And the following "tool_certledger > credentials" exist:
      | user | template      |
      | ada  | Gas & "steam" |

  Scenario: A manager without rights for the site configuration revokes, and the learner reads no internal note
    Given I log in as "max"
    And I am on the "tool_certledger > Ledger" page
    And I should see "Gas & \"steam\"" in the "#region-main" "css_element"
    When I open the "revoke" page of the credential of "ada"
    And I should see "Ann & Bo O'Neill"
    And I set the field "Reason" to "Obtained by deception"
    And I set the field "Internal note" to "Score <50 %, copied from Bob"
    And I press "Revoke credential"
    Then I should see "Revoked" in the "Ann & Bo O'Neill" "table_row"
    And I reload the page
    And I should see "Revoked" in the "Ann & Bo O'Neill" "table_row"
    And I log out
    And I log in as "ada"
    And I am on the "tool_certledger > My credentials" page
    And I should see "Revoked" in the ".card" "css_element"
    And I should see "Gas & \"steam\"" in the ".card" "css_element"
    And I should see "Leaks <5 % found"
    And I should not see "copied from Bob"

  Scenario: A visitor without an account sees the state, but not the internal note
    Given I open the "verify" page of the credential of "ada"
    And I should see "Gas & \"steam\""
    And I should see "Valid"
    And I log in as "max"
    And I open the "revoke" page of the credential of "ada"
    And I set the field "Internal note" to "Case 17"
    And I press "Revoke credential"
    And I log out
    When I open the "verify" page of the credential of "ada"
    Then I should see "Revoked"
    And I should not see "Case 17"
    And I should not see "ada@example.com"

  Scenario Outline: People without the right do not get to the pages of the ledger
    Given I log in as "<user>"
    And I am on the "tool_certledger > My credentials" page
    And I should see "You have no credentials yet."
    And I should not see "steam"
    Then the "<page>" page of the credential ledger is refused without showing "O'Neill"

    Examples:
      | user | page     |
      | bob  | Ledger   |
      | bob  | Issue    |
      | tina | Prints   |
      | tina | Payments |

  Scenario Outline: After a long break people log in and are back at the form, and nothing has changed
    Given I log in as "max"
    And I open the "<page>" page of the credential of "ada"
    And I set the field "<field>" to "Too late"
    When the session of "max" ends for the credential ledger
    And I press "<button>"
    And I set the field "Username" to "max"
    And I set the field "Password" to "max"
    And I press "Log in"
    Then the field "<field>" does not match value "Too late"
    And I should see "<shown>" in the "#region-main" "css_element"
    And I am on the "tool_certledger > Ledger" page
    And I should see "Valid" in the "Ann & Bo O'Neill" "table_row"
    And I should not see "Too late"

    Examples:
      | page     | field         | button            | shown             |
      | revoke   | Internal note | Revoke credential | Ann & Bo          |
      | hold     | Internal note | Place legal hold  | Ann & Bo          |
      | template | Description   | Save changes      | Edit template     |
