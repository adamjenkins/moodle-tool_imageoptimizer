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
      | student1 | Student   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: A teacher opts the course out and back in, also while optimization is off
    Given the following config values are set as admin:
      | enabled | 0 | tool_imageoptimizer |
    And I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "Image optimization" in current page administration
    Then I should see "Image optimization is currently switched off on this site."
    And I set the field "Do not optimize the images of this course" to "1"
    And I press "Save changes"
    And I should see "Changes saved"
    And the field "Do not optimize the images of this course" matches value "1"
    And I set the field "Do not optimize the images of this course" to "0"
    And I press "Save changes"
    And the field "Do not optimize the images of this course" matches value "0"

  Scenario: A student cannot reach the opt-out page
    Given I am on the "C1" "Course" page logged in as "student1"
    Then "Image optimization" "link" should not exist in current page administration

  Scenario: Nothing is saved once the administrator disallows opt-outs
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Image optimization" in current page administration
    And I set the field "Do not optimize the images of this course" to "1"
    And the following config values are set as admin:
      | allowcourseoptout | 0 | tool_imageoptimizer |
    When I press "Save changes"
    Then I should see "The administrator did not allow courses to opt out of image optimization."
    And I should not see "Changes saved"
    And the following config values are set as admin:
      | allowcourseoptout | 1 | tool_imageoptimizer |
    And I am on the "C1" "Course" page
    And I navigate to "Image optimization" in current page administration
    And the field "Do not optimize the images of this course" matches value "0"
