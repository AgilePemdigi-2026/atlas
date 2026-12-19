@US05 @history
Feature: Test History
  As a Tester, I want to review and download generated test scripts and access my test history, so that I can inspect, execute, and reuse the generated scripts.

  @TC09 @positive
  Scenario: View Test History
    Given I am logged in and on the Profile page
    And I have previously created Test Cases
    When I open the Test History section
    Then I should see my Test Cases and their scenario counts
