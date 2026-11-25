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
 * Confirm and start the undo of the latest import run.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_lehrgaengeapi\local\repository\import_run_repository;
use local_lehrgaengeapi\local\services\import_journal;
use local_lehrgaengeapi\local\services\import_undo_service;
use local_lehrgaengeapi\task\undo_import_task;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$runid = required_param('runid', PARAM_INT);

// Shown under the import history in the admin navigation.
admin_externalpage_setup('local_lehrgaengeapi_import_runs');

$pageurl = new moodle_url('/local/lehrgaengeapi/admin/undo_import.php', ['runid' => $runid]);
$returnurl = new moodle_url('/local/lehrgaengeapi/admin/import_runs.php', ['id' => $runid]);
$PAGE->set_url($pageurl);

if (!(new import_undo_service())->can_undo($runid)) {
    redirect(
        $returnurl,
        get_string('cannotundo', 'local_lehrgaengeapi', $runid),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

if (optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();

    // Best-effort probe for immediate feedback; the task re-checks the lock when it runs.
    $lock = \core\lock\lock_config::get_lock_factory('local_lehrgaengeapi')->get_lock('sync_lehrgaenge', 0);
    if (!$lock) {
        redirect($returnurl, get_string('importbusy', 'local_lehrgaengeapi'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $lock->release();

    $task = new undo_import_task();
    $task->set_custom_data(['runid' => $runid, 'userid' => $USER->id]);
    \core\task\manager::queue_adhoc_task($task);

    redirect(
        new moodle_url('/local/lehrgaengeapi/admin/import_runs.php'),
        get_string('undostarted', 'local_lehrgaengeapi'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$run = (new import_run_repository())->get($runid);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('undopagename', 'local_lehrgaengeapi'));
echo $OUTPUT->notification(get_string('undointro', 'local_lehrgaengeapi'), \core\output\notification::NOTIFY_WARNING, false);

// What the undo will touch, so the extent is visible before it is final.
$counts = new html_table();
$counts->attributes['class'] = 'generaltable table-sm w-auto';
$counts->head = [get_string('colaction', 'local_lehrgaengeapi'), get_string('colcount', 'local_lehrgaengeapi')];
foreach (import_journal::count_by_action($runid) as $action => $total) {
    $counts->data[] = [import_journal::action_label($action), $total];
}
echo html_writer::table($counts);

echo $OUTPUT->confirm(
    get_string('undoconfirm', 'local_lehrgaengeapi', (object)[
        'id' => $runid,
        'time' => userdate((int)$run->timestarted),
    ]),
    new single_button(
        new moodle_url($pageurl, ['confirm' => 1, 'sesskey' => sesskey()]),
        get_string('undobutton', 'local_lehrgaengeapi'),
        'post',
        single_button::BUTTON_DANGER
    ),
    $returnurl
);

echo $OUTPUT->footer();
