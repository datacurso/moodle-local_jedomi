@local @local_jedomi @javascript
Feature: Chat of Jedomi for anonymous visitors
  In order to help the people who visit the site before they have an account
  As a visitor who is not logged in
  I need the chat on the front page, limited to orientation and without files, voice or personal data

  Scenario: A visitor opens the chat on the front page and gets no attachments nor voice
    Given I am on site homepage
    Then "#jedomi-trigger" "css_element" should exist
    When I click on "#jedomi-trigger" "css_element"
    Then "#jedomi-input" "css_element" should be visible
    And "#jedomi-attach-btn" "css_element" should not exist
    And "#jedomi-voice-btn" "css_element" should not exist
    And "#jedomi-voice-mode-btn" "css_element" should not exist

  Scenario: The chat is not offered to visitors when the guest role cannot use it
    Given the Jedomi chat is prevented for visitors
    When I am on site homepage
    Then "#jedomi-trigger" "css_element" should not exist
