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
 * Tests for assign rubricgrading implementation.
 *
 * @package    report_rubricgrading
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace report_rubricgrading;

use advanced_testcase;
use cm_info;
use ReflectionMethod;
use report_rubricgrading\local\mod\assign;

final class local_mod_assign_test extends advanced_testcase {
    public function test_get_row_key_uses_userid(): void {
        $this->resetAfterTest();

        $plugin = new assign($this->get_assign_cm_info());

        $this->assertSame(42, $plugin->get_row_key((object)['userid' => 42]));
    }

    public function test_alter_hides_user_details_when_blind_marking(): void {
        $this->resetAfterTest();

        $cm = $this->get_assign_cm_info(['blindmarking' => 1]);
        $plugin = new assign($cm);
        $user = $this->getDataGenerator()->create_user();
        $row = $this->make_row($user);

        $this->assertTrue($plugin->alter($row));

        $expected = get_string('participant', 'mod_assign') . ' ' .
            \assign::get_uniqueid_for_user_static($cm->instance, $user->id);
        $this->assertSame($expected, $row->fullname);
        foreach (['firstname', 'lastname', 'firstnamephonetic', 'lastnamephonetic', 'middlename',
                'alternatename', 'email', 'idnumber', 'username'] as $field) {
            $this->assertSame('', $row->{$field}, "Field {$field} should be hidden");
        }
        // Non-identifying fields are left untouched.
        $this->assertSame($user->id, $row->userid);
    }

    public function test_alter_shows_user_details_when_identities_revealed(): void {
        global $DB;
        $this->resetAfterTest();

        $cm = $this->get_assign_cm_info(['blindmarking' => 1]);
        // Identities are revealed after creation, as add_instance() does not set this.
        $DB->set_field('assign', 'revealidentities', 1, ['id' => $cm->instance]);
        $plugin = new assign($cm);
        $user = $this->getDataGenerator()->create_user();
        $row = $this->make_row($user);
        $original = clone $row;

        $this->assertTrue($plugin->alter($row));
        $this->assertEquals($original, $row);
    }

    public function test_alter_leaves_row_unchanged_without_blind_marking(): void {
        $this->resetAfterTest();

        $plugin = new assign($this->get_assign_cm_info());
        $user = $this->getDataGenerator()->create_user();
        $row = $this->make_row($user);
        $original = clone $row;

        $this->assertTrue($plugin->alter($row));
        $this->assertEquals($original, $row);
    }

    private function make_row(\stdClass $user): \stdClass {
        return (object)[
            'userid' => $user->id,
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'firstnamephonetic' => 'fnphonetic',
            'lastnamephonetic' => 'lnphonetic',
            'middlename' => 'middle',
            'alternatename' => 'alternate',
            'email' => $user->email,
            'idnumber' => 'ID123',
            'username' => $user->username,
            'fullname' => fullname($user),
        ];
    }

    private function get_assign_cm_info(array $options = []): cm_info {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id] + $options);

        $modinfo = get_fast_modinfo($course);
        return $modinfo->get_cm($assign->cmid);
    }

    private function invoke_protected(object $instance, string $methodname): string {
        $method = new ReflectionMethod($instance, $methodname);
        $method->setAccessible(true);

        return (string)$method->invoke($instance);
    }
}

