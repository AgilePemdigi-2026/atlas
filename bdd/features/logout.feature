@US03 @logout
Feature: Logout
  As a Tester, I want to log out of my account, so that I can securely terminate my active session.

  @TC05 @positive
  Scenario: Logout Successfully from Profile Page
    Given I am authenticated and on the "/profile" page
    When I click the "Log Out" button
    Then My authenticated session should be terminated
    And I should be redirected to the landing page

  @TC06 @negative
  Scenario: Access Protected Page after Logout
    Given I have successfully logged out of ATLAS
    When I attempt to access the "/console" page
    Then I should be redirected to the "/login" page
    And I should not be able to access the Console
