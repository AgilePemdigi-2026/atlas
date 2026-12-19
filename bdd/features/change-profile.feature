@US07 @profile
Feature: Profile Settings
  As a Tester, I want to manage my profile information and account settings, so that I can maintain control over my account.

  @TC13 @positive
  Scenario: Update Profile Successfully
    Given I am on the "/profile" page
    When I update my name and email with valid information and save
    Then My profile information should be updated

  @TC14 @negative
  Scenario: Update Profile with Existing Email
    Given I am on the "/profile" page
    And Another account already uses the email address I entered
    When I save the profile changes
    Then My profile should not be updated
    And I should see an email validation message
