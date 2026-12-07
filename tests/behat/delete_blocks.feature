@tool @tool_le_block_busteur
Feature: Delete every copy of selected blocks, and undo it
  In order to clean up blocks across the site in one go
  As a site administrator
  I need to select blocks, confirm, delete every copy, and be able to put them back

  Background:
    Given the following "categories" exist:
      | name    | idnumber |
      | Science | SCI      |
    And the following "courses" exist:
      | fullname  | shortname | category |
      | Biology   | BIO       | SCI      |
      | Chemistry | CHEM      | SCI      |
      | History   | HIST      | SCI      |
    And the following "tool_le_block_busteur > html blocks" exist:
      | title   | text              | contextlevel | reference |
      | Support | <p>Ring x5555</p> | Course       | BIO       |
      | Support | <p>Ring x5555</p> | Course       | BIO       |
      | Support | <p>Ring x5555</p> | Course       | CHEM      |
      | Support | <p>Ring x6666</p> | Course       | HIST      |
      | Reading | <p>Chapter 3</p>  | Course       | HIST      |
      | Reading | <p>Chapter 3</p>  | Course       | CHEM      |
    And the block list is up to date
    And I log in as "admin"

  Scenario: Delete removes every copy of that block after one confirmation
    Given I navigate to "Reports > Block list" in site administration
    When I click on "Delete" "link" in the "Ring x5555" "table_row"
    Then I should see "Delete 3 copies in 2 courses?"
    And I should see "Biology"
    And I should see "Chemistry"
    And I should see "A copy of each block is kept for 30 days"
    When I press "Delete"
    Then I should see "Deleted 3 copies. Skipped 0. Failed 0."
    And I am on "Biology" course homepage
    And I should not see "Ring x5555"
    And I am on "History" course homepage
    And I should see "Ring x6666"

  Scenario: A copy changed after the list was built is skipped, not deleted
    Given the "Support" html block in course "CHEM" text is changed to "<p>Changed</p>"
    And I navigate to "Reports > Block list" in site administration
    When I click on "Delete" "link" in the "Ring x5555" "table_row"
    And I press "Delete"
    Then I should see "Deleted 2 copies. Skipped 1. Failed 0."
    And I should see "Chemistry: changed since the list was built"
    And I am on "Chemistry" course homepage
    And I should see "Changed"

  Scenario: A delete can be undone from Recent block changes
    Given I navigate to "Reports > Block list" in site administration
    And I click on "Delete" "link" in the "Ring x5555" "table_row"
    And I press "Delete"
    When I navigate to "Reports > Recent block changes" in site administration
    And I press "Undo"
    Then I should see "Restored 3 copies"
    And I am on "Chemistry" course homepage
    And I should see "Ring x5555"

  Scenario: Deleting a whole block type says so and runs in the background
    Given 105 "calendar_month" blocks exist across new courses
    And the block list is up to date
    And I navigate to "Reports > Block list" in site administration
    When I click on "Delete" "link" in the "Calendar" "table_row"
    Then I should see "This removes every Calendar block on the site"
    And I should see "This runs in the background"
    When I press "Delete"
    Then I should see "copies in the background"
    And I run all adhoc tasks
    And I reload the page
    And I should see "Skipped 0. Failed 0."
    And I am on "Bulk 7" course homepage
    And "Calendar" "block" should not exist

  @javascript
  Scenario: Shift-click selects a range and Ctrl-click toggles one row
    Given I navigate to "Reports > Block list" in site administration
    And I set the field "Block type" to "Text"
    And I press "Filter"
    When I click on "Select Support" "checkbox" in the "Ring x5555" "table_row"
    And I shift-click on "Select Support" "checkbox" in the "Ring x6666" "table_row"
    Then I should see "3 selected (6 copies in"
    When I ctrl-click on "Select Reading" "checkbox" in the "Chapter 3" "table_row"
    Then I should see "2 selected (4 copies in"
    When I press the escape key
    Then I should see "0 selected"

  @javascript
  Scenario: Select everything of one type, untick the keepers, delete the rest
    Given I navigate to "Reports > Block list" in site administration
    And I set the field "Block type" to "Text"
    And I press "Filter"
    When I click on "Select every row on this page" "checkbox"
    And I click on "Select Reading" "checkbox" in the "Chapter 3" "table_row"
    Then I should see "2 selected (4 copies in 3 courses)"
    When I press "Delete selected"
    Then I should see "Delete 4 copies in 3 courses?"
    When I press "Delete"
    Then I should see "Deleted 4 copies. Skipped 0. Failed 0."
    And I am on "History" course homepage
    And I should see "Chapter 3"
    And I should not see "Ring x6666"
