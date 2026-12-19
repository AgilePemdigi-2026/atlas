@US02 @login
Feature: Login
  As a Tester, I want to securely authenticate and recover access to my account when necessary, so that I can access my ATLAS workspace.

  @TC03 @positive
  Scenario: Login Success
    Given I am on the "/login" page
    And I fill in "Email" with "ristulop@gmail.com"
    And I fill in "Password" with "ristulristul"
    When I press the "Login" button
    Then I should be redirected to the "/dashboard"

  @TC04 @negative
  Scenario: Failed Login (invalid credentials)
    Given I am on the "/login" page
    And I fill in an incorrect email or password
    When I press the "Login" button
    Then I should see the error message "Email atau password salah"
    And I should remain on the "/login" page
