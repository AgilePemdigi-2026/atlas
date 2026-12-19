@US04 @generate
Feature: Generate Test Case Script
  As a Tester, I want to define testing requirements, manage test cases, and configure target application access, so that I can automatically generate Selenium test scripts using an LLM-assisted approach.

  @TC07 @positive
  Scenario: Successful Script Generation
    Given I am logged in and on the "Test Case" page
    And I fill in the User Story / Acceptance Criteria and optional Base URL
    When I press the "Generate" button
    Then I should see a confirmation that the script was successfully generated
    And I should still in “Test Case” page

  @TC08 @negative
  Scenario: Failed Generate (LLM service unavailable)
    Given I have filled in the test case generation data
    When I press the "Generate" button
    And The LLM service encounters a timeout or server error
    Then I should see the error message "Proses generate gagal, layanan tidak tersedia"
