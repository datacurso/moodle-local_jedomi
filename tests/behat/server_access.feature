@local @local_jedomi @javascript
Feature: The server applies the course availability and the role visibility of Jedomi
  In order to control who uses the assistant
  As an administrator
  I need the server to refuse the requests the panel would not allow, and not only hide the button

  Background:
    # The privacy notice (on by default) is covered by privacy_notice.feature.
    Given the following config values are set as admin:
      | privacy_notice_enabled | 0 | local_jedomi |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
      | creator1 | Cora      | Creator  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | creator1 | C1     | student |

  @MDL-INT-009
  Scenario: In an available course the server answers the conversation history
    Given I am on the "Course 1" "course" page logged in as "student1"
    When I request the Jedomi conversation history from the browser
    Then the Jedomi server should accept the last request

  @MDL-INT-009
  Scenario: In a course where Jedomi is not available the server refuses the history and the file reading
    Given Jedomi is not available in the course "C1"
    And I am on the "Course 1" "course" page logged in as "student1"
    When I request the Jedomi conversation history from the browser
    Then the Jedomi server should refuse the last request
    And I request the Jedomi image reading from the browser
    And the Jedomi server should refuse the last request

  @MDL-INT-095
  Scenario: A course the user cannot enter gets no chat permissions and the course is never taken from the browser
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 2 | C2        |
    And I am on the "Course 1" "course" page logged in as "student1"
    When I request the Jedomi panel configuration for the course "C2" from the browser
    Then the Jedomi server should refuse the last request
    And I request the Jedomi conversation history for the course "C2" from the browser
    And the Jedomi server should refuse the last request
    And I request the Jedomi image reading for the course "C2" from the browser
    And the Jedomi server should refuse the last request
    And I request the Jedomi conversation history from the browser
    And the Jedomi server should accept the last request

  @MDL-INT-010
  Scenario: The server refuses the history and the file reading of a user whose roles are all hidden
    Given the following "role assigns" exist:
      | user     | role          | contextlevel | reference |
      | creator1 | coursecreator | System       |           |
    And the role "coursecreator" is hidden from Jedomi
    And the role "student" is hidden from Jedomi
    And I am on the "Course 1" "course" page logged in as "creator1"
    When I request the Jedomi image reading from the browser
    Then the Jedomi server should refuse the last request
    And I request the Jedomi conversation history from the browser
    And the Jedomi server should refuse the last request

  @MDL-INT-010
  Scenario: A student whose role is hidden does not see the panel in the course nor in its activities
    Given the following "activities" exist:
      | activity | name    | course | idnumber |
      | page     | Page 1  | C1     | page1    |
    And the role "student" is hidden from Jedomi
    When I am on the "Course 1" "course" page logged in as "student1"
    Then "#jedomi-trigger" "css_element" should not exist
    And I am on the "Page 1" "page activity" page
    And "#jedomi-trigger" "css_element" should not exist

  @MDL-INT-092
  Scenario: A guest session gets the visitor chat only: no image reading and no server-side history
    Given I log in as "guest"
    And I am on site homepage
    When I request the Jedomi panel configuration from the browser
    Then the Jedomi server should accept the last request
    And I request the Jedomi image reading from the browser
    And the Jedomi server should refuse the last request
    And I request the Jedomi conversation history from the browser
    And the Jedomi server should refuse the last request

  @MDL-INT-092
  Scenario: A guest session gets nothing when the guest role cannot use the chat
    Given the Jedomi chat is prevented for visitors
    And I log in as "guest"
    And I am on site homepage
    When I request the Jedomi panel configuration from the browser
    Then the Jedomi server should refuse the last request
    And I request the Jedomi chat query from the browser
    And the Jedomi server should refuse the last request
    And I request the Jedomi conversation history from the browser
    And the Jedomi server should refuse the last request

  # A request without a session is a visitor: it never gets files nor a history.
  @MDL-INT-092
  Scenario: A request without a session gets no image reading and no history
    Given I am on site homepage
    When I request the Jedomi image reading from the browser
    Then the Jedomi server should refuse the last request
    And I request the Jedomi conversation history from the browser
    And the Jedomi server should refuse the last request
