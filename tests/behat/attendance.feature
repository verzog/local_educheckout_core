@local @local_educheckoutsms_core
Feature: Manage EducheckoutSMS Platform attendance
  In order to record and review learner attendance
  As an administrator
  I need the attendance pages to respect the attendance kill-switch

  Scenario: Attendance report shows the kill-switch notice when disabled
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Timetabling & attendance > Attendance report" in site administration
    Then I should see "Attendance is switched off"

  Scenario: Attendance report renders when attendance is enabled
    Given the following config values are set as admin:
      | attendance_enabled | 1 | local_educheckoutsms_core |
    And I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Timetabling & attendance > Attendance report" in site administration
    Then I should see "Choose a course to see a per-learner attendance summary"
