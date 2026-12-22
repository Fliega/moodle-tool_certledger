@tool @tool_certledger @javascript @accessibility @_file_upload
Feature: Issue from a file and share a credential
  In order to show what I have learned
  As a learner
  I need to see and share my credentials

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And the following "courses" exist:
      | fullname      | shortname | enablecompletion |
      | Extinguishers | C1        | 1                |

  Scenario: From the file to the page of the learner
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I follow "New template"
    And I set the field "Name" to "Fire safety"
    And I set the field "Courses to complete" to "Extinguishers"
    And I press "Save changes"
    And I should see "Extinguishers" in the "Fire safety" "table_row"
    And I click on "Edit" "link" in the "Fire safety" "table_row"
    And I press "Save changes"
    And I should see "Extinguishers" in the "Fire safety" "table_row"
    When I navigate to "Plugins > Admin tools > Credential ledger > Issue from a file" in site administration
    And I upload "admin/tool/certledger/tests/fixtures/recipients.csv" file to "File" filemanager
    And I press "Preview"
    Then I should see "Nothing has been issued yet."
    And I should see "No user matches." in the "nobody" "table_row"
    And the page should meet accessibility standards
    And I press "Issue now"
    And I should see "Credentials issued from \"Fire safety\": 1"
    And I log out
    And I log in as "ada"
    And I follow "Profile" in the user menu
    And I follow "My credentials"
    And I should see "Valid" in the ".card" "css_element"
    And the page should meet accessibility standards
    And "Add to LinkedIn" "link" should exist
    And I press "Copy link"
    And I should see "Link copied"
    And I click on "Check" "link" in the ".card" "css_element"
    And I should see "Ada Lovelace" in the "certledger-result" "region"
