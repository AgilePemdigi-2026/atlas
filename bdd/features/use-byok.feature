@US08 @byok
Feature: Use BYOK
  As a Tester, I want to configure and use my own LLM API key, model, and service endpoint, so that I can generate automated test scripts using my preferred LLM provider.

  @TC15 @positive
  Scenario: Save LLM Configuration Successfully
    Given I am authenticated and on the Profile Settings page
    And I enter an API key and a model name
    And I enter a valid LLM Base URL when required
    When I click the "Save LLM configuration" button
    Then My LLM configuration should be saved
    And I should see "LLM configuration saved."

  @TC16 @negative
  Scenario: Save Configuration without API Key
    Given I am on the API / Integrations section
    And I do not have a saved API key
    And I enter a model name
    And I leave the API Key field empty
    When I click the "Save LLM configuration" button
    Then The configuration should not be saved
    And I should see "Enter an API key."
