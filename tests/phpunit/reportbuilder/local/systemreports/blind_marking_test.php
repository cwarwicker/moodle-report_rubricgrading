<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for student identities in the rubric_grading report under assign blind marking.
 *
 * @package    report_rubricgrading
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace reportbuilder\local\systemreports;

use advanced_testcase;
use context_module;
use core_reportbuilder\system_report_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use report_rubricgrading\reportbuilder\local\systemreports\rubric_grading;
use stdClass;
use xmldb_table;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[CoversClass(rubric_grading::class)]
/**
 * Tests for student identities in the rubric_grading report under assign blind marking.
 *
 * Users without mod/assign:viewblinddetails must see the same participant identifier as
 * the assignment grading table, and never the student's name.
 *
 * @covers \report_rubricgrading\reportbuilder\local\systemreports\rubric_grading
 */
final class blind_marking_test extends advanced_testcase {
    public function test_blind_marking_hides_student_from_teacher(): void {
        $this->resetAfterTest();
        $setup = $this->setup_graded_assignment(['blindmarking' => 1]);

        $this->setUser($setup->teacher);
        $html = $this->render_report((int)$setup->cm->id);

        $this->assertStringNotContainsString(fullname($setup->student), $html);
        $participant = get_string('participant', 'mod_assign') . ' ' .
            \assign::get_uniqueid_for_user_static($setup->cm->instance, $setup->student->id);
        $this->assertStringContainsString($participant, $html);
        // Grading data is still shown.
        $this->assertStringContainsString('Several spelling mistakes.', $html);
    }

    public function test_blind_marking_shows_student_with_viewblinddetails(): void {
        $this->resetAfterTest();
        $setup = $this->setup_graded_assignment(['blindmarking' => 1]);

        // Managers have mod/assign:viewblinddetails by default.
        $manager = $this->getDataGenerator()->create_and_enrol($setup->course, 'manager');
        $this->assertTrue(has_capability('mod/assign:viewblinddetails', context_module::instance($setup->cm->id), $manager));

        $this->setUser($manager);
        $html = $this->render_report((int)$setup->cm->id);

        $this->assertStringContainsString(fullname($setup->student), $html);
    }

    public function test_revealed_identities_are_shown(): void {
        global $DB;
        $this->resetAfterTest();
        $setup = $this->setup_graded_assignment(['blindmarking' => 1]);
        $DB->set_field('assign', 'revealidentities', 1, ['id' => $setup->cm->instance]);

        $this->setUser($setup->teacher);
        $html = $this->render_report((int)$setup->cm->id);

        $this->assertStringContainsString(fullname($setup->student), $html);
    }

    public function test_student_shown_without_blind_marking(): void {
        $this->resetAfterTest();
        $setup = $this->setup_graded_assignment();

        $this->setUser($setup->teacher);
        $html = $this->render_report((int)$setup->cm->id);

        $this->assertStringContainsString(fullname($setup->student), $html);
    }

    /**
     * Create an assignment graded by rubric, with one student graded by a teacher.
     *
     * @param array $options Extra assign instance settings, e.g. blindmarking.
     * @return stdClass With course, cm, teacher and student.
     */
    private function setup_graded_assignment(array $options = []): stdClass {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $assign = $generator->create_module('assign', ['course' => $course->id] + $options);
        $cm = get_fast_modinfo($course)->get_cm($assign->cmid);
        $context = context_module::instance($cm->id);

        // Creating a rubric must be run as a user.
        $this->setUser($teacher);
        /** @var \gradingform_rubric_generator $rubricgenerator */
        $rubricgenerator = $generator->get_plugin_generator('gradingform_rubric');
        $controller = $rubricgenerator->get_test_rubric($context, 'mod_assign', 'submissions');

        $assignment = new \assign($context, $cm, $course);
        $grade = $assignment->get_user_grade($student->id, true);
        $data = $rubricgenerator->get_test_form_data($controller, (int)$grade->id, 1, 'Several spelling mistakes.', 0, '');
        $instance = $controller->create_instance($teacher->id, (int)$grade->id);
        $grade->grade = $instance->submit_and_get_grade($data, (int)$grade->id);
        $grade->grader = $teacher->id;
        $DB->update_record('assign_grades', $grade);

        set_config('supported_plugins', 'assign', 'report_rubricgrading');

        return (object)['course' => $course, 'cm' => $cm, 'teacher' => $teacher, 'student' => $student];
    }

    /**
     * Render the report for the current user.
     *
     * @param int $cmid
     * @return string
     */
    private function render_report(int $cmid): string {
        global $DB, $PAGE;

        $PAGE->set_url('/report/rubricgrading/index.php', ['cmid' => $cmid]);
        $report = system_report_factory::create(
            rubric_grading::class,
            context_module::instance($cmid),
            '',
            '',
            0,
            ['cmid' => $cmid]
        );
        $html = $report->output();

        // The report never drops its temp table, which the test framework reports as an error.
        $DB->get_manager()->drop_table(new xmldb_table('tmp_rubricpivot'));

        return $html;
    }
}