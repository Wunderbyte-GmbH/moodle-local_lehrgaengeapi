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
 * Reverts what one import run did.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\services;

use local_lehrgaengeapi\local\repository\import_run_repository;

/**
 * Reverts what one import run did, using its journal.
 *
 * Only the latest import run can be undone, and only once. The journal is worked off in reverse:
 * completions first, courses last. Objects that are already gone are skipped.
 * @package local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_undo_service {
    /** @var string Journal table. */
    private const TABLE = 'local_lehrgaengeapi_import_action';

    /** @var string[] Actions in the order they are reverted. */
    private const ORDER = [
        import_journal::ACTION_COMPLETED,
        import_journal::ACTION_UNENROLLED,
        import_journal::ACTION_GROUP_MEMBER_ADDED,
        import_journal::ACTION_ENROLLED,
        import_journal::ACTION_GROUP_CREATED,
        import_journal::ACTION_USER_CREATED,
        import_journal::ACTION_COURSE_CREATED,
    ];

    /** @var import_run_repository */
    private import_run_repository $runs;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->runs = new import_run_repository();
    }

    /**
     * Whether a run can be undone: the latest import run, finished, not undone yet, with a journal.
     *
     * @param int $runid
     * @return bool
     */
    public function can_undo(int $runid): bool {
        global $DB;

        $run = $this->runs->get($runid);
        if (
            !$run
            || $run->runtype !== import_run_repository::RUNTYPE_IMPORT
            || $run->status === import_run_repository::STATUS_RUNNING
            || !empty($run->undonebyrunid)
        ) {
            return false;
        }
        $latest = $this->runs->latest_import_run();
        if (!$latest || (int)$latest->id !== $runid) {
            return false;
        }
        return $DB->record_exists(self::TABLE, ['runid' => $runid]);
    }

    /**
     * Revert everything the run did and mark it as undone.
     *
     * A single failing step does not stop the undo; it is reported in 'errors'.
     *
     * @param int $runid Import run to revert.
     * @param int $undorunid Run that records this undo.
     * @return array{reverted:array<string,int>,skipped:array<string,int>,errors:array}
     * @throws \moodle_exception If the run cannot be undone.
     */
    public function undo(int $runid, int $undorunid): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        if (!$this->can_undo($runid)) {
            throw new \moodle_exception('cannotundo', 'local_lehrgaengeapi', '', $runid);
        }

        $summary = ['reverted' => [], 'skipped' => [], 'errors' => []];
        foreach (self::ORDER as $action) {
            $summary['reverted'][$action] = 0;
            $summary['skipped'][$action] = 0;
            foreach ($DB->get_records(self::TABLE, ['runid' => $runid, 'action' => $action], 'id DESC') as $row) {
                try {
                    $done = $this->revert($row);
                    $summary[$done ? 'reverted' : 'skipped'][$action]++;
                } catch (\Throwable $e) {
                    $summary['errors'][] = [
                        'action' => $action,
                        'userid' => $row->userid === null ? null : (int)$row->userid,
                        'courseid' => $row->courseid === null ? null : (int)$row->courseid,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        $this->runs->mark_undone($runid, $undorunid);
        return $summary;
    }

    /**
     * Revert one journal row.
     *
     * @param \stdClass $row
     * @return bool True if reverted, false if there was nothing left to revert.
     */
    private function revert(\stdClass $row): bool {
        $userid = (int)$row->userid;
        $courseid = (int)$row->courseid;
        $groupid = (int)$row->groupid;

        switch ($row->action) {
            case import_journal::ACTION_COMPLETED:
                return $this->revert_completion($userid, $courseid);
            case import_journal::ACTION_UNENROLLED:
                return $this->restore_enrolment($userid, $courseid, (array)json_decode((string)$row->data, true));
            case import_journal::ACTION_GROUP_MEMBER_ADDED:
                return $this->remove_group_member($groupid, $userid);
            case import_journal::ACTION_ENROLLED:
                return $this->revert_enrolment($userid, $courseid);
            case import_journal::ACTION_GROUP_CREATED:
                return $this->delete_group($groupid);
            case import_journal::ACTION_USER_CREATED:
                return $this->delete_user($userid);
            case import_journal::ACTION_COURSE_CREATED:
                return $this->delete_course($courseid);
        }
        return false;
    }

    /**
     * Remove a course completion.
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    private function revert_completion(int $userid, int $courseid): bool {
        global $DB;
        $params = ['userid' => $userid, 'course' => $courseid];
        if (!$DB->record_exists('course_completions', $params)) {
            return false;
        }
        $DB->delete_records('course_completions', $params);
        \cache::make('core', 'coursecompletion')->delete($userid . '_' . $courseid);
        return true;
    }

    /**
     * Enrol an unenrolled user again with status, time span, roles and groups from the journal.
     *
     * @param int $userid
     * @param int $courseid
     * @param array $data As written by import_journal::unenrolling().
     * @return bool
     */
    private function restore_enrolment(int $userid, int $courseid, array $data): bool {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => (int)($data['enrolid'] ?? 0), 'courseid' => $courseid]);
        $plugin = $instance ? enrol_get_plugin($instance->enrol) : null;
        if (
            !$plugin
            || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])
            || $DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid])
        ) {
            return false;
        }

        $plugin->enrol_user(
            $instance,
            $userid,
            null,
            (int)($data['timestart'] ?? 0),
            (int)($data['timeend'] ?? 0),
            (int)($data['status'] ?? ENROL_USER_ACTIVE)
        );
        $context = \context_course::instance($courseid);
        foreach ((array)($data['roleids'] ?? []) as $roleid) {
            role_assign((int)$roleid, $userid, $context->id);
        }
        foreach ((array)($data['groupids'] ?? []) as $groupid) {
            if ($DB->record_exists('groups', ['id' => (int)$groupid, 'courseid' => $courseid])) {
                groups_add_member((int)$groupid, $userid);
            }
        }
        return true;
    }

    /**
     * Remove a user from a group.
     *
     * @param int $groupid
     * @param int $userid
     * @return bool
     */
    private function remove_group_member(int $groupid, int $userid): bool {
        if (!groups_is_member($groupid, $userid)) {
            return false;
        }
        groups_remove_member($groupid, $userid);
        return true;
    }

    /**
     * Unenrol a user the run enrolled.
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    private function revert_enrolment(int $userid, int $courseid): bool {
        global $DB;
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual']);
        if (!$instance || !$DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid])) {
            return false;
        }
        enrol_get_plugin('manual')->unenrol_user($instance, $userid);
        return true;
    }

    /**
     * Delete a group the run created.
     *
     * @param int $groupid
     * @return bool
     */
    private function delete_group(int $groupid): bool {
        global $DB;
        if (!$DB->record_exists('groups', ['id' => $groupid])) {
            return false;
        }
        groups_delete_group($groupid);
        return true;
    }

    /**
     * Delete a user the run created, with its Florix mapping and remembered tenants.
     *
     * @param int $userid
     * @return bool
     */
    private function delete_user(int $userid): bool {
        global $DB;
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
        if (!$user) {
            return false;
        }
        delete_user($user);
        $DB->delete_records('local_lehrgaengeapi_usermap', ['userid' => $userid]);
        $DB->delete_records('local_lehrgaengeapi_usertenant', ['userid' => $userid]);
        return true;
    }

    /**
     * Delete a course the run created, with its Florix mapping.
     *
     * @param int $courseid
     * @return bool
     */
    private function delete_course(int $courseid): bool {
        global $DB;
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return false;
        }
        delete_course($course, false);
        $DB->delete_records('local_lehrgaengeapi_coursemap', ['courseid' => $courseid]);
        return true;
    }
}
