@local @local_educheckout_core
Feature: Manage EduCheckout Platform guardian links
  In order to let guardians follow their learners
  As an administrator
  I need the guardians page to render its linking form

  Scenario: Administrator opens the guardians page
    Given I log in as "admin"
    When I navigate to "EduCheckout Platform > Admissions & guardians > Guardians" in site administration
    Then I should see "Link a guardian to the learners they may follow"
