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
 * Tests for the rubric_grading system report.
 *
 * @package    report_rubricgrading
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace reportbuilder\local\systemreports;

use advanced_testcase;
use cm_info;
use context_module;
use core_reportbuilder\local\report\column;
use core_reportbuilder\system_report_factory;
use lang_string;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use ReflectionMethod;
use report_rubricgrading\local\mod\assign;
use report_rubricgrading\local\plugin_base;
use report_rubricgrading\reportbuilder\local\systemreports\rubric_grading;
use stdClass;
use xmldb_table;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Tests for rubric_grading.
 */
#[CoversClass(rubric_grading::class)]
final class rubric_grading_test extends advanced_testcase {
    /**
     * Text columns are nullable in the pivot table, so their default formatting must accept null.
     */
    public function test_text_columns_format_null_as_empty(): void {
        $this->resetAfterTest();

        $plugin = new class ($this->get_assign_cm_info()) extends assign {
            #[\Override]
            public function method_has_level_definitions(): bool {
                return true;
            }
        };
        $columns = $this->define_columns($plugin, [$this->get_criterion()]);

        foreach (['crit1_leveldef', 'crit1_remark', 'overallfeedback'] as $name) {
            $this->assertArrayHasKey($name, $columns);
            $this->assertEmpty($this->format($columns[$name], null), "Column {$name} should format null as empty");
            $this->assertSame('Some text', $this->format($columns[$name], 'Some text'));
        }
    }

    /**
     * A student graded by rubric with no overall feedback comment has a null overallfeedback.
     */
    public function test_report_renders_when_student_has_no_overall_feedback(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $cm = $this->get_assign_cm_info((int)$course->id);
        $context = context_module::instance($cm->id);

        /** @var \gradingform_rubric_generator $rubricgenerator */
        $rubricgenerator = $generator->get_plugin_generator('gradingform_rubric');
        $controller = $rubricgenerator->get_test_rubric($context, 'mod_assign', 'submissions');

        // Grade the student through the rubric, without an overall feedback comment.
        $assign = new \assign($context, $cm, $course);
        $grade = $assign->get_user_grade($student->id, true);
        $data = $rubricgenerator->get_test_form_data($controller, (int)$grade->id, 1, 'Several spelling mistakes.', 0, '');
        $instance = $controller->create_instance(get_admin()->id, (int)$grade->id);
        $grade->grade = $instance->submit_and_get_grade($data, (int)$grade->id);
        $grade->grader = get_admin()->id;
        $DB->update_record('assign_grades', $grade);
        $this->assertFalse($DB->record_exists('assignfeedback_comments', ['grade' => $grade->id]));

        $PAGE->set_url('/report/rubricgrading/index.php', ['cmid' => $cm->id]);
        $report = system_report_factory::create(rubric_grading::class, $context, '', '', 0, ['cmid' => $cm->id]);
        $html = $report->output();

        $this->assertStringContainsString(fullname($student), $html);
        $this->assertStringContainsString('Several spelling mistakes.', $html);

        // The report never drops its temp table, which the test framework reports as an error.
        $DB->get_manager()->drop_table(new xmldb_table('tmp_rubricpivot'));
    }

    /**
     * Run rubric_grading::define_columns() without building the pivot table.
     *
     * @param plugin_base $plugin
     * @param array $criteria
     * @return column[] Report columns keyed by column name.
     */
    private function define_columns(plugin_base $plugin, array $criteria): array {
        $report = (new ReflectionClass(rubric_grading::class))->newInstanceWithoutConstructor();

        $annotate = new ReflectionMethod($report, 'annotate_entity');
        $entity = (new ReflectionClass(rubric_grading::class))->getConstant('ENTITY');
        $annotate->invoke($report, $entity, new lang_string('pluginname', 'report_rubricgrading'));

        $define = new ReflectionMethod($report, 'define_columns');
        $define->invoke($report, 'rp', $criteria, $plugin);

        $columns = [];
        foreach ($report->get_columns() as $column) {
            $columns[$column->get_name()] = $column;
        }
        return $columns;
    }

    /**
     * Format a value through a column's callbacks, as the report table would.
     *
     * @param column $column
     * @param mixed $value Raw value of the column's first field.
     * @return mixed
     */
    private function format(column $column, $value) {
        $fields = $column->get_fields();
        $alias = substr($fields[0], strrpos($fields[0], ' AS ') + 4);

        return $column->format_value([$alias => $value]);
    }

    /**
     * Get a criterion as returned by rubric_grading::get_criteria().
     * @return stdClass
     */
    private function get_criterion(): stdClass {
        return (object)['id' => 5, 'description' => 'Grammar', 'sortorder' => 0];
    }

    /**
     * Create an assignment and return its course module.
     * @param int|null $courseid Course to add it to, or null to create one.
     * @return cm_info
     */
    private function get_assign_cm_info(?int $courseid = null): cm_info {
        $courseid ??= (int)$this->getDataGenerator()->create_course()->id;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $courseid]);

        $modinfo = get_fast_modinfo($courseid);
        return $modinfo->get_cm($assign->cmid);
    }
}