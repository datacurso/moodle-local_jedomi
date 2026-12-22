@local @local_jedomi @javascript
Feature: Privacy notice before the Jedomi chat
  In order to know that my messages go to an external AI service and to authorise it
  As a user of the chat
  I need to accept a privacy notice before I can write to Jedomi

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following config values are set as admin:
      | privacy_policy_url | https://example.com/policy | local_jedomi |

  Scenario: The chat is locked until the user accepts the privacy notice
    Given I am on the "Course 1" "course" page logged in as "student1"
    When I click on "#jedomi-trigger" "css_element"
    Then I should see "Before you start" in the "#jedomi-privacy-notice" "css_element"
    And I should see "This assistant uses an external artificial intelligence service" in the "#jedomi-privacy-notice" "css_element"
    And "Read the data processing policy" "link" should exist in the "#jedomi-privacy-notice" "css_element"
    And the "#jedomi-input" "css_element" should be disabled
    And the "#jedomi-send" "css_element" should be disabled
    When I press "I accept"
    Then "#jedomi-privacy-notice" "css_element" should not exist
    And the "#jedomi-input" "css_element" should be enabled
    And the "#jedomi-send" "css_element" should be enabled

  Scenario: An accepted notice is not shown again
    Given I am on the "Course 1" "course" page logged in as "student1"
    And I click on "#jedomi-trigger" "css_element"
    And I press "I accept"
    When I reload the page
    Then "#jedomi-privacy-notice" "css_element" should not exist
    And the "#jedomi-input" "css_element" should be enabled

  Scenario: No notice is shown when it is turned off
    Given the following config values are set as admin:
      | privacy_notice_enabled | 0 | local_jedomi |
    And I am on the "Course 1" "course" page logged in as "student1"
    When I click on "#jedomi-trigger" "css_element"
    Then "#jedomi-privacy-notice" "css_element" should not exist
    And the "#jedomi-input" "css_element" should be enabled
