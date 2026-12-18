@tool @tool_imageoptimizer
Feature: Teachers can opt a course out of image optimization
  In order to keep a course's original images untouched
  As a teacher
  I need to opt my course out of image optimization

  Background:
    Given the following "courses" exist:
      | fullname | shortname | summary |
      | Course 1 | C1        |         |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | teacher2 | Teacher   | Two      |
      | student1 | Student   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | teacher        |
      | student1 | C1     | student        |

  Scenario: A teacher enables a course and chooses formats when the site default is off
    Given the following config values are set as admin:
      | enabled | 0 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "Image optimization" in current page administration
    Then I set the field "Optimize images in this course" to "Use the site default (No)"
    And the field "Optimize images in this course" matches value "-1"
    And I set the field "Optimize images in this course" to "Yes"
    And I set the field "Choose formats for this course instead of the site defaults" to "1"
    And I set the field "PNG" to "1"
    And I press "Save changes"
    And I should see "Changes saved"
    And the field "Optimize images in this course" matches value "1"
    And the field "PNG" matches value "1"
    And I set the field "Optimize images in this course" to "Use the site default (No)"
    And I press "Save changes"
    And the field "Optimize images in this course" matches value "-1"

  Scenario: The inherited activation choice shows the current site default
    Given the following config values are set as admin:
      | enabled | 1 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "Image optimization" in current page administration
    Then I set the field "Optimize images in this course" to "Use the site default (Yes)"
    And the field "Optimize images in this course" matches value "-1"
    And I set the field "Optimize images in this course" to "No"
    And I press "Save changes"
    And the field "Optimize images in this course" matches value "0"
    When I set the field "Optimize images in this course" to "Use the site default (Yes)"
    And I press "Save changes"
    Then the field "Optimize images in this course" matches value "-1"

  Scenario: A student cannot reach the opt-out page
    Given I am on the "C1" "Course" page logged in as "student1"
    Then "Image optimization" "link" should not exist in current page administration

  Scenario: The course report remains available when opt-outs are disabled
    Given the following config values are set as admin:
      | allowcourseoptout | 0 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "Image optimization" in current page administration
    Then I should see "Course image optimization report"
    And I should see "The administrator did not allow courses to change image optimization settings."
    And "Optimize images in this course" "field" should not exist

  Scenario: The course report can be disabled without disabling the opt-out
    Given the following config values are set as admin:
      | allowcoursereport | 0 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "Image optimization" in current page administration
    Then I should not see "Course image optimization report"
    And "Download this list (CSV)" "link" should not exist
    And "Optimize images in this course" "field" should exist

  Scenario: A previously displayed CSV link cannot be used after the report is disabled
    Given the following config values are set as admin:
      | allowcoursereport | 1 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Image optimization" in current page administration
    And the following config values are set as admin:
      | allowcoursereport | 0 | tool_imageoptimizer |
    When I click on "Download this list (CSV)" "link"
    Then I should see "The administrator has disabled the course image optimization report."

  Scenario: The course navigation link is hidden when both course features are disabled
    Given the following config values are set as admin:
      | allowcourseoptout | 0 | tool_imageoptimizer |
      | allowcoursereport | 0 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    Then "Image optimization" "link" should not exist in current page administration

  Scenario: The administrator can view the task status and open its schedule
    Given I log in as "admin"
    When I navigate to "Reports > Image optimization report" in site administration
    Then I should see "Scheduled optimization task"
    And I should see "processes queued reoptimizations"
    And I should see "Each run considers up to 200 files, including reoptimizations."
    And I should see "Images not reached yet may be processed in later runs."
    And I should see "Optimized files"
    And I should not see "Top 5 files by space saved"
    And I should not see "Five most recent optimizations"
    And I should see "Last run"
    And I should see "Next run"
    When I follow "View scheduled task"
    Then "process_images" "text" should exist in the "tr.table-primary" "css_element"

  Scenario: The administrator must confirm a manual reoptimization
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Image optimizer" in site administration
    And I should see "Save any changes to the settings before re-running image optimization."
    When I follow "Re-run image optimization"
    Then I should see "Images that were already reduced are re-encoded only if the current settings would change them"
    And the field "Also re-encode images that were already reduced, even when the current settings would not change them" matches value "0"
    When I follow "Cancel"
    Then I should see "Scheduled optimization task"
    When I follow "Re-run image optimization"
    And I set the field "Also re-encode images that were already reduced, even when the current settings would not change them" to "1"
    And I press "Re-run image optimization"
    Then I should see "There are no previously examined images to re-evaluate."

  Scenario: Nothing is saved once the administrator disallows opt-outs
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Image optimization" in current page administration
    And I set the field "Optimize images in this course" to "No"
    And the following config values are set as admin:
      | allowcourseoptout | 0 | tool_imageoptimizer |
    When I press "Save changes"
    Then I should see "The administrator did not allow courses to change image optimization settings."
    And I should not see "Changes saved"
    And the following config values are set as admin:
      | allowcourseoptout | 1 | tool_imageoptimizer |
    And I am on the "C1" "Course" page
    And I navigate to "Image optimization" in current page administration
    And the field "Optimize images in this course" matches value "-1"

  Scenario: A non-editing teacher sees the course report but cannot opt the course out
    Given I am on the "C1" "Course" page logged in as "teacher2"
    When I navigate to "Image optimization" in current page administration
    Then I should see "Course image optimization report"
    And I should see "Optimized files"
    And I should not see "Top 5 files by space saved"
    And I should not see "Five most recent optimizations"
    And "Optimize images in this course" "field" should not exist
    And I should not see "The administrator did not allow courses to change image optimization settings."
