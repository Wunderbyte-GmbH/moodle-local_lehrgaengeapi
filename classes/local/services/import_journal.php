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
 * Journal of the changes an import run makes.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\services;

/**
 * Journal of the changes an import run makes: one row per change, so the run can be undone.
 *
 * Without a run id the journal is inactive and writes nothing (tests, linking, ad-hoc use).
 * @package local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_journal {
    /** @var string DB table name */
    private const TABLE = 'local_lehrgaengeapi_import_action';

    /** @var string A course was created. */
    public const ACTION_COURSE_CREATED = 'coursecreated';
    /** @var string A user was created. */
    public const ACTION_USER_CREATED = 'usercreated';
    /** @var string A user was enrolled. */
    public const ACTION_ENROLLED = 'enrolled';
    /** @var string A user was unenrolled; data holds what is needed to enrol again. */
    public const ACTION_UNENROLLED = 'unenrolled';
    /** @var string A course was marked completed for a user. */
    public const ACTION_COMPLETED = 'completed';
    /** @var string A course group was created. */
    public const ACTION_GROUP_CREATED = 'groupcreated';
    /** @var string A user was added to a group. */
    public const ACTION_GROUP_MEMBER_ADDED = 'groupmemberadded';

    /** @var int|null Import run, null = inactive. */
    private ?int $runid;

    /**
     * Constructor.
     *
     * @param int|null $runid Import run whose changes are recorded, null to record nothing.
     */
    public function __construct(?int $runid) {
        $this->runid = $runid;
    }

    /**
     * Whether changes are recorded.
     *
     * @return bool
     */
    public function is_active(): bool {
        return $this->runid !== null;
    }

    /**
     * A course was created.
     *
     * @param int $courseid
     * @return void
     */
    public function course_created(int $courseid): void {
        $this->write(self::ACTION_COURSE_CREATED, null, $courseid);
    }

    /**
     * A user was created.
     *
     * @param int $userid
     * @return void
     */
    public function user_created(int $userid): void {
        $this->write(self::ACTION_USER_CREATED, $userid);
    }

    /**
     * A user was enrolled.
     *
     * @param int $userid
     * @param int $courseid
     * @return void
     */
    public function enrolled(int $userid, int $courseid): void {
        $this->write(self::ACTION_ENROLLED, $userid, $courseid);
    }

    /**
     * A course was marked completed for a user.
     *
     * @param int $userid
     * @param int $courseid
     * @return void
     */
    public function completed(int $userid, int $courseid): void {
        $this->write(self::ACTION_COMPLETED, $userid, $courseid);
    }

    /**
     * A course group was created.
     *
     * @param int $groupid
     * @param int $courseid
     * @return void
     */
    public function group_created(int $groupid, int $courseid): void {
        $this->write(self::ACTION_GROUP_CREATED, null, $courseid, $groupid);
    }

    /**
     * A user was added to a group.
     *
     * @param int $groupid
     * @param int $userid
     * @param int $courseid
     * @return void
     */
    public function group_member_added(int $groupid, int $userid, int $courseid): void {
        $this->write(self::ACTION_GROUP_MEMBER_ADDED, $userid, $courseid, $groupid);
    }

    /**
     * A user is about to be unenrolled: keep enrolment, roles and groups, which Moodle deletes.
     *
     * Must be called before the unenrolment. Records nothing if the user is not enrolled.
     *
     * @param int $userid
     * @param int $courseid
     * @param \stdClass $instance Enrolment instance the user is removed from.
     * @return void
     */
    public function unenrolling(int $userid, int $courseid, \stdClass $instance): void {
        global $DB;
        if (!$this->is_active()) {
            return;
        }
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
        if (!$ue) {
            return;
        }
        $context = \context_course::instance($courseid);
        $roleids = $DB->get_fieldset_select(
            'role_assignments',
            'DISTINCT roleid',
            'userid = :userid AND contextid = :contextid',
            ['userid' => $userid, 'contextid' => $context->id]
        );
        $groupids = array_keys(groups_get_all_groups($courseid, $userid, 0, 'g.id'));

        $this->write(self::ACTION_UNENROLLED, $userid, $courseid, null, [
            'enrolid' => (int)$instance->id,
            'status' => (int)$ue->status,
            'timestart' => (int)$ue->timestart,
            'timeend' => (int)$ue->timeend,
            'roleids' => array_map('intval', $roleids),
            'groupids' => array_map('intval', $groupids),
        ]);
    }

    /**
     * Delete the journal of every run but one.
     *
     * @param int $runid Run whose journal is kept.
     * @return int Number of deleted rows.
     */
    public static function purge_all_except(int $runid): int {
        global $DB;
        $select = 'runid <> :runid';
        $params = ['runid' => $runid];
        $deleted = $DB->count_records_select(self::TABLE, $select, $params);
        if ($deleted > 0) {
            $DB->delete_records_select(self::TABLE, $select, $params);
        }
        return $deleted;
    }

    /**
     * Number of journal rows per action of a run, ordered by action.
     *
     * @param int $runid
     * @return array<string,int>
     */
    public static function count_by_action(int $runid): array {
        global $DB;
        $sql = 'SELECT action, COUNT(1) AS total
                  FROM {' . self::TABLE . '}
                 WHERE runid = :runid
              GROUP BY action
              ORDER BY action';
        return array_map('intval', $DB->get_records_sql_menu($sql, ['runid' => $runid]));
    }

    /**
     * Readable label of an action.
     *
     * @param string $action One of the ACTION_* constants.
     * @return string
     */
    public static function action_label(string $action): string {
        return get_string('journalaction_' . $action, 'local_lehrgaengeapi');
    }

    /**
     * Write one journal row.
     *
     * @param string $action One of the ACTION_* constants.
     * @param int|null $userid
     * @param int|null $courseid
     * @param int|null $groupid
     * @param array|null $data
     * @return void
     */
    private function write(string $action, ?int $userid, ?int $courseid = null, ?int $groupid = null, ?array $data = null): void {
        global $DB;
        if (!$this->is_active()) {
            return;
        }
        $DB->insert_record(self::TABLE, (object)[
            'runid' => $this->runid,
            'action' => $action,
            'userid' => $userid,
            'courseid' => $courseid,
            'groupid' => $groupid,
            'data' => $data === null ? null : json_encode($data),
            'timecreated' => time(),
        ]);
    }
}
