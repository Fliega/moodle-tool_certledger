@tool @tool_certledger @javascript @accessibility
Feature: Issue, check and revoke a credential
  In order to prove what people have learned
  As an administrator
  I need to issue credentials that anyone can check

  Scenario: The life of a credential
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I follow "New template"
    And I set the following fields to these values:
      | Name             | Fire safety |
      | Valid for (days) | 365         |
      | Credits          | 1.5         |
    And I press "Save changes"
    And I should see "365 days" in the "Fire safety" "table_row"
    When I navigate to "Plugins > Admin tools > Credential ledger > Issue credential" in site administration
    And I set the field "Recipient" to "Ada Lovelace"
    And I press "Issue credential"
    Then I should see "The credential was issued."
    And I should see "Valid" in the "certledger-result" "region"
    And I should see "Ada Lovelace" in the "certledger-result" "region"
    And the page should meet accessibility standards
    And I navigate to "Plugins > Admin tools > Credential ledger > Issued credentials" in site administration
    And I click on "Revoke" "link" in the "Fire safety" "table_row"
    And I set the field "Reason" to "Qualification withdrawn"
    And I press "Revoke credential"
    And I should see "Revoked" in the "Fire safety" "table_row"
    And the page should meet accessibility standards
    And I click on "Check" "link" in the "Fire safety" "table_row"
    And I should see "Qualification withdrawn" in the "certledger-result" "region"

  Scenario: A code that does not exist
    Given I am on the "tool_certledger > Verification" page
    When I set the field "Verification code" to "abc"
    And I press "Check"
    Then I should see "There is no credential with this code."
