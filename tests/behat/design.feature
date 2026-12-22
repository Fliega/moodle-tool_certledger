@tool @tool_certledger @javascript @accessibility
Feature: Design a document
  In order to hand out documents in our own style
  As an administrator
  I need to design them in the browser

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Credential ledger > Credential templates" in site administration
    And I follow "New template"
    And I set the field "Name" to "Fire safety"
    And I press "Save changes"

  Scenario: Change the design and download the document
    Given I click on "Design" "link" in the "Fire safety" "table_row"
    And I should see "Certificate" in the "#certledger-canvas" "css_element"
    And I should see "Fire safety" in the "#certledger-canvas" "css_element"
    And the page should meet accessibility standards
    When I click on "[data-add='text']" "css_element"
    And I set the field "Text" to "Head of training"
    And I set the field "From left (mm)" to "20.5"
    And I click on "{code}" "button"
    And I press "Save changes"
    Then I should see "Changes saved"
    And I should see "Head of training000" in the "#certledger-canvas" "css_element"
    And I set the field "Elements, from back to front" to "Text: Head of training{code}"
    And the field "From left (mm)" matches value "20.5"
    And the page should meet accessibility standards
    And I set the field "Format" to "Card (CR80, 85.6 × 54 mm)"
    And I press "Start again with the default design"
    And I should not see "Head of training" in the "#certledger-canvas" "css_element"
    And I press "Save changes"
    And the field "Format" matches value "Card (CR80, 85.6 × 54 mm)"
    And I navigate to "Plugins > Admin tools > Credential ledger > Issue credential" in site administration
    And I set the field "Recipient" to "Ada Lovelace"
    And I press "Issue credential"
    And I navigate to "Plugins > Admin tools > Credential ledger > Issued credentials" in site administration
    And following "PDF" should download between "5000" and "500000" bytes
    And following "Print file" should download between "5000" and "500000" bytes
    And I log out
    And I log in as "ada"
    And I follow "Profile" in the user menu
    And I follow "My credentials"
    And following "Download PDF" should download between "5000" and "500000" bytes
