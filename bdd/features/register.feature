@US01 @register
Feature: Register
  As a Tester, I want to register a new account, so that I can access the features available in ATLAS.

  @TC01 @positive
  Scenario: Register Success
    Given I am on the "/register" page
    And I fill in "Name" with "Rizztul"
    And I fill in "Email" with "ristulop@gmail.com"
    And I fill in "Password" with "ristulristul"
    When I press the "Register" button
    Then I should see the message "Akun anda berhasil terdaftar"
    And I should be redirected to the "/login" page

  @TC02 @negative
  Scenario: Failed Register (email already registered)
    Given I am on the "/register" page
    And I fill in "Email" with an already registered email "ristulop@gmail.com"
    When I press the "Register" button
    Then I should see the error message "Email sudah terdaftar"
    And I should remain on the "/register" page
