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
 * Course creator wrapper.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\users;

use local_lehrgaengeapi\local\repository\usermap_repository;
use local_lehrgaengeapi\local\repository\usertenant_repository;
use local_lehrgaengeapi\local\services\import_journal;
use stdClass;

/**
 * Course creator wrapper.
 * @package local_lehrgaengeapi
 * @author Jacob Viertel
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class users_creator {
    /** @var usermap_repository */
    private usermap_repository $usermap;

    /** @var ausbildungen_writer */
    private ausbildungen_writer $ausbildungen;

    /** @var usertenant_repository */
    private usertenant_repository $usertenants;

    /** @var import_journal Records the users an import run creates, inactive by default. */
    private import_journal $journal;

    /**
     * Constructor.
     * @return void
     */
    public function __construct() {
        $this->usermap = new usermap_repository();
        $this->ausbildungen = new ausbildungen_writer();
        $this->usertenants = new usertenant_repository();
        $this->journal = new import_journal(null);
    }

    /**
     * Record every created user in the journal of an import run.
     *
     * @param import_journal $journal
     * @return void
     */
    public function set_journal(import_journal $journal): void {
        $this->journal = $journal;
    }

    /**
     * Create or match Moodle users for the given participants.
     * @param array $participants
     * @param string $tenantabbr Abbreviation of the tenant whose API delivered them ('' = unknown).
     * @return array
     */
    public function create(array $participants, string $tenantabbr = ''): array {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/user/lib.php');
        $created = 0;
        $existing = 0;
        $skipped = 0;
        $total = is_array($participants) ? count($participants) : 0;
        $ausbildungenupdated = 0;

        foreach ($participants as $p) {
            if (!is_array($p)) {
                $skipped++;
                continue;
            }

            if (placeholder_name_filter::is_placeholder($p)) {
                $skipped++;
                continue;
            }

            $id = trim((string)($p['id'] ?? ''));
            $initialid = trim((string)($p['initialId'] ?? ''));

            if ($id === '') {
                $skipped++;
                continue;
            }
            $map = $this->usermap->ensure($id);

            if (!empty($map->userid)) {
                $u = $DB->get_record('user', ['id' => (int)$map->userid, 'deleted' => 0], '*', IGNORE_MISSING);
                if ($u) {
                    $this->check_and_fill_ids($u, $id, $initialid);
                    $existing++;
                    $ausbildungenupdated += $this->after_user_resolved((int)$u->id, $p, $tenantabbr);
                    continue;
                }
            }

            $u = $DB->get_record('user', ['idnumber' => $id, 'deleted' => 0], '*', IGNORE_MISSING);
            if ($u) {
                $this->usermap->set_userid($id, (int)$u->id);
                $existing++;
                $ausbildungenupdated += $this->after_user_resolved((int)$u->id, $p, $tenantabbr);
                continue;
            }

            $u = $DB->get_record('user', [
                'mnethostid' => (int)$CFG->mnet_localhost_id,
                'username' => $id,
                'deleted' => 0,
            ], '*', IGNORE_MISSING);
            if ($u) {
                $this->usermap->set_userid($id, (int)$u->id);
                $this->check_and_fill_ids($u, $id, $initialid);
                $existing++;
                $ausbildungenupdated += $this->after_user_resolved((int)$u->id, $p, $tenantabbr);
                continue;
            }

            $email = $this->pick_email($p);
            $firstname = trim((string)($p['vorname'] ?? ''));
            $lastname  = trim((string)($p['nachname'] ?? ''));

            if ($firstname === '') {
                $firstname = 'Teilnehmer';
            }
            if ($lastname === '') {
                $lastname = $id;
            }

            $email = $this->make_unique_email($email);
            $username = $initialid !== '' ? $initialid : $email;

            $newuser = (object)[
                'auth'       => 'manual',
                'confirmed'  => 1,
                'mnethostid' => $CFG->mnet_localhost_id,
                'username'   => $username,
                'password'   => hash_internal_user_password($username . 'Hlfs#'),
                'firstname'  => $firstname,
                'lastname'   => $lastname,
                'email'      => $email,
                'idnumber'   => $id,
                'city'       => (string)($p['ort'] ?? ''),
                'country'    => 'DE',
            ];

            try {
                $userid = user_create_user($newuser, false, false);
                $this->journal->user_created((int)$userid);
                // Persist mapping.
                $this->usermap->set_userid($id, (int)$userid);
                $ausbildungenupdated += $this->after_user_resolved((int)$userid, $p, $tenantabbr);
                $created++;
            } catch (\dml_write_exception $e) {
                // Another process may have inserted the same username concurrently.
                $u = $DB->get_record('user', [
                    'mnethostid' => (int)$CFG->mnet_localhost_id,
                    'username' => $username,
                    'deleted' => 0,
                ], '*', IGNORE_MISSING);

                if ($u) {
                    $this->usermap->set_userid($id, (int)$u->id);
                    $existing++;
                    $ausbildungenupdated += $this->after_user_resolved((int)$u->id, $p, $tenantabbr);
                    continue;
                }

                throw $e;
            }
        }

        return [
            'created'  => $created,
            'existing' => $existing,
            'skipped'  => $skipped,
            'total'    => $total,
            'ausbildungen_updated' => $ausbildungenupdated,
        ];
    }

    /**
     * Everything that has to happen once a participant is resolved to a Moodle user.
     *
     * @param int $userid Moodle user id.
     * @param array $participant Participant payload.
     * @param string $tenantabbr Delivering tenant ('' = unknown).
     * @return int 1 if the Ausbildungen changed, otherwise 0.
     */
    private function after_user_resolved(int $userid, array $participant, string $tenantabbr): int {
        $this->usertenants->remember($userid, $tenantabbr);
        return (int)$this->ausbildungen->write($userid, $participant);
    }

    /**
     * Always use business email.
     *
     * @param array $p
     * @return string
     */
    private function pick_email(array $p): string {
        if (!empty($p['emails']['emailBusiness'])) {
            return trim((string)$p['emails']['emailBusiness']);
        }
        if (!empty($p['emails']['emailPrivat'])) {
            return trim((string)$p['emails']['emailPrivat']);
        }
        return $this->placeholder_email($p['id']);
    }

    /**
     * Deterministic placeholder email.
     * @param string $id
     * @return string
     */
    private function placeholder_email(string $id): string {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $id));
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'user';
        }
        return $slug . '@invalid.local';
    }

    /**
     * Ensure email uniqueness if Moodle disallows duplicates.
     * @param string $email
     * @return string
     */
    private function make_unique_email(string $email): string {
        global $DB;

        if (!empty(get_config('core', 'allowaccountssameemail'))) {
            return $email;
        }

        $candidate = $email;
        $i = 0;

        while ($DB->record_exists('user', ['email' => $candidate, 'deleted' => 0])) {
            $i++;

            if (strpos($email, '@') !== false) {
                [$local, $domain] = explode('@', $email, 2);
                $candidate = $local . '+' . $i . '@' . $domain;
            } else {
                $candidate = $email . '+' . $i;
            }

            if ($i > 50) {
                $candidate = $this->placeholder_email($email . '-' . $i);
                break;
            }
        }

        return $candidate;
    }

    /**
     * Update initial id if empty. This is used to ensure that the initial id is set for existing users.
     *
     * @param stdClass $user
     * @param string $id
     * @param string $initialid
     * @return string
     */
    private function check_and_fill_ids(stdClass $user, string $id, string $initialid): void {
        global $DB;
        if (empty($user->idnumber)) {
            $user->idnumber = $id;
            $DB->update_record('user', $user);
        }
        if ($initialid !== '' && $user->username != $initialid) {
            $user->username = $initialid;
            $user->password = hash_internal_user_password($initialid . 'Hlfs#');
            $DB->update_record('user', $user);
        }
    }
}
