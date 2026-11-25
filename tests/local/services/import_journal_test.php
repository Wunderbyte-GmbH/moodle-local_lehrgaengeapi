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
 * Tests for import_journal.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\services;

/**
 * Tests for import_journal: one journal row per change of an import run, used to undo it.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class import_journal_test extends \advanced_testcase {
    /**
     * Journal rows of a run, in the order they were written.
     *
     * @param int $runid
     * @return \stdClass[]
     */
    private function rows(int $runid): array {
        global $DB;
        return array_values($DB->get_records('local_lehrgaengeapi_import_action', ['runid' => $runid], 'id ASC'));
    }

    /**
     * Each recorded change becomes one row with its action and the affected ids.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal
     */
    public function test_records_each_change_with_its_ids(): void {
        $this->resetAfterTest(true);
        $journal = new import_journal(7);

        $journal->course_created(11);
        $journal->user_created(21);
        $journal->enrolled(21, 11);
        $journal->completed(21, 11);
        $journal->group_created(31, 11);
        $journal->group_member_added(31, 21, 11);

        $rows = $this->rows(7);
        $this->assertSame([
            import_journal::ACTION_COURSE_CREATED,
            import_journal::ACTION_USER_CREATED,
            import_journal::ACTION_ENROLLED,
            import_journal::ACTION_COMPLETED,
            import_journal::ACTION_GROUP_CREATED,
            import_journal::ACTION_GROUP_MEMBER_ADDED,
        ], array_column($rows, 'action'));

        $this->assertSame([null, 21, 21, 21, null, 21], array_map(
            static fn($r) => $r->userid === null ? null : (int)$r->userid,
            $rows
        ));
        $this->assertSame([11, null, 11, 11, 11, 11], array_map(
            static fn($r) => $r->courseid === null ? null : (int)$r->courseid,
            $rows
        ));
        $this->assertSame(31, (int)$rows[4]->groupid);
        $this->assertSame(31, (int)$rows[5]->groupid);
        $this->assertNull($rows[2]->data);
    }

    /**
     * Before an unenrolment the journal keeps what is needed to enrol the user again:
     * enrolment instance, status, time span, roles and groups of the course.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal::unenrolling
     */
    public function test_unenrolling_keeps_what_is_needed_to_restore(): void {
        global $DB;
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $studentrole = (int)$DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $teacherrole = (int)$DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        enrol_get_plugin('manual')->enrol_user($instance, $user->id, $studentrole, 1000, 2000, ENROL_USER_SUSPENDED);
        role_assign($teacherrole, $user->id, \context_course::instance($course->id)->id);
        $group1 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $group2 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group1, $user->id);
        groups_add_member($group2, $user->id);

        (new import_journal(8))->unenrolling((int)$user->id, (int)$course->id, $instance);

        $rows = $this->rows(8);
        $this->assertCount(1, $rows);
        $this->assertSame(import_journal::ACTION_UNENROLLED, $rows[0]->action);
        $this->assertSame((int)$user->id, (int)$rows[0]->userid);
        $this->assertSame((int)$course->id, (int)$rows[0]->courseid);

        $data = json_decode($rows[0]->data, true);
        $this->assertSame((int)$instance->id, $data['enrolid']);
        $this->assertSame(ENROL_USER_SUSPENDED, $data['status']);
        $this->assertSame(1000, $data['timestart']);
        $this->assertSame(2000, $data['timeend']);
        $this->assertEqualsCanonicalizing([$studentrole, $teacherrole], $data['roleids']);
        $this->assertEqualsCanonicalizing([(int)$group1->id, (int)$group2->id], $data['groupids']);
    }

    /**
     * A user who is not enrolled in the instance leaves no journal row - there is nothing to restore.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal::unenrolling
     */
    public function test_unenrolling_a_not_enrolled_user_records_nothing(): void {
        global $DB;
        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);

        (new import_journal(9))->unenrolling((int)$user->id, (int)$course->id, $instance);

        $this->assertSame([], $this->rows(9));
    }

    /**
     * Without a run (tests, linking, ad-hoc use of the services) nothing is written.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal
     */
    public function test_journal_without_run_writes_nothing(): void {
        global $DB;
        $this->resetAfterTest(true);
        $journal = new import_journal(null);

        $journal->course_created(11);
        $journal->user_created(21);
        $journal->enrolled(21, 11);

        $this->assertFalse($journal->is_active());
        $this->assertTrue((new import_journal(1))->is_active());
        $this->assertSame(0, $DB->count_records('local_lehrgaengeapi_import_action'));
    }

    /**
     * Purging removes the journal of every run but the given one.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal::purge_all_except
     */
    public function test_purge_all_except_keeps_one_run(): void {
        global $DB;
        $this->resetAfterTest(true);
        (new import_journal(1))->user_created(5);
        (new import_journal(2))->user_created(6);
        (new import_journal(2))->course_created(7);

        $this->assertSame(1, import_journal::purge_all_except(2));
        $this->assertSame(0, $DB->count_records('local_lehrgaengeapi_import_action', ['runid' => 1]));
        $this->assertSame(2, $DB->count_records('local_lehrgaengeapi_import_action', ['runid' => 2]));
    }

    /**
     * The confirmation page shows how many changes of each kind an undo would revert.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal::count_by_action
     */
    public function test_count_by_action(): void {
        $this->resetAfterTest(true);
        $journal = new import_journal(4);
        $journal->user_created(1);
        $journal->user_created(2);
        $journal->enrolled(1, 9);
        (new import_journal(5))->course_created(9);

        $this->assertSame(
            [import_journal::ACTION_ENROLLED => 1, import_journal::ACTION_USER_CREATED => 2],
            import_journal::count_by_action(4)
        );
        $this->assertSame([], import_journal::count_by_action(6));
    }

    /**
     * Every action has a readable label for the confirmation page and the undo report.
     *
     * @covers \local_lehrgaengeapi\local\services\import_journal::action_label
     */
    public function test_every_action_has_a_label(): void {
        $actions = [
            import_journal::ACTION_COURSE_CREATED,
            import_journal::ACTION_USER_CREATED,
            import_journal::ACTION_ENROLLED,
            import_journal::ACTION_UNENROLLED,
            import_journal::ACTION_COMPLETED,
            import_journal::ACTION_GROUP_CREATED,
            import_journal::ACTION_GROUP_MEMBER_ADDED,
        ];
        foreach ($actions as $action) {
            $label = import_journal::action_label($action);
            $this->assertNotSame('', $label);
            $this->assertStringNotContainsString('[[', $label);
        }
    }
}
