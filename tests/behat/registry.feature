@local @local_educheckoutsms_core
Feature: View the EducheckoutSMS Platform pathway registry
  In order to know which pathways are available on the site
  As an administrator
  I need to see each pathway's install and licence status

  Scenario: Administrator views the pathway registry page
    Given I log in as "admin"
    When I navigate to "EducheckoutSMS Platform > Pathway registry" in site administration
    Then I should see "Pathway registry"
    And I should see "VET pathway"
    And I should see "Higher Education pathway"
    And I should see "Membership pathway"
    And I should see "Short Courses pathway"
    And I should see "Not installed"
