@tool @tool_le_block_busteur
Feature: One list of every distinct block on the site
  In order to see which blocks course imports have copied everywhere
  As a site administrator
  I need one row per distinct block, with how many copies there are and how many courses show it

  Background:
    Given the following "categories" exist:
      | name    | idnumber |
      | Science | SCI      |
    And the following "courses" exist:
      | fullname  | shortname | category |
      | Biology   | BIO       | SCI      |
      | Chemistry | CHEM      | SCI      |
      | History   | HIST      | SCI      |
    And the following "activities" exist:
      | activity | name       | course | idnumber |
      | assign   | Lab report | BIO    | a1       |
    And the following "tool_le_block_busteur > html blocks" exist:
      | title   | text              | contextlevel    | reference | pagetypepattern |
      | Support | <p>Ring x5555</p> | Course          | BIO       | course-view-*   |
      | Support | <p>Ring x5555</p> | Course          | BIO       | course-view-*   |
      | Support | <p>Ring x5555</p> | Activity module | a1        | mod-assign-*    |
      | Support | <p>Ring x5555</p> | Course          | CHEM      | course-view-*   |
      | Support | <p>Ring x6666</p> | Course          | HIST      | course-view-*   |
      | Reading | <p>Chapter 3</p>  | Course          | HIST      | course-view-*   |
    And the block list is up to date
    And I log in as "admin"

  Scenario: Each distinct block is one row, most copies first
    When I navigate to "Reports > Block list" in site administration
    Then I should see "List built at"
    And the following should exist in the "Blocks" table:
      | Block type | Preview    | Copies | Courses |
      | Text       | Ring x5555 | 4      | 2       |
      | Text       | Ring x6666 | 1      | 1       |
      | Text       | Chapter 3  | 1      | 1       |
    And "Ring x5555" "text" should appear before "Chapter 3" "text"

  Scenario: Blocks with no settings are one row per type, with no Edit button
    Given the following "blocks" exist:
      | blockname      | contextlevel | reference | pagetypepattern | defaultregion |
      | calendar_month | Course       | BIO       | course-view-*   | side-pre      |
      | calendar_month | Course       | CHEM      | course-view-*   | side-pre      |
    And the block list is up to date
    When I navigate to "Reports > Block list" in site administration
    And I set the field "Block type" to "Calendar"
    And I press "Filter"
    Then I should see "No settings" in the "Calendar" "table_row"
    And "Edit" "link" should not exist in the "Calendar" "table_row"
    And "Delete" "link" should exist in the "Calendar" "table_row"
    And I should not see "Ring x5555"

  Scenario: A category block shown on sub-pages counts the courses it reaches, and can be sorted on
    Given the following "tool_le_block_busteur > html blocks" exist:
      | title  | text          | contextlevel | reference | pagetypepattern | showinsubcontexts |
      | Notice | <p>Closed</p> | Category     | SCI       | course-view-*   | 1                 |
    And the block list is up to date
    When I navigate to "Reports > Block list" in site administration
    Then the following should exist in the "Blocks" table:
      | Preview | Copies | Via category | Courses |
      | Closed  | 1      | 3            | 3       |
    And "Ring x5555" "text" should appear before "Closed" "text"
    When I click on "Via category" "link" in the "Blocks" "table"
    Then "Closed" "text" should appear before "Ring x5555" "text"

  Scenario: Long blocks get a Show more button
    Given the following "tool_le_block_busteur > html blocks" exist:
      | title | text                                                                                                                                                                                                                                                                                                                         | contextlevel | reference |
      | Long  | <p>Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat.</p> | Course       | BIO       |
    And the block list is up to date
    When I navigate to "Reports > Block list" in site administration
    Then "Show more" "button" should exist in the "Lorem ipsum" "table_row"
    And "Show more" "button" should not exist in the "Chapter 3" "table_row"

  Scenario: Scripts in a block are not run in the preview
    Given the following "tool_le_block_busteur > html blocks" exist:
      | title   | text                                                                      | contextlevel | reference |
      | Twitter | <a href="https://x.com/uni">Tweets by uni</a><script>var x = 1;</script> | Course       | BIO       |
    And the block list is up to date
    When I navigate to "Reports > Block list" in site administration
    Then I should see "Tweets by uni" in the "Blocks" "table"
    And "#blocks script" "css_element" should not exist

  Scenario: Personal dashboard blocks are not listed
    Given the following "users" exist:
      | username |
      | student1 |
    And the following "tool_le_block_busteur > html blocks" exist:
      | title | text                 | contextlevel | reference | pagetypepattern |
      | Mine  | <p>Private notes</p> | User         | student1  | my-index        |
    And the block list is up to date
    When I navigate to "Reports > Block list" in site administration
    Then I should not see "Private notes"

  Scenario: Rebuild now queues a rebuild
    Given I navigate to "Reports > Block list" in site administration
    When I press "Rebuild now"
    Then I should see "The list will be rebuilt in the background"
