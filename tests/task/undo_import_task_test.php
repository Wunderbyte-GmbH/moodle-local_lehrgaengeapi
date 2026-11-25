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
 * Tests for undo_import_task.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\task;

use local_lehrgaengeapi\local\repository\import_run_repository;
use local_lehrgaengeapi\local\services\import_journal;

/**
 * Tests for undo_import_task: runs the undo of one import run as its own run, under the import lock.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class undo_import_task_test extends \advanced_testcase {
    /**
     * Set up.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Finished import run that created one user.
     *
     * @return array [run id, created user id]
     */
    private function import_run(): array {
        $runs = new import_run_repository();
        $run = $runs->start(null, null);
        $userid = (int)$this->getDataGenerator()->create_user()->id;
        (new import_journal((int)$run->id))->user_created($userid);
        $runs->mark_success((int)$run->id, []);
        return [(int)$run->id, $userid];
    }

    /**
     * Run the task like the admin UI queues it.
     *
     * @param int $runid
     * @param int $userid
     * @return void
     */
    private function run_task(int $runid, int $userid): void {
        $task = new undo_import_task();
        $task->set_custom_data(['runid' => $runid, 'userid' => $userid]);
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Undo run of the test, i.e. the only run of type undo.
     *
     * @return \stdClass
     */
    private function undo_run(): \stdClass {
        global $DB;
        return $DB->get_record('local_lehrgaengeapi_import_run', ['runtype' => import_run_repository::RUNTYPE_UNDO], '*', MUST_EXIST);
    }

    /**
     * The task reverts the run, logs an undo run with the result and notifies who triggered it.
     *
     * @covers \local_lehrgaengeapi\task\undo_import_task::execute
     */
    public function test_execute_undoes_the_run_and_logs_an_undo_run(): void {
        global $DB;
        [$runid, $createduser] = $this->import_run();
        $admin = $this->getDataGenerator()->create_user();
        $sink = $this->redirectMessages();

        $this->run_task($runid, (int)$admin->id);

        $this->assertSame(1, (int)$DB->get_field('user', 'deleted', ['id' => $createduser]));
        $undo = $this->undo_run();
        $this->assertSame(import_run_repository::STATUS_SUCCESS, $undo->status);
        $this->assertSame((int)$admin->id, (int)$undo->triggeredby);
        $this->assertSame((int)$undo->id, (int)(new import_run_repository())->get($runid)->undonebyrunid);

        $summary = import_run_repository::decode_summary($undo);
        $this->assertSame($runid, $summary['importrunid']);
        $this->assertSame(1, $summary['reverted'][import_journal::ACTION_USER_CREATED]);
        $this->assertSame([], $summary['errors']);

        $messages = $sink->get_messages_by_component_and_type('local_lehrgaengeapi', 'importcomplete');
        $this->assertCount(1, $messages);
        $this->assertSame((int)$admin->id, (int)reset($messages)->useridto);
        $this->assertSame(get_string('undorunsuccesssubject', 'local_lehrgaengeapi'), reset($messages)->subject);
    }

    /**
     * While an import holds the lock nothing is reverted; the undo run is logged as skipped
     * and the import run stays undoable.
     *
     * @covers \local_lehrgaengeapi\task\undo_import_task::execute
     */
    public function test_execute_skips_when_lock_busy(): void {
        global $DB, $CFG;
        $CFG->lock_factory = '\core\lock\file_lock_factory';
        [$runid, $createduser] = $this->import_run();
        $admin = $this->getDataGenerator()->create_user();
        $sink = $this->redirectMessages();

        $lock = \core\lock\lock_config::get_lock_factory('local_lehrgaengeapi')->get_lock('sync_lehrgaenge', 0);
        $this->assertNotFalse($lock, 'Test setup failed to acquire the lock.');
        try {
            $this->run_task($runid, (int)$admin->id);
        } finally {
            $lock->release();
        }

        $this->assertSame(0, (int)$DB->get_field('user', 'deleted', ['id' => $createduser]));
        $this->assertSame(import_run_repository::STATUS_SKIPPED, $this->undo_run()->status);
        $this->assertNull((new import_run_repository())->get($runid)->undonebyrunid);
        $messages = $sink->get_messages_by_component_and_type('local_lehrgaengeapi', 'importcomplete');
        $this->assertSame(get_string('undorunskippedsubject', 'local_lehrgaengeapi'), reset($messages)->subject);
    }

    /**
     * A run that is no longer undoable (here: a newer import ran meanwhile) ends the undo run
     * with an error and changes nothing.
     *
     * @covers \local_lehrgaengeapi\task\undo_import_task::execute
     */
    public function test_execute_fails_for_a_run_that_is_not_undoable(): void {
        global $DB;
        [$runid, $createduser] = $this->import_run();
        $this->import_run();
        $admin = $this->getDataGenerator()->create_user();
        $sink = $this->redirectMessages();

        $this->run_task($runid, (int)$admin->id);

        $this->assertSame(0, (int)$DB->get_field('user', 'deleted', ['id' => $createduser]));
        $undo = $this->undo_run();
        $this->assertSame(import_run_repository::STATUS_ERROR, $undo->status);
        $this->assertStringContainsString(
            get_string('cannotundo', 'local_lehrgaengeapi', $runid),
            import_run_repository::decode_summary($undo)['error']
        );
        $messages = $sink->get_messages_by_component_and_type('local_lehrgaengeapi', 'importcomplete');
        $this->assertSame(get_string('undorunerrorsubject', 'local_lehrgaengeapi'), reset($messages)->subject);
    }

    /**
     * Task name.
     *
     * @covers \local_lehrgaengeapi\task\undo_import_task::get_name
     */
    public function test_get_name(): void {
        $this->assertSame(get_string('taskundoimport', 'local_lehrgaengeapi'), (new undo_import_task())->get_name());
    }
}
