@local @local_educheckoutsms_core
Feature: View the EducheckoutSMS Platform outcome analytics
  In order to review cross-domain outcome metrics
  As an administrator
  I need the analytics dashboard to respect its kill-switch

  Scenario: Analytics shows the kill-switch notice when disabled
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Analytics > Outcome analytics" in site administration
    Then I should see "Outcome analytics is switched off"

  Scenario: Analytics renders its dashboard when enabled
    Given the following config values are set as admin:
      | analytics_enabled | 1 | local_educheckoutsms_core |
    And I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Analytics > Outcome analytics" in site administration
    Then I should see "A cross-domain view of attendance, fees, and completion"
