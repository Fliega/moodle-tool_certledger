@tool @tool_certledger @javascript
Feature: Approve only the learners of the own groups
  In order to decide on people I know
  As a non-editing teacher
  I need to see only requests from my groups

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email            |
      | ada      | Ada       | Lovelace | ada@example.com  |
      | bob      | Bob       | Babbage  | bob@example.com  |
      | tina     | Tina      | Tutor    | tina@example.com |
      | nora     | Nora      | Nogroup  | nora@example.com |
      | ed       | Ed        | Editor   | ed@example.com   |
    And the following "courses" exist:
      | fullname      | shortname | enablecompletion | groupmode | groupmodeforce |
      | Extinguishers | C1        | 1                | 1         | 1              |
    And the following "course enrolments" exist:
      | user | course | role           |
      | ada  | C1     | student        |
      | bob  | C1     | student        |
      | tina | C1     | teacher        |
      | nora | C1     | teacher        |
      | ed   | C1     | editingteacher |
    And the following "groups" exist:
      | name       | course | idnumber | participation |
      | Shift "A"  | C1     | GA       | 1             |
      | Shift B    | C1     | GB       | 1             |
      | Newsletter | C1     | GN       | 0             |
    And the following "group members" exist:
      | user | group |
      | ada  | GA    |
      | bob  | GB    |
      | tina | GA    |
      | ada  | GN    |
      | bob  | GN    |
      | tina | GN    |
      | nora | GN    |
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I follow "New template"
    And I set the field "Name" to "Fire & smoke"
    And I set the field "Courses to complete" to "Extinguishers"
    And I set the field "Approval stage 1" to "Non-editing teacher"
    And I press "Save changes"
    And I am on the "tool_certledger > Issue" page
    And I set the field "Recipient" to "Ada Lovelace"
    And I press "Issue credential"
    And I am on the "tool_certledger > Issue" page
    And I set the field "Recipient" to "Bob Babbage"
    And I press "Issue credential"
    And I log out

  Scenario: The tutor of a group decides, and the same request in a second tab is closed
    Given I log in as "tina"
    And I am on the "tool_certledger > Approvals" page
    And I should see "Ada Lovelace"
    And I should not see "Bob Babbage"
    And I click on "Details" "link" in the "Ada Lovelace" "table_row"
    And I open the same page of the credential ledger in a second tab
    And I press "Approve"
    And I should see "No requests."
    When I switch to the main tab
    And I press "Approve"
    Then I should see "Approved" in the "certledger-request" "region"
    And "Approve" "button" should not exist
    And I log out
    And I log in as "ada"
    And I am on the "tool_certledger > My credentials" page
    And I should see "Fire & smoke" in the ".card" "css_element"

  Scenario: A group for messages alone gives nobody a view of the others
    When I log in as "nora"
    And I am on the "tool_certledger > Approvals" page
    Then I should not see "Ada Lovelace"
    And I should not see "Bob Babbage"
