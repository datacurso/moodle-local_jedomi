@local @local_jedomi
Feature: Jedomi follows its Enabled switch
  In order to stop every Jedomi channel at once
  As an administrator
  I need Jedomi pages and the side panel to answer the disabled message while Jedomi is disabled

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |

  @MDL-INT-002
  Scenario: With Jedomi disabled a user gets the not enabled message on the Jedomi pages
    Given the following config values are set as admin:
      | enabled | 0 | local_jedomi |
    And I log in as "student1"
    When I visit "/local/jedomi/telegram_profile.php"
    Then I should see "Jedomi AI Sidebar is not enabled on this site. Please contact your site administrator."
    And "//a[contains(@href, 'tab=aiservice')]" "xpath_element" should not exist

  @MDL-INT-002
  Scenario: With Jedomi disabled an administrator also gets the link to the AI service settings
    Given the following config values are set as admin:
      | enabled | 0 | local_jedomi |
    And I log in as "admin"
    When I visit "/local/jedomi/telegram_profile.php"
    Then I should see "Jedomi AI Sidebar is disabled. You can enable it in the AI service settings."
    And "//a[contains(@href, '/local/jedomi/admin_settings.php') and contains(@href, 'tab=aiservice')]" "xpath_element" should exist

  @MDL-INT-002 @javascript
  Scenario: With Jedomi disabled the side panel is not injected and it comes back when Jedomi is enabled again
    Given the following config values are set as admin:
      | enabled | 0 | local_jedomi |
    And I log in as "student1"
    When I am on homepage
    Then "#jedomi-trigger" "css_element" should not exist
    And the following config values are set as admin:
      | enabled | 1 | local_jedomi |
    And I reload the page
    And "#jedomi-trigger" "css_element" should exist
