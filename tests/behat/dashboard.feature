@local @local_educheckout_core
Feature: View the EduCheckout Platform dashboard
  In order to monitor platform enrolment activity and the billing tier
  As an administrator
  I need a dashboard summarising the current state

  Scenario: Administrator views the dashboard before any count has run
    Given I log in as "admin"
    When I navigate to "EduCheckout Platform > Dashboard" in site administration
    Then I should see "EduCheckout Platform dashboard"
    And I should see "Active enrolments"
    And I should see "Current tier"
    And I should see "Licensed tier"
    And I should see "Never"
