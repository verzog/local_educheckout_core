@local @local_educheckoutsms_core
Feature: Manage EducheckoutSMS Platform timetabling
  In order to book resources and schedule sessions
  As an administrator
  I need the timetabling pages to respect the timetabling kill-switch

  Scenario: Resources page shows the kill-switch notice when disabled
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Timetabling & attendance > Resources" in site administration
    Then I should see "Timetabling is currently disabled"

  Scenario: Resources page renders when timetabling is enabled
    Given the following config values are set as admin:
      | timetabling_enabled | 1 | local_educheckoutsms_core |
    And I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Timetabling & attendance > Resources" in site administration
    Then I should see "The rooms, equipment, and faculty a schedule can book"

  Scenario: Schedule page renders when timetabling is enabled
    Given the following config values are set as admin:
      | timetabling_enabled | 1 | local_educheckoutsms_core |
    And I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Timetabling & attendance > Schedule" in site administration
    Then I should see "Sessions booked against your resources"
