@local @local_educheckoutsms_core
Feature: Manage EducheckoutSMS Platform certificate templates
  In order to brand issued certificates
  As an administrator
  I need to create, edit, and delete certificate templates

  Background:
    Given I log in as "admin"

  Scenario: The template list starts empty and offers an add action
    When I navigate to "EducheckoutSMS Platform > Certificates > Certificate templates" in site administration
    Then I should see "No certificate templates have been created yet"
    And I should see "Add template"

  Scenario: Administrator creates, edits, and deletes a certificate template
    When I navigate to "EducheckoutSMS Platform > Certificates > Certificate templates" in site administration
    And I press "Add template"
    And I set the field "Template name" to "Graduation certificate"
    And I set the field "Certificate body" to "<h1>{{holdername}}</h1>"
    And I press "Save changes"
    Then I should see "Certificate template saved."
    And I should see "Graduation certificate"
    And "Preview" "link" should exist in the "Graduation certificate" "table_row"
    When I click on "Edit" "link" in the "Graduation certificate" "table_row"
    And I set the field "Template name" to "Graduation certificate v2"
    And I press "Save changes"
    Then I should see "Certificate template saved."
    And I should see "Graduation certificate v2"
    When I click on "Delete" "link" in the "Graduation certificate v2" "table_row"
    Then I should see "Delete the certificate template"
    When I press "Continue"
    Then I should see "Certificate template deleted."
    And I should not see "Graduation certificate v2"

  Scenario: A site default cannot also be scoped to a pathway
    When I navigate to "EducheckoutSMS Platform > Certificates > Certificate templates" in site administration
    And I press "Add template"
    And I set the field "Template name" to "Conflicting default"
    And I set the field "Certificate body" to "<p>{{code}}</p>"
    And I set the field "Pathway" to "VET pathway"
    And I set the field "Site default" to "1"
    And I press "Save changes"
    Then I should see "A site default applies to every pathway"
