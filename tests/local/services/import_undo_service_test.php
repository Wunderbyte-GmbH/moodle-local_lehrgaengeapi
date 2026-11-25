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
 * Tests for import_undo_service.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\services;

use local_lehrgaengeapi\local\repository\coursemap_repository;
use local_lehrgaengeapi\local\repository\import_run_repository;
use local_lehrgaengeapi\local\repository\usermap_repository;
use local_lehrgaengeapi\local\users\users_creator;

/**
 * Tests for import_undo_service: reverts exactly what one import run did, only for the latest run, once.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class import_undo_service_test extends \advanced_testcase {
    /** @var import_run_repository */
    private import_run_repository $runs;

    /**
     * Set up.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->runs = new import_run_repository();
    }

    /**
     * Finished import run with one journal row, so it is undoable.
     *
     * @return int
     */
    private function finished_import_run(): int {
        $run = $this->runs->start(null, null);
        $this->runs->mark_success((int)$run->id, []);
        (new import_journal((int)$run->id))->user_created((int)$this->getDataGenerator()->create_user()->id);
        return (int)$run->id;
    }

    /**
     * Undo removes what the run created and restores what it removed - and nothing else:
     * course, user, group, enrolment and completion of the run go, the unenrolled user is back
     * with role, time span and group, everything that existed before stays.
     *
     * @covers \local_lehrgaengeapi\local\services\import_undo_service::undo
     */
    public function test_undo_reverts_exactly_what_the_run_did(): void {
        global $DB;

        // Before the run: course B with an old participant in an old group, an old user elsewhere.
        $courseb = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $instance = $DB->get_record('enrol', ['courseid' => $courseb->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $old = $this->getDataGenerator()->create_user();
        enrol_get_plugin('manual')->enrol_user($instance, $old->id, (int)$instance->roleid, 1000, 0);
        $oldgroup = $this->getDataGenerator()->create_group(['courseid' => $courseb->id, 'name' => 'Alt']);
        groups_add_member($oldgroup, $old->id);
        (new usermap_repository())->set_userid('U-OLD', (int)$old->id);
        $untouched = $this->getDataGenerator()->create_user();

        // The run: creates course C, creates a user, enrols and completes them in B (new group),
        // and unenrols the old participant from B.
        $run = $this->runs->start(null, null);
        $journal = new import_journal((int)$run->id);
        $coursec = $this->getDataGenerator()->create_course();
        $journal->course_created((int)$coursec->id);
        (new coursemap_repository())->set_courseid('LG-C', (int)$coursec->id);

        $creator = new users_creator();
        $creator->set_journal($journal);
        $creator->create([['id' => 'U-NEW', 'initialId' => 'u-new', 'vorname' => 'Neu', 'nachname' => 'User']]);
        $new = $DB->get_record('user', ['idnumber' => 'U-NEW', 'deleted' => 0], '*', MUST_EXIST);
        // Conflicts do not stop the undo: the new user has already logged in.
        $DB->set_field('user', 'lastaccess', time(), ['id' => $new->id]);

        $assigner = new participant_course_assigner();
        $assigner->set_journal($journal);
        $assigner->assign([
            ['id' => 'U-NEW', 'status' => 'S050_TEILGENOMMEN_KREIS'],
            ['id' => 'U-OLD', 'status' => 'S090_ZURUECKGESTELLT_LAND'],
        ], (int)$courseb->id, ['startTag' => '01.02.2026']);
        $this->runs->mark_success((int)$run->id, []);
        $newgroupid = (int)$DB->get_field('groups', 'id', ['courseid' => $courseb->id, 'name' => 'G01 (01.02.2026)'], MUST_EXIST);
        $this->assertFalse(is_enrolled(\context_course::instance($courseb->id), $old->id));

        $undo = $this->runs->start(null, 2, import_run_repository::RUNTYPE_UNDO);
        $summary = (new import_undo_service())->undo((int)$run->id, (int)$undo->id);

        // Created by the run: gone.
        $this->assertFalse($DB->record_exists('course', ['id' => $coursec->id]));
        $this->assertFalse($DB->record_exists('local_lehrgaengeapi_coursemap', ['externalid' => 'LG-C']));
        $this->assertSame(1, (int)$DB->get_field('user', 'deleted', ['id' => $new->id]));
        $this->assertFalse($DB->record_exists('local_lehrgaengeapi_usermap', ['userid' => $new->id]));
        $this->assertFalse($DB->record_exists('groups', ['id' => $newgroupid]));
        $this->assertFalse($DB->record_exists('course_completions', ['userid' => $new->id, 'course' => $courseb->id]));

        // Removed by the run: back, with its time span, role and group.
        $context = \context_course::instance($courseb->id);
        $this->assertTrue(is_enrolled($context, $old->id));
        $this->assertSame(1000, (int)$DB->get_field('user_enrolments', 'timestart', ['enrolid' => $instance->id, 'userid' => $old->id]));
        $this->assertTrue(user_has_role_assignment($old->id, (int)$instance->roleid, $context->id));
        $this->assertTrue(groups_is_member($oldgroup->id, $old->id));

        // Existing before the run: untouched.
        $this->assertTrue($DB->record_exists('course', ['id' => $courseb->id]));
        $this->assertTrue($DB->record_exists('groups', ['id' => $oldgroup->id]));
        $this->assertSame(0, (int)$DB->get_field('user', 'deleted', ['id' => $old->id]));
        $this->assertSame(0, (int)$DB->get_field('user', 'deleted', ['id' => $untouched->id]));

        $this->assertSame(1, $summary['reverted'][import_journal::ACTION_COURSE_CREATED]);
        $this->assertSame(1, $summary['reverted'][import_journal::ACTION_USER_CREATED]);
        $this->assertSame(1, $summary['reverted'][import_journal::ACTION_UNENROLLED]);
        $this->assertSame([], $summary['errors']);
        $this->assertSame((int)$undo->id, (int)$this->runs->get((int)$run->id)->undonebyrunid);
    }

    /**
     * Only the latest import run can be undone; linking and undo runs in between do not count.
     *
     * @covers \local_lehrgaengeapi\local\services\import_undo_service::can_undo
     */
    public function test_only_the_latest_import_run_can_be_undone(): void {
        $first = $this->finished_import_run();
        $second = $this->finished_import_run();
        $this->runs->start(null, 2, import_run_repository::RUNTYPE_LINK);

        $service = new import_undo_service();
        $this->assertFalse($service->can_undo($first));
        $this->assertTrue($service->can_undo($second));
    }

    /**
     * An undone run cannot be undone again - not even if it is still the latest import run.
     *
     * @covers \local_lehrgaengeapi\local\services\import_undo_service::undo
     */
    public function test_undone_run_cannot_be_undone_again(): void {
        $runid = $this->finished_import_run();
        $service = new import_undo_service();
        $service->undo($runid, (int)$this->runs->start(null, 2, import_run_repository::RUNTYPE_UNDO)->id);

        $this->assertFalse($service->can_undo($runid));
        $this->expectException(\moodle_exception::class);
        $service->undo($runid, (int)$this->runs->start(null, 2, import_run_repository::RUNTYPE_UNDO)->id);
    }

    /**
     * Running runs, runs without a journal (from before the feature) and non-import runs are not undoable.
     *
     * @covers \local_lehrgaengeapi\local\services\import_undo_service::can_undo
     */
    public function test_running_journal_less_and_foreign_runs_cannot_be_undone(): void {
        $service = new import_undo_service();

        $old = $this->runs->start(null, null);
        $this->runs->mark_success((int)$old->id, []);
        $this->assertFalse($service->can_undo((int)$old->id), 'Run without journal');

        $running = $this->runs->start(null, null);
        (new import_journal((int)$running->id))->user_created(2);
        $this->assertFalse($service->can_undo((int)$running->id), 'Running run');

        $link = $this->runs->start(null, 2, import_run_repository::RUNTYPE_LINK);
        $this->assertFalse($service->can_undo((int)$link->id), 'Linking run');
        $this->assertFalse($service->can_undo(99999), 'Missing run');
    }

    /**
     * A run that ended with an error is undoable: it changed things up to the error.
     *
     * @covers \local_lehrgaengeapi\local\services\import_undo_service::can_undo
     */
    public function test_failed_run_can_be_undone(): void {
        $run = $this->runs->start(null, null);
        (new import_journal((int)$run->id))->user_created((int)$this->getDataGenerator()->create_user()->id);
        $this->runs->mark_error((int)$run->id, 'Abbruch');

        $this->assertTrue((new import_undo_service())->can_undo((int)$run->id));
    }

    /**
     * Objects that are already gone (e.g. course deleted by hand) are skipped, not reported as error.
     *
     * @covers \local_lehrgaengeapi\local\services\import_undo_service::undo
     */
    public function test_objects_already_gone_are_skipped(): void {
        $run = $this->runs->start(null, null);
        $journal = new import_journal((int)$run->id);
        $course = $this->getDataGenerator()->create_course();
        $journal->course_created((int)$course->id);
        $journal->enrolled(3, (int)$course->id);
        $this->runs->mark_success((int)$run->id, []);
        delete_course($course, false);

        $summary = (new import_undo_service())->undo(
            (int)$run->id,
            (int)$this->runs->start(null, 2, import_run_repository::RUNTYPE_UNDO)->id
        );

        $this->assertSame(1, $summary['skipped'][import_journal::ACTION_COURSE_CREATED]);
        $this->assertSame(1, $summary['skipped'][import_journal::ACTION_ENROLLED]);
        $this->assertSame([], $summary['errors']);
    }
}
