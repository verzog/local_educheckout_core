@local @local_educheckoutsms_core
Feature: Configure EducheckoutSMS Platform certificate and communication settings
  In order to configure the platform
  As an administrator
  I need the certificate and communication settings pages to render their fields

  Scenario: Administrator opens the certificate settings page
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Certificates > Certificate settings" in site administration
    Then I should see "Certificate engine"
    And I should see "Certificate template"

  Scenario: Administrator opens the communication settings page
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Platform > Communication settings" in site administration
    Then I should see "Enable email notifications"
    And I should see "Email sender name"
    And I should see "SMS hook"
