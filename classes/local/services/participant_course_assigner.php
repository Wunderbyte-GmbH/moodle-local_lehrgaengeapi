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
 * Assign participants to Moodle courses.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\services;

use completion_completion;
use context_course;
use local_lehrgaengeapi\local\lehrgang_status\abgemeldet_participant_status_handler;
use local_lehrgaengeapi\local\repository\usermap_repository;
use local_lehrgaengeapi\local\lehrgang_status\participant_status_handler_resolver;
use local_lehrgaengeapi\local\lehrgang_status\angemeldet_participant_status_handler;
use local_lehrgaengeapi\local\lehrgang_status\bestanden_participant_status_handler;
use local_lehrgaengeapi\local\lehrgang_status\noop_participant_status_handler;

/**
 * Ensures participants are enrolled in a Moodle course.
 * @package local_lehrgaengeapi
 * @author Jacob Viertel
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class participant_course_assigner {
    /** @var usermap_repository */
    private usermap_repository $usermap;

    /** @var participant_status_handler_resolver */
    private participant_status_handler_resolver $resolver;

    /** @var \enrol_plugin|null */
    private \enrol_plugin|null $plugin;

    /** @var \context_course|null */
    private context_course|null $context;

    /** @var array|null */
    private array|null $course;

    /** @var int */
    private int $courseid;

    /** @var object|null */
    private object|null $manualinstance;

    /** @var import_journal Records the changes of an import run, inactive by default. */
    private import_journal $journal;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->usermap = new usermap_repository();
        $this->resolver = new participant_status_handler_resolver(
            new angemeldet_participant_status_handler(),
            new bestanden_participant_status_handler(),
            new noop_participant_status_handler(),
            new abgemeldet_participant_status_handler()
        );
        $this->courseid = 0;
        $this->context = null;
        $this->course = null;
        $this->manualinstance = null;
        $this->plugin = enrol_get_plugin('manual');
        $this->journal = new import_journal(null);
    }

    /**
     * Record every change in the journal of an import run.
     *
     * @param import_journal $journal
     * @return void
     */
    public function set_journal(import_journal $journal): void {
        $this->journal = $journal;
    }

    /**
     * Assign (enrol) participants to a course if not already enrolled.
     *
     * @param array $participants
     * @param int $courseid
     * @param array $course
     * @return array
     */
    public function assign(array $participants, int $courseid, array $course): array {
        global $DB;

        $total = count($participants);

        $report = [
            'skipped' => 0,
            'noop' => 0,
            'enrolled' => 0,
            'unenrolled' => 0,
            'alreadyenrolled' => 0,
            'alreadyunenrolled' => 0,
            'completed' => 0,
            'total' => $total,
        ];
        // Get manual enrol plugin + instance.
        if (!$this->plugin) {
            $report['skipped'] = $total;
            return $report;
        }

        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MISSING);
        if (!$instance) {
            $report['skipped'] = $total;
            return $report;
        }
        $this->set_courseid($courseid);
        $this->set_manualinstance($courseid);
        $this->set_context($courseid);
        $this->set_course($course);

        foreach ($participants as $participant) {
            $this->subscribe_participant(
                $participant,
                $report
            );
        }

        return $report;
    }

    /**
     * Sets the course context.
     * @param array $course
     * @return void
     */
    private function set_course(array $course): void {
        $this->course = $course;
        return;
    }

    /**
     * Sets the course context.
     * @param int $courseid
     * @return void
     */
    private function set_context(int $courseid): void {
        $this->context = context_course::instance($courseid);
        return;
    }

    /**
     * Sets the course context.
     * @param int $courseid
     * @return void
     */
    private function set_courseid(int $courseid): void {
        $this->courseid = $courseid;
        return;
    }


    /**
     * Sets the course manual instance.
     * @param int $courseid
     * @return void
     */
    private function set_manualinstance(int $courseid): void {
        global $DB;
        $this->manualinstance = $DB->get_record(
            'enrol',
            ['courseid' => $courseid, 'enrol' => 'manual'],
            '*',
            IGNORE_MISSING
        );
        return;
    }

    /**
     * Check and subscribe participant to course completion.
     *
     * @param array $participant
     * @param array $report
     * @return void
     */
    private function subscribe_participant($participant, &$report): void {
        global $DB;
        if (!is_array($participant)) {
            $report['skipped']++;
            return;
        }
        if (!isset($participant['id'])) {
            $report['skipped']++;
            return;
        }

        $id = trim((string)($participant['id'] ?? ''));
        if ($id === '') {
            $report['skipped']++;
            return;
        }

        $map = $this->usermap->get_by_externalid($id);
        if (!$map || empty($map->userid)) {
            $report['skipped']++;
            return;
        }

        $userid = (int)$map->userid;

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id', IGNORE_MISSING);
        if (!$user) {
            $report['skipped']++;
            return;
        }

        $status = (string)($participant['status'] ?? '');
        $handler = $this->resolver->resolve($status);
        $action = $handler->process();

        if ($action->should_not_do_anything()) {
            $report['noop']++;
            return;
        }

        if ($action->should_assign()) {
            $isenrolled = is_enrolled($this->context, $userid, '', true);

            if ($isenrolled) {
                $report['alreadyenrolled']++;
            } else if ($this->plugin && $this->manualinstance) {
                $this->plugin->enrol_user($this->manualinstance, $userid, (int)$this->manualinstance->roleid);
                $this->journal->enrolled($userid, $this->courseid);
                $report['enrolled']++;
                $isenrolled = true;
            } else {
                $report['skipped']++;
            }

            // If user is enrolled (already or newly), ensure group membership unless explicitly disabled.
            if ($isenrolled && !$this->skip_group_assignment()) {
                $this->ensure_participant_group_membership($participant, $userid);
            }
        } else if ($action->should_unassign()) {
            if ($this->plugin && $this->manualinstance) {
                $userenrolment = $DB->get_record('user_enrolments', [
                    'enrolid' => $this->manualinstance->id,
                    'userid' => $userid,
                ]);

                if ($userenrolment) {
                    $this->journal->unenrolling($userid, $this->courseid, $this->manualinstance);
                    $this->plugin->unenrol_user($this->manualinstance, $userid);
                    $report['unenrolled']++;
                } else {
                    $report['alreadyunenrolled']++;
                }
            } else {
                $report['skipped']++;
            }
        }

        if ($action->should_complete()) {
            if ($this->mark_course_completed($userid)) {
                $report['completed']++;
            }
        }
    }

    /**
     * Whether group assignment should be skipped for this course payload.
     *
     * @return bool
     */
    private function skip_group_assignment(): bool {
        if (!is_array($this->course)) {
            return false;
        }

        return !empty($this->course['_skipgroupassignment']);
    }

    /**
     * Mark course completion for a user (if possible).
     *
     * @param int $userid
     * @return bool True if completion was marked or already complete.
     */
    private function mark_course_completed(int $userid): bool {
        global $DB;

        // Course completion record helper class.
        $completion = new completion_completion([
            'userid' => $userid,
            'course' => $this->courseid,
        ]);

        // If already completed, nothing to do.
        if (!empty($completion->timecompleted)) {
            return true;
        }

        $completion->mark_complete(time());
        $record = $DB->get_record('course_completions', [
            'userid' => $userid,
            'course' => $this->courseid,
        ], 'timecompleted', IGNORE_MISSING);

        if (empty($record->timecompleted)) {
            return false;
        }
        $this->journal->completed($userid, $this->courseid);
        return true;
    }

    /**
     * Ensure participant is in the target course group (create group if needed).
     *
     * @param array $participant
     * @param int $userid
     * @return bool True if group membership exists/was added, false otherwise.
     */
    private function ensure_participant_group_membership(array $participant, int $userid): bool {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $groupname = $this->resolve_group_name_from_participant();

        if ($groupname === '') {
            return false;
        }

        $groupid = $this->get_or_create_course_group($groupname);
        if ($groupid <= 0) {
            return false;
        }
        $wasmember = \groups_is_member($groupid, $userid);
        $added = \groups_add_member($groupid, $userid);
        if ($added && !$wasmember) {
            $this->journal->group_member_added($groupid, $userid, $this->courseid);
        }
        return $added;
    }

    /**
     * Resolve course group name from participant payload.
     *
     * @return string
     */
    private function resolve_group_name_from_participant(): string {
        global $DB;
        $starttag = '';
        if (is_array($this->course) && isset($this->course['startTag'])) {
            $starttag = (string)$this->course['startTag'];
        }
        if ($starttag === '') {
            return '';
        }
        $sql = "courseid = :courseid AND " . $DB->sql_like('name', ':pattern', false);
        $params = [
            'courseid' => $this->courseid,
            'pattern' => '% (' . $starttag . ')',
        ];

        $existinggroup = $DB->get_record_select('groups', $sql, $params, 'id, name');
        if ($existinggroup) {
            return $existinggroup->name;
        }
        $nextcounter = $this->get_groupcounter($starttag);
        return 'G' . str_pad((string)$nextcounter, 2, '0', STR_PAD_LEFT) . ' (' . $starttag . ')';
    }

    /**
     * Get group counter for a given course group.
     *
     * @param string $starttag
     * @return int Group ID or 0 on failure.
     */
    private function get_groupcounter(string $starttag): int {
        global $DB;
        $groups = $DB->get_records('groups', ['courseid' => $this->courseid], 'id ASC', 'id, name');
        $nextcounter = 1;

        foreach ($groups as $group) {
            if (empty($group->name)) {
                continue;
            }

            if (!preg_match('/^G(\d{2}) \(([^)]+)\)$/', $group->name, $matches)) {
                continue;
            }

            // Reuse existing group for the same start tag.
            if ($matches[2] === $starttag) {
                return $group->name;
            }

            $counter = (int)$matches[1];
            if ($counter >= $nextcounter) {
                $nextcounter = $counter + 1;
            }
        }
        return $nextcounter;
    }

    /**
     * Get existing group in course by name or create it.
     *
     * @param string $groupname
     * @return int Group ID or 0 on failure.
     */
    private function get_or_create_course_group(string $groupname): int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        $groupname = trim($groupname);
        if ($groupname === '') {
            return 0;
        }

        $existing = $DB->get_record('groups', [
            'courseid' => $this->courseid,
            'name' => $groupname,
        ], 'id', IGNORE_MISSING);

        if ($existing && !empty($existing->id)) {
            return (int)$existing->id;
        }

        $groupdata = new \stdClass();
        $groupdata->courseid = $this->courseid;
        $groupdata->name = $groupname;
        $groupdata->description = '';
        $groupdata->descriptionformat = FORMAT_HTML;

        $newgroupid = \groups_create_group($groupdata);
        if (!$newgroupid) {
            return 0;
        }
        $this->journal->group_created((int)$newgroupid, $this->courseid);
        return (int)$newgroupid;
    }
}
