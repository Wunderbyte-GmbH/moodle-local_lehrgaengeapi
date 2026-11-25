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
 * Tests for the HLFS master course fallback in lehrgaenge_sync_service.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi;

use local_lehrgaengeapi\api\endpoints\lehrgaenge_endpoint_interface;
use local_lehrgaengeapi\local\course\course_creator;
use local_lehrgaengeapi\local\repository\coursemap_repository;
use local_lehrgaengeapi\local\services\import_journal;
use local_lehrgaengeapi\local\services\lehrgaenge_sync_service;
use local_lehrgaengeapi\local\services\participant_course_assigner;
use local_lehrgaengeapi\local\services\participants_sync_service;
use local_lehrgaengeapi\local\tenants\tenant_creator;
use local_lehrgaengeapi\local\users\users_creator;

/**
 * Tests for the HLFS master course fallback (setting targetcourseid).
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lehrgaenge_sync_service_hlfs_master_test extends \advanced_testcase {
    /** @var array HLFS tenant as passed to sync(). */
    private const HLFS = [
        'name' => 'Hessische Landesfeuerwehrschule',
        'abbr' => 'HLFS',
        'apikey' => 'Testing key',
    ];

    /**
     * Without any other template, past-year HLFS Lehrgaenge are built from the master course as
     * a year-less <HLFS>-<NAME>_alt collection course, and further Lehrgaenge of the same type
     * are put into that one course instead of trying to create it again.
     *
     * @covers \local_lehrgaengeapi\local\course\course_creator::create
     * @covers \local_lehrgaengeapi\local\services\lehrgaenge_sync_service::sync
     */
    public function test_past_year_hlfs_lehrgang_uses_master_course_as_alt_collection_course(): void {
        global $DB;
        $this->prepare_environment();

        $master = $this->create_master_course();
        $this->create_hlfs_company();

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-MC-100', 'MCX', 'Master Lehrgang A', 'HLFS Kassel', -2),
            $this->lehrgang('LG-MC-200', 'MCX', 'Master Lehrgang B', 'HLFS Kassel', -2),
        ], [
            'LG-MC-100' => [$this->participant('p-mc-100', 'Anna', 'Muster')],
            'LG-MC-200' => [$this->participant('p-mc-200', 'Bob', 'Muster')],
        ]));

        $summary = $service->sync(self::HLFS);

        $this->assertSame(2, $summary['total']);
        $this->assertSame(1, $summary['created']);
        $this->assertSame(1, $summary['skipped']);
        $this->assertEmpty($summary['unfoundhlfscourses']);

        $alt = $DB->get_record('course', ['shortname' => 'HLFS-MCX_alt'], '*', MUST_EXIST);
        $this->assertNotSame((int)$master->id, (int)$alt->id);
        $this->assertSame('MCX ' . get_string('completion', 'local_lehrgaengeapi'), $alt->fullname);
        $this->assertSame('Inhalt aus dem Musterkurs', $alt->summary);
        $this->assertSame('', (string)$alt->idnumber, 'A collection course must not claim a single Florix id.');
        $this->assertSame(1, $DB->count_records_select('course', 'shortname LIKE ?', ['HLFS-MCX%']));

        // Both Lehrgaenge map to the one collection course and both participants are in it.
        $repo = new coursemap_repository();
        $this->assertSame((int)$alt->id, (int)$repo->get_by_externalid('LG-MC-100')->courseid);
        $this->assertSame((int)$alt->id, (int)$repo->get_by_externalid('LG-MC-200')->courseid);
        $context = \context_course::instance((int)$alt->id);
        $this->assertTrue(is_enrolled($context, (int)$DB->get_field('user', 'id', ['idnumber' => 'p-mc-100'], MUST_EXIST)));
        $this->assertTrue(is_enrolled($context, (int)$DB->get_field('user', 'id', ['idnumber' => 'p-mc-200'], MUST_EXIST)));

        // A second run changes nothing.
        $second = $service->sync(self::HLFS);
        $this->assertSame(0, $second['created']);
        $this->assertEmpty($second['unfoundhlfscourses']);
        $this->assertSame(1, $DB->count_records_select('course', 'shortname LIKE ?', ['HLFS-MCX%']));
    }

    /**
     * The year decides the course: past years share the _alt collection course, the current
     * and the next year each get their own year course - all built from the master course.
     * A second run creates nothing new.
     *
     * @covers \local_lehrgaengeapi\local\course\course_creator::create
     * @covers \local_lehrgaengeapi\local\services\lehrgaenge_sync_service::sync
     */
    public function test_hlfs_lehrgaenge_of_each_year_get_their_own_course_from_master(): void {
        global $DB;
        $this->prepare_environment();

        $this->create_master_course();
        $this->create_hlfs_company();
        $thisyear = date('y');
        $nextyear = sprintf('%02d', ((int)date('Y') + 1) % 100);

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-YR-1', 'YRX', 'Vergangen', 'HLFS Kassel', -2),
            $this->lehrgang('LG-YR-2', 'YRX', 'Laufend', 'HLFS Kassel', 0),
            $this->lehrgang('LG-YR-3', 'YRX', 'Zukuenftig', 'HLFS Kassel', 1),
        ]));

        $summary = $service->sync(self::HLFS);
        $this->assertSame(3, $summary['created']);
        $this->assertEmpty($summary['unfoundhlfscourses']);

        $alt = $DB->get_record('course', ['shortname' => 'HLFS-YRX_alt'], '*', MUST_EXIST);
        $current = $DB->get_record('course', ['shortname' => 'HLFS-YRX-' . $thisyear], '*', MUST_EXIST);
        $next = $DB->get_record('course', ['shortname' => 'HLFS-YRX-' . $nextyear], '*', MUST_EXIST);
        $this->assertCount(3, array_unique([(int)$alt->id, (int)$current->id, (int)$next->id]));
        $this->assertSame('', (string)$alt->idnumber);
        $this->assertSame('LG-YR-2', $current->idnumber);
        $this->assertSame('LG-YR-3', $next->idnumber);

        $repo = new coursemap_repository();
        $this->assertSame((int)$alt->id, (int)$repo->get_by_externalid('LG-YR-1')->courseid);
        $this->assertSame((int)$current->id, (int)$repo->get_by_externalid('LG-YR-2')->courseid);
        $this->assertSame((int)$next->id, (int)$repo->get_by_externalid('LG-YR-3')->courseid);

        $second = $service->sync(self::HLFS);
        $this->assertSame(0, $second['created']);
        $this->assertSame(3, $DB->count_records_select('course', 'shortname LIKE ?', ['HLFS-YRX%']));
    }

    /**
     * An existing year course of the same Lehrgang type keeps precedence over the collection
     * course, so nothing changes for HLFS Lehrgaenge that are already handled today.
     *
     * @covers \local_lehrgaengeapi\local\services\lehrgaenge_sync_service::sync
     */
    public function test_existing_year_course_takes_precedence_over_alt(): void {
        global $DB;
        $this->prepare_environment();

        $this->create_master_course();
        $this->create_hlfs_company();
        $yearcourse = $this->getDataGenerator()->create_course([
            'fullname' => 'MCY Jahreskurs',
            'shortname' => 'HLFS-MCY-' . date('y'),
        ]);

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-MY-100', 'MCY', 'Jahreskurs Lehrgang'),
        ]));
        $summary = $service->sync(self::HLFS);

        $this->assertSame(0, $summary['created']);
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'HLFS-MCY_alt']));
        $repo = new coursemap_repository();
        $this->assertSame((int)$yearcourse->id, (int)$repo->get_by_externalid('LG-MY-100')->courseid);
    }

    /**
     * Without a configured master course nothing is created and the Lehrgang is reported with
     * the course name it would have received (the year course for the current year).
     *
     * @covers \local_lehrgaengeapi\local\course\course_creator::create
     */
    public function test_without_master_course_hlfs_lehrgang_is_reported(): void {
        global $DB;
        $this->prepare_environment();

        $this->create_hlfs_company();

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-NM-100', 'NMX', 'Ohne Musterkurs'),
        ]));
        $summary = $service->sync(self::HLFS);

        $this->assertSame(0, $summary['created']);
        $this->assertCount(1, $summary['unfoundhlfscourses']);
        $this->assertSame('HLFS-NMX-' . date('y'), $summary['unfoundhlfscourses']['LG-NM-100']['shortname']);
        $this->assertSame(0, $DB->count_records_select('course', 'shortname LIKE ?', ['HLFS-NMX%']));
    }

    /**
     * A configured master course that no longer exists behaves like no master course.
     *
     * @covers \local_lehrgaengeapi\local\course\course_creator::create
     */
    public function test_deleted_master_course_is_ignored(): void {
        global $DB;
        $this->prepare_environment();

        set_config('targetcourseid', 99999999, 'local_lehrgaengeapi');
        $this->create_hlfs_company();

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-DM-100', 'DMX', 'Gelöschter Musterkurs'),
        ]));
        $summary = $service->sync(self::HLFS);

        $this->assertSame(0, $summary['created']);
        $this->assertCount(1, $summary['unfoundhlfscourses']);
        $this->assertSame(0, $DB->count_records_select('course', 'shortname LIKE ?', ['HLFS-DMX%']));
    }

    /**
     * The master course is a HLFS-only fallback: other tenants never get a course from it.
     *
     * @covers \local_lehrgaengeapi\local\course\course_creator::create
     */
    public function test_master_course_is_not_used_for_other_tenants(): void {
        global $DB;
        $this->prepare_environment();

        $this->create_master_course();
        $category = $this->getDataGenerator()->create_category();
        $DB->insert_record('company', [
            'name' => 'Landkreis Bergstrasse',
            'shortname' => 'FD',
            'code' => 'FD',
            'city' => 'Fulda',
            'postcode' => 1234,
            'country' => 'DE',
            'category' => $category->id,
        ]);

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-FD-100', 'FDX', 'Anderer Mandant', ''),
        ]));
        $summary = $service->sync([
            'name' => 'Landkreis Bergstrasse',
            'abbr' => 'FD',
            'apikey' => 'Testing key',
        ]);

        $this->assertSame(0, $summary['created']);
        $this->assertSame(0, $DB->count_records_select('course', 'shortname LIKE ?', ['FD-FDX%']));
    }

    /**
     * Common setup for all tests.
     *
     * @return void
     */
    private function prepare_environment(): void {
        global $CFG;
        if (!file_exists($CFG->dirroot . '/local/iomad/lib/company.php')) {
            $this->markTestSkipped('IOMAD not available');
        }
        $this->resetAfterTest(true);
        set_config('apikey_hp', 'testing_the_api_key_function', 'local_lehrgaengeapi');
    }

    /**
     * Create the master course and configure it as targetcourseid.
     *
     * @return \stdClass
     */
    private function create_master_course(): \stdClass {
        $master = $this->getDataGenerator()->create_course([
            'fullname' => 'HLFS Musterkurs',
            'shortname' => 'HLFS_MUSTERKURS',
            'summary' => 'Inhalt aus dem Musterkurs',
            'format' => 'topics',
        ]);
        set_config('targetcourseid', (int)$master->id, 'local_lehrgaengeapi');
        return $master;
    }

    /**
     * Create the HLFS company with its own category.
     *
     * @return void
     */
    private function create_hlfs_company(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_category(['name' => 'HLFS category']);
        $DB->insert_record('company', [
            'name' => 'Hessische Landesfeuerwehrschule',
            'shortname' => 'HLFS',
            'code' => 'HLFS',
            'city' => 'Kassel',
            'postcode' => 34121,
            'country' => 'DE',
            'category' => $category->id,
        ]);
    }

    /**
     * Build a Lehrgang item ending in the current year (or the given number of years off it).
     *
     * @param string $id Florix id.
     * @param string $kurz Kurzbezeichnung.
     * @param string $bezeichnung Bezeichnung.
     * @param string $ort Ort.
     * @param int $yearoffset Years relative to the current year, e.g. -2 for a past Lehrgang.
     * @return array
     */
    private function lehrgang(
        string $id,
        string $kurz,
        string $bezeichnung,
        string $ort = 'HLFS Kassel',
        int $yearoffset = 0
    ): array {
        $year = (int)date('Y') + $yearoffset;
        return [
            'id' => $id,
            'bezeichnung' => $bezeichnung,
            'kurzbezeichnung' => $kurz,
            'ort' => $ort,
            'startTag' => '01.02.' . $year,
            'endTag' => $year . '-12-31',
        ];
    }

    /**
     * Build a participant payload.
     *
     * @param string $initialid Participant id.
     * @param string $firstname First name.
     * @param string $lastname Last name.
     * @return array
     */
    private function participant(string $initialid, string $firstname, string $lastname): array {
        return [
            'initialId' => $initialid,
            'vorname' => $firstname,
            'nachname' => $lastname,
            'status' => 'S018_EINBERUFUNG_KREIS',
            'emails' => ['emailBusiness' => $initialid . '@example.invalid'],
        ];
    }

    /**
     * Build a sync service wired to the given endpoint.
     *
     * @param lehrgaenge_endpoint_interface $endpoint Endpoint stub.
     * @return lehrgaenge_sync_service
     */
    private function build_service(lehrgaenge_endpoint_interface $endpoint): lehrgaenge_sync_service {
        return new lehrgaenge_sync_service(
            $endpoint,
            new coursemap_repository(),
            new course_creator(),
            new participants_sync_service($endpoint, new users_creator(), new participant_course_assigner()),
            new tenant_creator()
        );
    }

    /**
     * Create a fake endpoint instance that returns fixed list() data.
     *
     * @param array $items List payload.
     * @param array $participantsbyid Participants by ID payload.
     * @return lehrgaenge_endpoint_interface
     */
    private function fake_endpoint(array $items, array $participantsbyid = []): lehrgaenge_endpoint_interface {
        return new class ($items, $participantsbyid) implements lehrgaenge_endpoint_interface {
            /** @var array<mixed> */
            private array $items;

            /** @var array<string, array> */
            private array $participantsbyid;

            /**
             * Constructor.
             *
             * @param array $items Items to return from list().
             * @param array $participantsbyid Participants by ID payload.
             */
            public function __construct(array $items, array $participantsbyid) {
                $this->items = $items;
                $this->participantsbyid = $participantsbyid;
            }

            /**
             * Return fixed data.
             *
             * @param mixed $tenant Ignored.
             * @param mixed $searchcriteria Ignored.
             * @return array
             */
            public function list($tenant, $searchcriteria = null): array {
                return $this->items;
            }

            /**
             * Not used by these tests.
             *
             * @param mixed $tenant Ignored.
             * @param string $id Lehrgang ID.
             * @return array
             */
            public function get_by_id($tenant, string $id): array {
                return [];
            }

            /**
             * Participants of a Lehrgang.
             *
             * @param mixed $tenant Ignored.
             * @param string $id Lehrgang ID.
             * @return array
             */
            public function participants($tenant, string $id): array {
                return $this->participantsbyid[$id] ?? [];
            }

            /**
             * Not used by these tests.
             *
             * @param mixed $tenant Ignored.
             * @param string $id Lehrgang ID.
             * @param string $teilnehmerid Participant ID.
             * @return array
             */
            public function participant_extern($tenant, string $id, string $teilnehmerid): array {
                return [];
            }
        };
    }

    /**
     * Several Lehrgaenge that end up in the same collection course each get their own result
     * row - they no longer overwrite each other under the course id.
     *
     * @covers \local_lehrgaengeapi\local\services\lehrgaenge_sync_service::sync
     */
    public function test_sync_reports_one_course_result_per_lehrgang(): void {
        global $DB;
        $this->prepare_environment();

        $this->create_master_course();
        $this->create_hlfs_company();

        $service = $this->build_service($this->fake_endpoint([
            $this->lehrgang('LG-CR-100', 'CRX', 'Sammel A', 'HLFS Kassel', -2),
            $this->lehrgang('LG-CR-200', 'CRX', 'Sammel B', 'HLFS Kassel', -2),
        ]));

        $summary = $service->sync(self::HLFS);

        $alt = $DB->get_record('course', ['shortname' => 'HLFS-CRX_alt'], '*', MUST_EXIST);
        $this->assertArrayNotHasKey('userreport', $summary);
        $this->assertCount(2, $summary['courseresults']);
        $this->assertSame(['LG-CR-100', 'LG-CR-200'], array_column($summary['courseresults'], 'externalid'));
        foreach ($summary['courseresults'] as $row) {
            $this->assertSame((int)$alt->id, $row['courseid']);
            $this->assertSame('HLFS-CRX_alt', $row['courseshortname']);
            $this->assertSame('HLFS', $row['tenantabbr']);
            $this->assertSame('CRX', $row['kurzbezeichnung']);
        }
    }

    /**
     * The Florix collection Lehrgang (Kurzbezeichnung MOODLE-ALTBESTAND) creates its users,
     * but no course, no course mapping and no enrolment. It is reported with course id 0.
     *
     * @covers \local_lehrgaengeapi\local\services\lehrgaenge_sync_service::sync
     */
    public function test_collection_lehrgang_creates_users_but_no_course(): void {
        global $DB;
        $this->prepare_environment();
        $this->create_hlfs_company();
        unset_config('collectionkurzbezeichnung', 'local_lehrgaengeapi');
        $coursesbefore = $DB->count_records('course');

        $service = $this->build_service($this->fake_endpoint(
            [$this->lehrgang('LG-AB-1', 'MOODLE-ALTBESTAND', 'Altbestand')],
            ['LG-AB-1' => [['id' => 'AB-100'] + $this->participant('ab-100', 'Alt', 'Bestand')]]
        ));

        $summary = $service->sync(self::HLFS);

        $this->assertSame($coursesbefore, $DB->count_records('course'));
        $this->assertFalse($DB->record_exists('local_lehrgaengeapi_coursemap', ['externalid' => 'LG-AB-1']));
        $this->assertSame(0, $summary['created']);
        $this->assertSame(1, $summary['skipped']);

        $userid = (int)$DB->get_field('user', 'id', ['idnumber' => 'AB-100'], MUST_EXIST);
        $this->assertSame(0, $DB->count_records('user_enrolments', ['userid' => $userid]));

        $this->assertCount(1, $summary['courseresults']);
        $row = $summary['courseresults'][0];
        $this->assertSame(0, $row['courseid']);
        $this->assertSame('', $row['courseshortname']);
        $this->assertSame('LG-AB-1', $row['externalid']);
        $this->assertSame(1, $row['userscreated']);
        $this->assertSame(0, $row['enrolled']);
    }

    /**
     * With a journal the sync records the courses it creates and passes the journal on,
     * so the users it creates are recorded too.
     *
     * @covers \local_lehrgaengeapi\local\services\lehrgaenge_sync_service::set_journal
     */
    public function test_set_journal_records_created_course_and_users(): void {
        global $DB;
        $this->prepare_environment();
        $this->create_master_course();
        $this->create_hlfs_company();

        $service = $this->build_service($this->fake_endpoint(
            [$this->lehrgang('LG-J-1', 'JRN', 'Journal')],
            ['LG-J-1' => [['id' => 'J-100'] + $this->participant('j-100', 'Jo', 'Urnal')]]
        ));
        $service->set_journal(new import_journal(12));
        $service->sync(self::HLFS);

        $rows = $DB->get_records('local_lehrgaengeapi_import_action', ['runid' => 12], 'id ASC');
        $actions = array_column($rows, 'action');
        $this->assertContains(import_journal::ACTION_COURSE_CREATED, $actions);
        $this->assertContains(import_journal::ACTION_USER_CREATED, $actions);

        $coursemap = $DB->get_field('local_lehrgaengeapi_coursemap', 'courseid', ['externalid' => 'LG-J-1'], MUST_EXIST);
        foreach ($rows as $row) {
            if ($row->action === import_journal::ACTION_COURSE_CREATED) {
                $this->assertSame((int)$coursemap, (int)$row->courseid);
            }
        }
    }
}
