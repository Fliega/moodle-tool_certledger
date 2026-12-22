@tool @tool_certledger @javascript @accessibility
Feature: Check a PDF file
  In order to trust a certificate that someone sends me
  As anyone
  I need to find out whether the file was issued here and not changed

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And PDF files are signed
    And the following "tool_certledger > credentials" exist:
      | user |
      | ada  |

  Scenario: Check the issued file and a changed one without logging in
    Given I am on the "tool_certledger > Verification" page
    And I follow "Check a PDF file instead"
    And the page should meet accessibility standards
    When I choose the PDF file of "ada"
    And I press "Check"
    Then I should see "This is exactly the file that was issued."
    And I should see "Ada Lovelace" in the "certledger-result" "region"
    And I should see "This site has signed with this certificate." in the "certledger-scan" "region"
    And the page should meet accessibility standards
    And I choose the PDF file of "ada" with "%%EOF" added
    And I press "Check"
    And I should see "This is not the file that was issued."
    And I should see "Something was added to the file after this signature."
    And the page should meet accessibility standards
    And I choose a file that is not a PDF file
    And I press "Check"
    And I should see "This is not a PDF file."

  Scenario: Administrators see and test the certificate
    Given I log in as "admin"
    When I navigate to "Plugins > Admin tools > Credential ledger > Signing keys" in site administration
    Then I should see "Example Academy" in the "certledger-certificate" "region"
    And the page should meet accessibility standards
    And I press "Test the signature"
    And I should see "Key, certificate and time stamp work."
