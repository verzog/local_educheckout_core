@local @local_educheckoutsms_core
Feature: Manage EducheckoutSMS Platform guardian links
  In order to let guardians follow their learners
  As an administrator
  I need the guardians page to render its linking form

  Scenario: Administrator opens the guardians page
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Admissions & guardians > Guardians" in site administration
    Then I should see "Link a guardian to the learners they may follow"
