@local @local_jedomi
Feature: WhatsApp link page in the user profile
  In order to use Jedomi from WhatsApp only after giving my consent
  As a Moodle user
  I need the WhatsApp page to ask for the consent, give me the link code and let me remove the link

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
      | manager1 | Mia       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |

  Scenario: A user who is not an administrator is sent to the profile while WhatsApp is not configured
    Given I log in as "student1"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then the url should match "/user/profile\.php"
    And I should not see "Jedomi on WhatsApp"

  Scenario: A user who is not an administrator is sent to the profile while WhatsApp is turned off
    Given the Jedomi WhatsApp channel is configured
    And the following config values are set as admin:
      | whatsapp_enabled | 0 | local_jedomi |
    And I log in as "student1"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then the url should match "/user/profile\.php"
    And I should not see "Jedomi on WhatsApp"

  Scenario: An administrator sees the not configured state with a link to the settings
    Given I log in as "admin"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then I should see "WhatsApp is not configured yet"
    And "//a[contains(@href, '/local/jedomi/admin_settings.php?tab=integrations')]" "xpath_element" should exist
    And "Accept and generate the link code" "button" should not exist

  Scenario: With the channel configured and an allowed role the profile leads to the consent form without a code
    Given the Jedomi WhatsApp channel is configured
    And I log in as "student1"
    When I follow "Profile" in the user menu
    And I follow "Jedomi on WhatsApp"
    Then I should see "Not linked"
    And I should see "Consent"
    And "Accept and generate the link code" "button" should exist
    And "//a[starts-with(@href, 'https://wa.me/')]" "xpath_element" should not exist

  Scenario: No link code is generated until the consent text is accepted
    Given the Jedomi WhatsApp channel is configured
    And I log in as "student1"
    And I visit "/local/jedomi/whatsapp_profile.php"
    When I press "Accept and generate the link code"
    Then I should see "You must accept the consent text to link WhatsApp."
    And "//a[starts-with(@href, 'https://wa.me/')]" "xpath_element" should not exist

  Scenario: Accepting the consent shows the link code with the wa.me link
    Given the Jedomi WhatsApp channel is configured
    And I log in as "student1"
    And I visit "/local/jedomi/whatsapp_profile.php"
    When I set the field "id_consent" to "1"
    And I press "Accept and generate the link code"
    Then "//a[starts-with(@href, 'https://wa.me/15550000100?text=JEDOMI%20')]" "xpath_element" should exist
    And I should see "Open WhatsApp"
    And I should see "send JEDOMI followed by the code to +15550000100 from your own WhatsApp account"
    And "Generate a new code" "button" should exist
    And "Accept and generate the link code" "button" should not exist

  Scenario: Generating a new code replaces the code without asking for the consent again
    Given the Jedomi WhatsApp channel is configured
    And I log in as "student1"
    And I visit "/local/jedomi/whatsapp_profile.php"
    And I set the field "id_consent" to "1"
    And I press "Accept and generate the link code"
    And I remember the Jedomi WhatsApp link code shown on the page
    When I press "Generate a new code"
    Then "//a[starts-with(@href, 'https://wa.me/15550000100?text=JEDOMI%20')]" "xpath_element" should exist
    And the Jedomi WhatsApp link code shown on the page should replace the remembered one
    And "Accept and generate the link code" "button" should not exist

  Scenario: Nobody but the user can generate the link code of an account
    Given the Jedomi WhatsApp channel is configured
    And I log in as "manager1"
    When I open the Jedomi WhatsApp page of the user "student1"
    Then I should see "Sorry, but you do not currently have permissions to do that"
    And "Accept and generate the link code" "button" should not exist
    And I open the Jedomi WhatsApp page of the user "admin"
    And "Accept and generate the link code" "button" should not exist

  Scenario: Not even an administrator can generate the link code of another account
    Given the Jedomi WhatsApp channel is configured
    And I log in as "admin"
    When I open the Jedomi WhatsApp page of the user "student1"
    Then I should see "Sorry, but you do not currently have permissions to do that"
    And "Accept and generate the link code" "button" should not exist

  Scenario: A user whose role is not allowed sees the role notice and cannot link
    Given the Jedomi WhatsApp channel is configured
    And the role "manager" is blocked for Jedomi WhatsApp
    And I log in as "manager1"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then I should see "Your role does not have access to Jedomi on WhatsApp."
    And "Accept and generate the link code" "button" should not exist

  Scenario: A linked user sees the end of the phone of the link
    Given the Jedomi WhatsApp channel is configured
    And the user "student1" is linked to Jedomi WhatsApp with the phone "15550000123"
    And I log in as "student1"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then I should see "Linked"
    And I should see "Phone ending in 0123"
    And "Unlink" "button" should exist
    And "Accept and generate the link code" "button" should not exist

  Scenario: A user linked without a phone sees that WhatsApp did not share it
    Given the Jedomi WhatsApp channel is configured
    And the user "student1" is linked to Jedomi WhatsApp without a phone
    And I log in as "student1"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then I should see "Linked without a phone number: WhatsApp did not share it."
    And I should not see "Phone ending in"

  Scenario: A linked user who stopped the messages sees how to receive them again
    Given the Jedomi WhatsApp channel is configured
    And the user "student1" is linked to Jedomi WhatsApp with the phone "15550000124"
    And the user "student1" has stopped the Jedomi WhatsApp messages
    And I log in as "student1"
    When I visit "/local/jedomi/whatsapp_profile.php"
    Then I should see "You stopped the messages from Jedomi. Send ALTA from WhatsApp to receive them again."

  @javascript
  Scenario: Unlinking from the profile asks for confirmation and removes the link and the conversation
    Given the Jedomi WhatsApp channel is configured
    And the user "student1" is linked to Jedomi WhatsApp with the phone "15550000125"
    And I log in as "student1"
    And I visit "/local/jedomi/whatsapp_profile.php"
    When I press "Unlink"
    And I click on "Unlink" "button" in the ".modal-dialog" "css_element"
    Then I should see "WhatsApp was unlinked and its data was removed."
    And I should see "Not linked"
    And "Accept and generate the link code" "button" should exist
    And the user "student1" should have no Jedomi WhatsApp link and no conversation

  @javascript
  Scenario: A linked user whose role is blocked can still unlink from the web
    Given the Jedomi WhatsApp channel is configured
    And the user "manager1" is linked to Jedomi WhatsApp without a phone
    And the role "manager" is blocked for Jedomi WhatsApp
    And I log in as "manager1"
    And I visit "/local/jedomi/whatsapp_profile.php"
    When I press "Unlink"
    And I click on "Unlink" "button" in the ".modal-dialog" "css_element"
    Then I should see "WhatsApp was unlinked and its data was removed."
    And I should see "Your role does not have access to Jedomi on WhatsApp."
    And the user "manager1" should have no Jedomi WhatsApp link and no conversation
