@tool @tool_certledger @javascript @accessibility
Feature: Approve credentials in several stages
  In order to issue only credentials that were checked
  As a manager
  I need others to approve them first

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email             |
      | ada      | Ada       | Lovelace | ada@example.com   |
      | bob      | Bob       | Babbage  | bob@example.com   |
      | tess     | Tess      | Teacher  | tess@example.com  |
      | max      | Max       | Manager  | max@example.com   |
    And the following "courses" exist:
      | fullname      | shortname | enablecompletion |
      | Extinguishers | C1        | 1                |
    And the following "course enrolments" exist:
      | user | course | role           |
      | tess | C1     | editingteacher |
    And the following "role assigns" exist:
      | user | role    | contextlevel | reference |
      | max  | manager | System       |           |
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I follow "New template"
    And I set the field "Name" to "Fire safety"
    And I set the field "Courses to complete" to "Extinguishers"
    And I set the field "Approval stage 1" to "Teacher"
    And I press "Add a stage"
    And I set the field "Approval stage 2" to "Manager"
    And I press "Save changes"
    And I should see "Manager" in the "Fire safety" "table_row"
    And I navigate to "Plugins > Admin tools > Credential ledger > Issue credential" in site administration
    And I set the field "Recipient" to "Ada Lovelace"
    And I expand all fieldsets
    And I set the field "ID of the session" to "S-1"
    And I press "Issue credential"
    And I should see "It will be issued once it is approved."
    And I log out

  Scenario: Two stages lead to a credential
    Given I log in as "tess"
    And I follow "Profile" in the user menu
    And I follow "Approvals"
    And I should see "1 of 2: Teacher" in the "Ada Lovelace" "table_row"
    And the page should meet accessibility standards
    When I click on "Details" "link" in the "Ada Lovelace" "table_row"
    And I should see "S-1" in the "certledger-request" "region"
    And the page should meet accessibility standards
    And I press "Approve"
    Then I should see "The next stage has to approve now."
    And I should see "No requests."
    And I log out
    And I log in as "max"
    And I am on the "tool_certledger > Approvals" page
    And I click on "Select the request for Ada Lovelace" "checkbox"
    And I press "Approve selected"
    And I should see "Requests approved: 1"
    And I follow "All requests"
    And I should see "Approved" in the "Ada Lovelace" "table_row"
    And I am on the "tool_certledger > Ledger" page
    And I should see "Proctoring: S-1" in the "Fire safety" "table_row"
    And I click on "Approval" "link" in the "Fire safety" "table_row"
    And I should see "Tess Teacher" in the "certledger-decisions" "table"
    And the page should meet accessibility standards

  Scenario: A refusal needs a reason, which the learner does not see
    Given I log in as "tess"
    And I am on the "tool_certledger > Approvals" page
    And I click on "Details" "link" in the "Ada Lovelace" "table_row"
    When I press "Reject"
    Then I should see "Say why you reject it."
    And I set the field "Internal note" to "Was not there"
    And I press "Reject"
    And I should see "The request was rejected."
    And I log out
    And I log in as "ada"
    And I am on the "tool_certledger > My credentials" page
    And I should see "Not approved" in the "#certledger-requests" "css_element"
    And I should not see "Was not there"
    And the page should meet accessibility standards
