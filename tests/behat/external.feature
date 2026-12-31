@tool @tool_certledger @javascript @accessibility @_file_upload
Feature: Keep credentials from other issuers
  In order to have all my certificates in one place
  As a learner
  I need to add those I got elsewhere

  Scenario: From the learner to the reviewer and back
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And I log in as "ada"
    And I am on the "tool_certledger > My credentials" page
    And I follow "Add external credential"
    And I set the following fields to these values:
      | Name                      | Crane licence     |
      | Issuer                    | Example Institute |
      | Number of the certificate | K-17, <5 t        |
    And I press "Save changes"
    And I should see "Choose a file."
    And the page should meet accessibility standards
    And I upload "admin/tool/certledger/tests/fixtures/certificate.png" file to "Certificate" filemanager
    When I press "Save changes"
    Then I should see "Waiting" in the ".card" "css_element"
    And the page should meet accessibility standards
    And I log out
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > External credentials" in site administration
    And the page should meet accessibility standards
    And I click on "Review" "link" in the "Crane licence" "table_row"
    And I should see "K-17, <5 t"
    And the page should meet accessibility standards
    And I set the field "Message to the holder" to "All good"
    And I press "Accept"
    And I should see "Accepted" in the "Crane licence" "table_row"
    And I log out
    And I log in as "ada"
    And I am on the "tool_certledger > My credentials" page
    And I should see "All good" in the ".card" "css_element"
    And I should not see "Delete" in the ".card" "css_element"
