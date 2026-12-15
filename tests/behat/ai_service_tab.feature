@local @local_jedomi
Feature: Jedomi AI service tab
  In order to choose the AI service Jedomi uses and switch Jedomi on or off
  As an administrator
  I need an AI service tab that saves a verified OpenAI-compatible service or a Datacurso license and is open only to administrators

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mia       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |

  @MDL-INT-005
  Scenario: The AI service tab offers the custom service and Datacurso, with no link to an AI provider plugin
    Given I log in as "admin"
    When I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    Then I should see "Enabled"
    And I should see "Service URL"
    And I should see "AI request timeout (seconds)"
    And the field "AI service" matches value "Custom service (OpenAI-compatible)"
    And the "AI service" select box should contain "Datacurso"

  @MDL-INT-005
  Scenario: Datacurso cannot be saved without a license key
    Given I log in as "admin"
    And I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    When I set the field "AI service" to "Datacurso"
    And I press "Save changes"
    Then I should see "Enter the Datacurso license key."

  @javascript
  Scenario: Choosing Datacurso shows the license key and hides the fields of the custom service
    Given I log in as "admin"
    And I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    And I should see "Service URL"
    And I should not see "License key"
    When I set the field "AI service" to "Datacurso"
    Then I should see "License key"
    And I should see "Chat model"
    And I should see "Max tokens"
    And I should see "Enable file and image processing"
    And I should see "Enable audio processing"
    And I should see "Voice conversation"
    And I should not see "Service URL"
    And I should not see "Verify connection"
    And I set the field "AI service" to "Custom service (OpenAI-compatible)"
    And I should see "Service URL"
    And I should not see "License key"
    And I should not see "Enable file and image processing"

  @MDL-INT-005
  Scenario: The service cannot be saved without verifying its connection
    Given I log in as "admin"
    And I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    When I set the following fields to these values:
      | Service URL | https://api.example.com |
      | API key     | sk-behat                |
    And I press "Save changes"
    Then I should see "Verify the connection with this address and key before saving."

  @MDL-INT-005
  Scenario: A rejected timeout keeps the saved value
    Given the following config values are set as admin:
      | ai_timeout | 120 | local_jedomi |
    And I log in as "admin"
    And I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    When I set the field "AI request timeout (seconds)" to "0"
    And I press "Save changes"
    Then I should see "Enter a whole number of seconds"
    And I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    And the field "AI request timeout (seconds)" matches value "120"

  @MDL-INT-002
  Scenario: With Jedomi disabled the administrator still opens the tab and can enable it again
    Given the following config values are set as admin:
      | enabled | 0 | local_jedomi |
    And I log in as "admin"
    When I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    Then the field "Enabled" matches value "0"
    And I set the field "Enabled" to "1"
    And I press "Save changes"
    And I should see "Changes saved"
    And the field "Enabled" matches value "1"

  @MDL-INT-075
  Scenario: A user without the site configuration permission cannot open the tab
    Given the following "permission overrides" exist:
      | capability         | permission | role    | contextlevel | reference |
      | moodle/site:config | Prohibit   | manager | System       |           |
    And I log in as "manager1"
    When I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    Then I should not see "Service URL"
    And I should see "Sorry, but you do not currently have permissions to do that"

  @javascript
  Scenario: The model fields appear only once the connection is verified
    Given I log in as "admin"
    And I visit "/local/jedomi/admin_settings.php?tab=aiservice"
    And I should see "Service URL"
    And I should not see "Chat model (custom service)"
    When I set the field "Service URL" to "http://203.0.113.10"
    And I press "Verify connection"
    Then I should see "Plain HTTP is only allowed for a local model with \"Allow HTTP for local models\" on. Use HTTPS."
    And I should not see "Chat model (custom service)"
