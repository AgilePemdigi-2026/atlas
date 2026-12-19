@US05 @review
Feature: Review Test Case Script
  As a Tester, I want to review and download generated test scripts and access my test history, so that I can inspect, execute, and reuse the generated scripts.

  @TC10 @negative
  Scenario: Review Test Case without Generated Script
    Given I select a Test Case that does not have a generated script
    When I open the Test Case in the Console
    Then The Scenario tab should be available
    And A nonexistent script should not be presented as an available result
