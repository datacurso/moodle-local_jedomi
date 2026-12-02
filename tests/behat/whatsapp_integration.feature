@local @local_jedomi @javascript
Feature: WhatsApp configuration in the Integrations tab
  In order to connect the WhatsApp number of the institution through the Meta WhatsApp Cloud API
  As an administrator
  I need the Integrations tab to save the WhatsApp settings, turn the channel on, show the webhook URL and check the
  connection

  Background:
    Given I log in as "admin"
    And I visit "/local/jedomi/admin_settings.php?tab=integrations"
    And I should not see "WhatsApp webhook URL"
    And I should see "Off" in the "[data-target='#local_jedomi-integrations-whatsapp']" "css_element"
    And I click on "[data-target='#local_jedomi-integrations-whatsapp']" "css_element"

  Scenario: The webhook URL to copy into Meta is shown read-only in the WhatsApp card
    Then I should see "WhatsApp webhook URL" in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element"
    And "//div[@data-region='local_jedomi/admin/integrations/whatsapp']//input[@readonly and contains(@value, '/local/jedomi/whatsapp_webhook.php')]" "xpath_element" should exist
    And I should see "Not configured" in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element"

  Scenario: The settings are saved, the switch turns the channel on and the secrets are never shown again
    When I set the following fields in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element" to these values:
      | Phone number ID                     | 123456789012345      |
      | WhatsApp Business Account ID        | 987654321098765      |
      | Access token                        | EAAG-behat-token     |
      | App Secret                          | behat-app-secret     |
      | Verify token                        | behat-verify-token   |
      | WhatsApp number of the institution  | +57 300 123 4567     |
      | Contact of a person                 | support@example.com  |
      | WhatsApp rate limit                 | 12                   |
      | Monthly message limit per student   | 300                  |
      | Staff tools on WhatsApp             | 1                    |
      | Staff changes on WhatsApp           | Non-critical only    |
      | Days a staff link can go unused     | 10                   |
      | Block changes of administrators and managers | 1                 |
    And I click on "Save changes" "button" in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element"
    Then I should see "Changes saved"
    And I should see "Configured, but the WhatsApp integration is disabled." in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element"
    And I click on "Enable WhatsApp integration" "checkbox"
    And I wait until the page is ready
    And I should see "Enabled: Jedomi answers on WhatsApp."
    And I should see "On" in the "[data-target='#local_jedomi-integrations-whatsapp']" "css_element"
    And I visit "/local/jedomi/admin_settings.php?tab=integrations"
    And the field "Enable WhatsApp integration" matches value "1"
    And I click on "[data-target='#local_jedomi-integrations-whatsapp']" "css_element"
    And the following fields in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element" match these values:
      | Phone number ID                     | 123456789012345      |
      | WhatsApp number of the institution  | 573001234567         |
      | Contact of a person                 | support@example.com  |
      | WhatsApp rate limit                 | 12                   |
      | Monthly message limit per student   | 300                  |
      | Staff tools on WhatsApp             | 1                    |
      | Staff changes on WhatsApp           | Non-critical only    |
      | Days a staff link can go unused     | 10                   |
      | Block changes of administrators and managers | 1                 |
    And "//input[@name='whatsapp_access_token' and @value='']" "xpath_element" should exist
    And "//input[@name='whatsapp_app_secret' and @value='']" "xpath_element" should exist
    And "//input[@name='whatsapp_verify_token' and @value='']" "xpath_element" should exist
    And "//input[@name='whatsapp_access_token' and @placeholder='Saved. Leave blank to keep it.']" "xpath_element" should exist

  Scenario: The switch does not turn the channel on while a credential is missing
    When I click on "Enable WhatsApp integration" "checkbox"
    And I wait until the page is ready
    Then I should see "WhatsApp can be enabled only when the phone number ID, the WhatsApp Business Account ID, the access token, the App Secret and the verify token are saved."
    And the field "Enable WhatsApp integration" matches value "0"
    And I should see "Off" in the "[data-target='#local_jedomi-integrations-whatsapp']" "css_element"

  Scenario: Invalid values are refused with an error on their field
    When I set the following fields in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element" to these values:
      | Phone number ID                    | 12345abc |
      | WhatsApp number of the institution | +57 300  |
      | Graph API version                  | 25       |
      | Days a staff link can go unused    | 31       |
    And I click on "Save changes" "button" in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element"
    Then I should see "Enter digits only."
    And I should see "Enter the number in international format with the country code, such as +57 300 123 4567."
    And I should see "Enter a version in the form v25.0."
    And I should see "Enter a value between 1 and 30."
    And I should not see "Changes saved"

  # The connection check never calls Meta here: without credentials it stops before any request. A check against Meta
  # needs a real test number and cannot use the PHPUnit test double from the Behat site, so it is covered by PHPUnit.
  Scenario: The connection check without credentials asks for them and saves nothing
    When I set the field "WhatsApp rate limit" to "99"
    And I click on "Check connection" "button" in the "[data-region='local_jedomi/admin/integrations/whatsapp']" "css_element"
    Then I should see "Save the phone number ID and the access token before checking the connection."
    And the field "WhatsApp rate limit" matches value "30"
