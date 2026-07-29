@local @local_educheckoutsms_core
Feature: Manage EducheckoutSMS Platform learner welfare and documents
  In order to keep learner welfare details and inbound documents on the platform
  As an administrator
  I need the welfare and document vault pages to respect their kill-switches

  Scenario: Welfare page shows the kill-switch notice when disabled
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Welfare & documents > Learner welfare" in site administration
    Then I should see "Welfare profiles are switched off"

  Scenario: Welfare page renders its form when welfare is enabled
    Given the following config values are set as admin:
      | welfare_enabled | 1 | local_educheckoutsms_core |
    And I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Welfare & documents > Learner welfare" in site administration
    Then I should see "Emergency contacts"
    And I should see "Medical and dietary needs"

  Scenario: Document vault shows the kill-switch notice when disabled
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Welfare & documents > Document vault" in site administration
    Then I should see "The document vault is switched off"

  Scenario: Document vault renders its upload form when the vault is enabled
    Given the following config values are set as admin:
      | document_vault_enabled | 1 | local_educheckoutsms_core |
    And I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Welfare & documents > Document vault" in site administration
    Then I should see "Document type"
    And I should see "Document file"
