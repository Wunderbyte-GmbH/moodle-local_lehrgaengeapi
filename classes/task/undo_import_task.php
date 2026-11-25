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
 * Adhoc task: undo the latest import run.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\task;

use local_lehrgaengeapi\local\notification\import_notifier;
use local_lehrgaengeapi\local\repository\import_run_repository;
use local_lehrgaengeapi\local\services\import_undo_service;

/**
 * Adhoc task: undo the latest import run.
 *
 * Triggered from the admin UI and logged as its own run of type undo. Shares the lock with the
 * import and the linking, so nothing else changes the same data meanwhile; never retried.
 * @package local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class undo_import_task extends \core\task\adhoc_task {
    /**
     * Get the task name shown in admin UI.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskundoimport', 'local_lehrgaengeapi');
    }

    /**
     * Execute the undo.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $importrunid = (int)($data->runid ?? 0);
        $userid = (int)($data->userid ?? 0);

        $runs = new import_run_repository();
        $run = $runs->start(null, $userid ?: null, import_run_repository::RUNTYPE_UNDO);

        $factory = \core\lock\lock_config::get_lock_factory('local_lehrgaengeapi');
        $lock = $factory->get_lock('sync_lehrgaenge', 0);
        if (!$lock) {
            mtrace('local_lehrgaengeapi: undo skipped - an import or linking run is active.');
            $runs->mark_skipped($run->id, 'Ein Import oder eine Verknüpfung war zum Startzeitpunkt aktiv.');
            $this->notify($userid, import_run_repository::STATUS_SKIPPED);
            return;
        }

        try {
            $summary = (new import_undo_service())->undo($importrunid, (int)$run->id);
            $runs->mark_success($run->id, ['importrunid' => $importrunid] + $summary);
            mtrace('local_lehrgaengeapi: import run ' . $importrunid . ' undone, '
                . count($summary['errors']) . ' errors.');
            $this->notify($userid, import_run_repository::STATUS_SUCCESS);
        } catch (\Throwable $e) {
            mtrace('local_lehrgaengeapi: undo of run ' . $importrunid . ' failed: ' . $e->getMessage());
            $runs->mark_error($run->id, $e->getMessage());
            $this->notify($userid, import_run_repository::STATUS_ERROR);
            // Deliberately not rethrown: a silent adhoc retry would surprise the user.
        } finally {
            $lock->release();
        }
    }

    /**
     * Notify the triggering user about the outcome of the undo.
     *
     * @param int $userid Moodle user id, 0 if unknown.
     * @param string $status One of import_run_repository::STATUS_*.
     * @return void
     */
    private function notify(int $userid, string $status): void {
        import_notifier::notify_user(
            $userid,
            get_string('undorun' . $status . 'subject', 'local_lehrgaengeapi'),
            get_string('undorun' . $status . 'body', 'local_lehrgaengeapi')
        );
    }
}
