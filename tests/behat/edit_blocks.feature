@tool @tool_le_block_busteur
Feature: Edit every copy of a Text block at once
  In order to update text that has been copied into many courses
  As a site administrator
  I need to edit one row of the block list and have every copy change

  Background:
    Given the following "courses" exist:
      | fullname  | shortname |
      | Biology   | BIO       |
      | Chemistry | CHEM      |
      | History   | HIST      |
    And the following "tool_le_block_busteur > html blocks" exist:
      | title   | text              | contextlevel | reference |
      | Support | <p>Ring x5555</p> | Course       | BIO       |
      | Support | <p>Ring x5555</p> | Course       | CHEM      |
      | Support | <p>Ring x6666</p> | Course       | HIST      |
    And the block list is up to date
    And I log in as "admin"

  Scenario: Edit updates every copy of that block and nothing else
    Given I navigate to "Reports > Block list" in site administration
    When I click on "Edit" "link" in the "Ring x5555" "table_row"
    Then I should see "This will change 2 copies in 2 courses"
    And the field "Text block title" matches value "Support"
    When I set the field "Content" to "<p>Ring x7777</p>"
    And I press "Save changes"
    Then I should see "Updated 2 copies. Skipped 0. Failed 0."
    And I am on "Chemistry" course homepage
    And I should see "Ring x7777"
    And I am on "History" course homepage
    And I should see "Ring x6666"

  Scenario: Editing into an existing variant merges the two rows
    Given I navigate to "Reports > Block list" in site administration
    When I click on "Edit" "link" in the "Ring x6666" "table_row"
    And I set the field "Content" to "<p>Ring x5555</p>"
    And I press "Save changes"
    And I navigate to "Reports > Block list" in site administration
    Then the following should exist in the "Blocks" table:
      | Preview    | Copies | Courses |
      | Ring x5555 | 3      | 3       |

  Scenario: An edit can be undone
    Given I navigate to "Reports > Block list" in site administration
    And I click on "Edit" "link" in the "Ring x5555" "table_row"
    And I set the field "Content" to "<p>Ring x7777</p>"
    And I press "Save changes"
    When I press "Undo"
    Then I should see "Restored 2 copies"
    And I am on "Biology" course homepage
    And I should see "Ring x5555"
