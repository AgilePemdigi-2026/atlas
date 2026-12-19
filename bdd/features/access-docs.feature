@US06 @docs
Feature: Access Documentation Page
  As a User, I want to access the ATLAS documentation, so that I can understand its functionalities, configuration requirements, and supported testing operations.

  @TC11 @positive
  Scenario: Access Documentation without Login
    Given I am an unauthenticated visitor on the ATLAS landing page
    When I click the "Docs" navigation link
    Then The documentation page should be displayed
    And I should be able to access the documentation without authentication

  @TC12 @positive
  Scenario: Access Documentation as an Authenticated User
    Given I am authenticated in ATLAS
    When I click the "Docs" navigation link
    Then The documentation page should be displayed
    And My authenticated session should remain active
