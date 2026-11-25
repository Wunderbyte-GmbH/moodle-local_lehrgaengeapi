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
 * Tests for participant_course_assigner.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\services;

use context_course;
use local_lehrgaengeapi\local\repository\usermap_repository;
use local_lehrgaengeapi\local\services\import_journal;
use local_lehrgaengeapi\local\services\participant_course_assigner;

/**
 * Tests for participant_course_assigner.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class participant_course_assigner_test extends \advanced_testcase {
    /**
     * BESTANDEN state enrolls and marks completion.
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::assign
     */
    public function test_assign_bestanden_enrolls_and_completes(): void {
        global $DB;

        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course([
            'enablecompletion' => 1,
        ]);
        $user = $this->getDataGenerator()->create_user();

        $repo = new usermap_repository();
        $repo->set_userid('INIT-100', (int)$user->id);

        $assigner = new participant_course_assigner();
        $report = $assigner->assign([
            [
                'id' => 'INIT-100',
                'initialId' => 'INIT-100',
                'status' => 'S050_TEILGENOMMEN_KREIS',
            ],
        ], (int)$course->id, []);

        $this->assertSame(0, $report['skipped']);
        $this->assertSame(1, $report['enrolled']);
        $this->assertSame(1, $report['completed']);

        $context = context_course::instance((int)$course->id);
        $this->assertTrue(is_enrolled($context, (int)$user->id, '', true));

        $completion = $DB->get_record('course_completions', [
            'userid' => (int)$user->id,
            'course' => (int)$course->id,
        ], 'timecompleted', IGNORE_MISSING);

        $this->assertNotEmpty($completion);
        $this->assertNotEmpty($completion->timecompleted);
    }

    /**
     * STORNIERT state unenrolls an already enrolled participant.
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::assign
     */
    public function test_assign_storniert_unenrolls_user(): void {
        global $DB;

        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $manualinstance = $DB->get_record('enrol', [
            'courseid' => (int)$course->id,
            'enrol' => 'manual',
        ], '*', MUST_EXIST);

        $plugin = enrol_get_plugin('manual');
        $plugin->enrol_user($manualinstance, (int)$user->id, (int)$manualinstance->roleid);

        $repo = new usermap_repository();
        $repo->set_userid('INIT-200', (int)$user->id);

        $assigner = new participant_course_assigner();
        $report = $assigner->assign([
            [
                'id' => 'INIT-200',
                'initialId' => 'INIT-200',
                'status' => 'S100_STORNIERT_KREIS',
            ],
        ], (int)$course->id, []);

        $this->assertSame(0, $report['skipped']);
        $this->assertSame(1, $report['unenrolled']);

        $context = context_course::instance((int)$course->id);
        $this->assertFalse(is_enrolled($context, (int)$user->id, '', true));
    }

    /**
     * Every outcome is counted once; per-participant details are no longer part of the report,
     * even when the removed detailcourseids setting is still stored from an older version.
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::assign
     */
    public function test_assign_counts_each_outcome_without_details(): void {
        global $DB;

        $this->resetAfterTest(true);
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        set_config('detailcourseids', (string)$course->id, 'local_lehrgaengeapi');

        $passed = $this->getDataGenerator()->create_user();
        $noop = $this->getDataGenerator()->create_user();
        $left = $this->getDataGenerator()->create_user();
        $stranger = $this->getDataGenerator()->create_user();

        $manualinstance = $DB->get_record('enrol', ['courseid' => (int)$course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->enrol_user($manualinstance, (int)$left->id, (int)$manualinstance->roleid);

        $repo = new usermap_repository();
        $repo->set_userid('D-1', (int)$passed->id);
        $repo->set_userid('D-2', (int)$noop->id);
        $repo->set_userid('D-3', (int)$left->id);
        $repo->set_userid('D-4', (int)$stranger->id);

        $report = (new participant_course_assigner())->assign([
            ['id' => 'D-1', 'status' => 'S050_TEILGENOMMEN_KREIS'],
            // ANGEMELDET outside the own organisation is a no-op.
            ['id' => 'D-2', 'status' => 'S010_ANGEMELDET_GEMEINDE'],
            ['id' => 'D-3', 'status' => 'S090_ZURUECKGESTELLT_LAND'],
            ['id' => 'D-4', 'status' => 'S090_ZURUECKGESTELLT_LAND'],
            ['id' => 'D-UNKNOWN', 'status' => 'S050_TEILGENOMMEN_KREIS'],
            ['status' => 'S050_TEILGENOMMEN_KREIS'],
        ], (int)$course->id, []);

        $this->assertArrayNotHasKey('details', $report);
        $this->assertSame(1, $report['enrolled']);
        $this->assertSame(1, $report['noop']);
        $this->assertSame(1, $report['unenrolled']);
        $this->assertSame(1, $report['alreadyunenrolled']);
        $this->assertSame(1, $report['completed']);
        $this->assertSame(2, $report['skipped']);
    }

    /**
     * Journal actions of a run, in the order they were written.
     *
     * @param int $runid
     * @return string[]
     */
    private function journal_actions(int $runid): array {
        global $DB;
        return array_values($DB->get_fieldset_select(
            'local_lehrgaengeapi_import_action',
            'action',
            'runid = :runid ORDER BY id',
            ['runid' => $runid]
        ));
    }

    /**
     * Course with completion, one mapped user and the payload of a Lehrgang with a start date (for its group).
     *
     * @return array [course, user, participant, payload]
     */
    private function journal_fixture(): array {
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_user();
        (new usermap_repository())->set_userid('J-1', (int)$user->id);
        $participant = ['id' => 'J-1', 'status' => 'S050_TEILGENOMMEN_KREIS'];
        return [$course, $user, $participant, ['startTag' => '01.02.2026']];
    }

    /**
     * With a journal every change of the assigner is recorded: enrolment, new group,
     * group membership and completion.
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::set_journal
     */
    public function test_journal_records_enrolment_group_and_completion(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$course, $user, $participant, $payload] = $this->journal_fixture();

        $assigner = new participant_course_assigner();
        $assigner->set_journal(new import_journal(5));
        $assigner->assign([$participant], (int)$course->id, $payload);

        $this->assertSame([
            import_journal::ACTION_ENROLLED,
            import_journal::ACTION_GROUP_CREATED,
            import_journal::ACTION_GROUP_MEMBER_ADDED,
            import_journal::ACTION_COMPLETED,
        ], $this->journal_actions(5));

        $groupid = (int)$DB->get_field('groups', 'id', ['courseid' => $course->id], MUST_EXIST);
        $rows = array_values($DB->get_records('local_lehrgaengeapi_import_action', ['runid' => 5], 'id ASC'));
        $this->assertSame($groupid, (int)$rows[1]->groupid);
        $this->assertSame($groupid, (int)$rows[2]->groupid);
        $this->assertSame((int)$user->id, (int)$rows[2]->userid);
        $this->assertSame((int)$course->id, (int)$rows[3]->courseid);
    }

    /**
     * What was already there before the run is not recorded: an undo must not remove it.
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::set_journal
     */
    public function test_journal_skips_what_already_existed(): void {
        $this->resetAfterTest(true);
        [$course, , $participant, $payload] = $this->journal_fixture();

        $first = new participant_course_assigner();
        $first->set_journal(new import_journal(6));
        $first->assign([$participant], (int)$course->id, $payload);

        $second = new participant_course_assigner();
        $second->set_journal(new import_journal(7));
        $report = $second->assign([$participant], (int)$course->id, $payload);

        $this->assertSame(1, $report['alreadyenrolled']);
        $this->assertSame([], $this->journal_actions(7));
    }

    /**
     * An unenrolment is recorded with the groups the user had, before Moodle deletes them.
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::set_journal
     */
    public function test_journal_records_unenrolment_with_groups(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$course, $user, , ] = $this->journal_fixture();
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->enrol_user($instance, (int)$user->id, (int)$instance->roleid);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group, $user->id);

        $assigner = new participant_course_assigner();
        $assigner->set_journal(new import_journal(8));
        $report = $assigner->assign([['id' => 'J-1', 'status' => 'S090_ZURUECKGESTELLT_LAND']], (int)$course->id, []);

        $this->assertSame(1, $report['unenrolled']);
        $this->assertSame([import_journal::ACTION_UNENROLLED], $this->journal_actions(8));
        $data = json_decode($DB->get_field('local_lehrgaengeapi_import_action', 'data', ['runid' => 8]), true);
        $this->assertSame([(int)$group->id], $data['groupids']);
    }

    /**
     * Without a journal the assigner records nothing (linking, tests).
     *
     * @covers \local_lehrgaengeapi\local\services\participant_course_assigner::assign
     */
    public function test_without_journal_nothing_is_recorded(): void {
        global $DB;
        $this->resetAfterTest(true);
        [$course, , $participant, $payload] = $this->journal_fixture();

        (new participant_course_assigner())->assign([$participant], (int)$course->id, $payload);

        $this->assertSame(0, $DB->count_records('local_lehrgaengeapi_import_action'));
    }
}
