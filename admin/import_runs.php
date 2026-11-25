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
 * History of manual and automatic Lehrgaenge import/sync runs.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte Gmbh <info@wunderbyte.at>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_lehrgaengeapi\local\repository\course_result_repository;
use local_lehrgaengeapi\local\repository\import_run_repository;
use local_lehrgaengeapi\local\services\ausbildungen_linker;
use local_lehrgaengeapi\local\services\import_journal;
use local_lehrgaengeapi\local\services\import_undo_service;
use local_lehrgaengeapi\table\link_result_table;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_lehrgaengeapi_import_runs');

$id = optional_param('id', 0, PARAM_INT);
$runs = new import_run_repository();

$run = $id ? $runs->get($id) : null;
$recent = $id ? [] : $runs->get_recent(100);

// Auto-refresh while something is still running, so progress is visible without
// manual reloads - no JS needed, this is Moodle's own periodic meta-refresh.
if ($run && $run->status === import_run_repository::STATUS_RUNNING) {
    $PAGE->set_periodic_refresh_delay(5);
} else if (!$id && array_filter($recent, fn($r) => $r->status === import_run_repository::STATUS_RUNNING)) {
    $PAGE->set_periodic_refresh_delay(10);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importrunspagename', 'local_lehrgaengeapi'));

echo html_writer::link(
    new moodle_url('/local/lehrgaengeapi/admin/manual_import.php'),
    get_string('startnewimport', 'local_lehrgaengeapi'),
    ['class' => 'btn btn-primary mb-3']
);
echo ' ';
echo html_writer::link(
    new moodle_url('/local/lehrgaengeapi/admin/link_ausbildungen.php'),
    get_string('linkpagename', 'local_lehrgaengeapi'),
    ['class' => 'btn btn-secondary mb-3']
);

if ($id) {
    if (!$run) {
        echo $OUTPUT->notification(get_string('runnotfound', 'local_lehrgaengeapi'), 'error');
        echo $OUTPUT->footer();
        exit;
    }

    echo $OUTPUT->heading(get_string('rundetailheading', 'local_lehrgaengeapi', $run->id), 3);

    $meta = new html_table();
    $meta->attributes['class'] = 'generaltable';
    $meta->data = [
        [get_string('colruntype', 'local_lehrgaengeapi'), local_lehrgaengeapi_runtype_name($run)],
        [get_string('colyear', 'local_lehrgaengeapi'), $run->year ?: get_string('yearautomatic', 'local_lehrgaengeapi')],
        [get_string('colstatus', 'local_lehrgaengeapi'), local_lehrgaengeapi_status_badge($run->status)],
        [get_string('coltriggeredby', 'local_lehrgaengeapi'), local_lehrgaengeapi_triggeredby_name($run->triggeredby)],
        [get_string('colstarted', 'local_lehrgaengeapi'), userdate($run->timestarted)],
        [get_string('colended', 'local_lehrgaengeapi'), $run->timeended ? userdate($run->timeended) : '-'],
    ];
    echo html_writer::table($meta);

    if (local_lehrgaengeapi_is_link_run($run)) {
        local_lehrgaengeapi_render_link_run($run);
        echo $OUTPUT->footer();
        exit;
    }
    if ($run->runtype === import_run_repository::RUNTYPE_UNDO) {
        local_lehrgaengeapi_render_undo_run($run);
        echo $OUTPUT->footer();
        exit;
    }

    // An undone run says so; only the latest undoable import run offers the undo.
    if (!empty($run->undonebyrunid)) {
        echo $OUTPUT->notification(
            html_writer::link(
                new moodle_url('/local/lehrgaengeapi/admin/import_runs.php', ['id' => $run->undonebyrunid]),
                get_string('undoneby', 'local_lehrgaengeapi', (int)$run->undonebyrunid)
            ),
            \core\output\notification::NOTIFY_INFO,
            false
        );
    } else if ((new import_undo_service())->can_undo((int)$run->id)) {
        echo $OUTPUT->single_button(
            new moodle_url('/local/lehrgaengeapi/admin/undo_import.php', ['runid' => $run->id]),
            get_string('undobutton', 'local_lehrgaengeapi'),
            'get',
            ['type' => single_button::BUTTON_DANGER, 'class' => 'mb-3']
        );
    }

    $decoded = import_run_repository::decode_summary($run);

    if (in_array($run->status, [import_run_repository::STATUS_SUCCESS, import_run_repository::STATUS_RUNNING], true)) {
        $tenanttable = new html_table();
        $tenanttable->attributes['class'] = 'generaltable';
        $tenanttable->head = [
            get_string('coltenant', 'local_lehrgaengeapi'),
            get_string('colcreated', 'local_lehrgaengeapi'),
            get_string('colskipped', 'local_lehrgaengeapi'),
            get_string('colfailed', 'local_lehrgaengeapi'),
            get_string('coltotal', 'local_lehrgaengeapi'),
        ];
        $failedentries = [];
        foreach ($decoded as $tenantabbr => $tenantresult) {
            $tenantfailed = $tenantresult['failed'] ?? [];
            $tenanttable->data[] = [
                s($tenantabbr),
                (int)($tenantresult['created'] ?? 0),
                (int)($tenantresult['skipped'] ?? 0),
                count($tenantfailed),
                (int)($tenantresult['total'] ?? 0),
            ];
            foreach ($tenantfailed as $failure) {
                $failedentrystring = get_string('failedentry', 'local_lehrgaengeapi', (object)[
                    'id' => $failure['id'] ?? '?',
                    'error' => $failure['error'] ?? '',
                ]);
                $failedentries[] = html_writer::tag('li', s($tenantabbr) . ' – ' . $failedentrystring);
            }
        }
        echo html_writer::table($tenanttable);
        if ($failedentries) {
            echo $OUTPUT->heading(get_string('failedlehrgaenge', 'local_lehrgaengeapi'), 4);
            echo html_writer::tag('ul', implode('', $failedentries));
        }
        if ((new course_result_repository())->has_rows((int)$run->id)) {
            echo html_writer::link(
                new moodle_url('/local/lehrgaengeapi/admin/import_results.php', ['runid' => $run->id]),
                get_string('importresultslink', 'local_lehrgaengeapi'),
                ['class' => 'btn btn-primary mb-3']
            );
        }
        $unfoundtable = new html_table();
        $unfoundtable->attributes['class'] = 'generaltable';
        $unfoundtable->head = [
            get_string('coltenant', 'local_lehrgaengeapi'),
            get_string('colexternalid', 'local_lehrgaengeapi'),
            get_string('colsourceshortname', 'local_lehrgaengeapi'),
            get_string('colshortname', 'local_lehrgaengeapi'),
            get_string('colkurzbezeichnung', 'local_lehrgaengeapi'),
            get_string('colbezeichnung', 'local_lehrgaengeapi'),
            get_string('colort', 'local_lehrgaengeapi'),
        ];
        foreach ($decoded as $tenantabbr => $tenantresult) {
            foreach (($tenantresult['unfoundhlfscourses'] ?? []) as $entry) {
                $unfoundtable->data[] = [
                    s($tenantabbr),
                    s((string)($entry['externalid'] ?? '')),
                    s((string)($entry['sourceshortname'] ?? '')),
                    s((string)($entry['shortname'] ?? '')),
                    s((string)($entry['kurzbezeichnung'] ?? '')),
                    s((string)($entry['bezeichnung'] ?? '')),
                    s((string)($entry['ort'] ?? '')),
                ];
            }
        }
        if ($unfoundtable->data) {
            echo $OUTPUT->notification(
                get_string('unfoundhlfscoursesinfo', 'local_lehrgaengeapi', count($unfoundtable->data)),
                'warning'
            );
            echo html_writer::tag(
                'details',
                html_writer::tag('summary', get_string('unfoundhlfscourses', 'local_lehrgaengeapi'))
                . html_writer::table($unfoundtable),
                ['class' => 'mt-3']
            );
        }

        $tenanterrors = [];
        foreach ($decoded as $tenantabbr => $tenantresult) {
            if (!empty($tenantresult['error'])) {
                $tenanterrors[] = html_writer::tag('li', s($tenantabbr) . ' – ' . s($tenantresult['error']));
            }
        }
        if ($tenanterrors) {
            echo $OUTPUT->notification(get_string('tenantserrors', 'local_lehrgaengeapi'), 'warning');
            echo html_writer::tag('ul', implode('', $tenanterrors));
        }

        $participanttable = new html_table();
        $participanttable->attributes['class'] = 'generaltable sticky-header-table';
        $participanttable->head = [
            get_string('coltenant', 'local_lehrgaengeapi'),
            get_string('colcourse', 'local_lehrgaengeapi'),
            get_string('colusercreated', 'local_lehrgaengeapi'),
            get_string('coluserexisting', 'local_lehrgaengeapi'),
            get_string('coluserskipped', 'local_lehrgaengeapi'),
            get_string('colausbildungenupdated', 'local_lehrgaengeapi'),
            get_string('colenrolled', 'local_lehrgaengeapi'),
            get_string('colalreadyenrolled', 'local_lehrgaengeapi'),
            get_string('colunenrolled', 'local_lehrgaengeapi'),
            get_string('colalreadyunenrolled', 'local_lehrgaengeapi'),
            get_string('colnoop', 'local_lehrgaengeapi'),
            get_string('colcompleted', 'local_lehrgaengeapi'),
            get_string('colassignmentskipped', 'local_lehrgaengeapi'),
        ];
        foreach ($decoded as $tenantabbr => $tenantresult) {
            foreach (($tenantresult['userreport'] ?? []) as $courseid => $report) {
                $users = $report['users'] ?? [];
                $assignments = $report['assignments'] ?? [];
                $participanttable->data[] = [
                    s($tenantabbr),
                    html_writer::link(
                        new moodle_url('/course/view.php', ['id' => (int)$courseid]),
                        (string)($report['florixid'] ?? $courseid)
                    ),
                    (int)($users['created'] ?? 0),
                    (int)($users['existing'] ?? 0),
                    (int)($users['skipped'] ?? 0),
                    (int)($users['ausbildungen_updated'] ?? 0),
                    (int)($assignments['enrolled'] ?? 0),
                    (int)($assignments['alreadyenrolled'] ?? 0),
                    (int)($assignments['unenrolled'] ?? 0),
                    (int)($assignments['alreadyunenrolled'] ?? 0),
                    (int)($assignments['noop'] ?? 0),
                    (int)($assignments['completed'] ?? 0),
                    (int)($assignments['skipped'] ?? 0),
                ];
            }
        }
        if ($participanttable->data) {
            echo html_writer::tag('style', '
                /* Moodle wraps .generaltable automatically in a .table-responsive div
                   with its own overflow: auto - that is the real nearest scrolling
                   ancestor for position: sticky, not our own wrapper div. So the scroll
                   height must be applied to .table-responsive itself, scoped via our
                   wrapper class. */
                .lehrgaengeapi-participant-scroll .table-responsive {
                    max-height: 400px;
                    overflow-y: auto;
                }
                /* border-collapse: collapse (Moodle default for .generaltable) breaks
                   position: sticky on <th> in most browsers - must force "separate". */
                .sticky-header-table {
                    border-collapse: separate !important;
                    border-spacing: 0;
                }
                .sticky-header-table thead th {
                    position: sticky !important;
                    top: 0 !important;
                    background-color: var(--body-bg, #fff) !important;
                    z-index: 2;
                }
            ');
            echo html_writer::tag(
                'details',
                html_writer::tag('summary', get_string('participantdetails', 'local_lehrgaengeapi'))
                . html_writer::tag('div', html_writer::table($participanttable), ['class' => 'lehrgaengeapi-participant-scroll']),
                ['class' => 'mt-3']
            );
        }

        $outcometable = new html_table();
        $outcometable->attributes['class'] = 'generaltable sticky-header-table';
        $outcometable->head = [
            get_string('coltenant', 'local_lehrgaengeapi'),
            get_string('colcourse', 'local_lehrgaengeapi'),
            get_string('colexternalid', 'local_lehrgaengeapi'),
            get_string('colparticipantid', 'local_lehrgaengeapi'),
            get_string('coluser', 'local_lehrgaengeapi'),
            get_string('colapistatus', 'local_lehrgaengeapi'),
            get_string('coloutcome', 'local_lehrgaengeapi'),
        ];
        foreach ($decoded as $tenantabbr => $tenantresult) {
            foreach (($tenantresult['participantdetails'] ?? []) as $courseid => $bylehrgang) {
                foreach ($bylehrgang as $florixid => $rows) {
                    foreach ($rows as $row) {
                        $outcome = (string)($row['outcome'] ?? '');
                        $base = str_replace('+completed', '', $outcome);
                        $label = get_string_manager()->string_exists('outcome_' . $base, 'local_lehrgaengeapi')
                            ? get_string('outcome_' . $base, 'local_lehrgaengeapi')
                            : $base;
                        if (str_ends_with($outcome, '+completed')) {
                            $label .= get_string('outcome_completed', 'local_lehrgaengeapi');
                        }
                        $userid = (int)($row['userid'] ?? 0);
                        $outcometable->data[] = [
                            s($tenantabbr),
                            html_writer::link(new moodle_url('/course/view.php', ['id' => (int)$courseid]), (string)(int)$courseid),
                            s((string)$florixid),
                            s((string)($row['participantid'] ?? '')),
                            $userid > 0
                                ? html_writer::link(
                                    new moodle_url('/user/view.php', ['id' => $userid, 'course' => (int)$courseid]),
                                    (string)$userid
                                )
                                : '-',
                            s((string)($row['status'] ?? '')),
                            s($label),
                        ];
                    }
                }
            }
        }
        if ($outcometable->data) {
            echo html_writer::tag(
                'details',
                html_writer::tag('summary', get_string('participantoutcomes', 'local_lehrgaengeapi'))
                . html_writer::tag('div', html_writer::table($outcometable), ['class' => 'lehrgaengeapi-participant-scroll']),
                ['class' => 'mt-3']
            );
        }
    } else if ($run->status === import_run_repository::STATUS_ERROR) {
        echo $OUTPUT->notification(s($decoded['error'] ?? ''), 'error');
    } else if ($run->status === import_run_repository::STATUS_SKIPPED) {
        echo $OUTPUT->notification(s($decoded['reason'] ?? ''), 'warning');
    }

    echo html_writer::tag('details', html_writer::tag('summary', get_string('rawsummary', 'local_lehrgaengeapi'))
        . html_writer::tag('pre', s($run->summary ?? '')), ['class' => 'mt-3']);

    echo html_writer::link(
        new moodle_url('/local/lehrgaengeapi/admin/import_runs.php'),
        get_string('backtooverview', 'local_lehrgaengeapi'),
        ['class' => 'btn btn-secondary mt-3']
    );
} else {
    if (!$recent) {
        echo $OUTPUT->notification(get_string('norunsyet', 'local_lehrgaengeapi'), 'info');
        echo $OUTPUT->footer();
        exit;
    }

    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('colruntype', 'local_lehrgaengeapi'),
        get_string('colyear', 'local_lehrgaengeapi'),
        get_string('colstatus', 'local_lehrgaengeapi'),
        get_string('coltriggeredby', 'local_lehrgaengeapi'),
        get_string('colstarted', 'local_lehrgaengeapi'),
        get_string('colended', 'local_lehrgaengeapi'),
        get_string('colsummary', 'local_lehrgaengeapi'),
        '',
    ];

    foreach ($recent as $run) {
        $table->data[] = [
            local_lehrgaengeapi_runtype_name($run),
            $run->year ?: get_string('yearautomatic', 'local_lehrgaengeapi'),
            local_lehrgaengeapi_status_badge($run->status),
            local_lehrgaengeapi_triggeredby_name($run->triggeredby),
            userdate($run->timestarted),
            $run->timeended ? userdate($run->timeended) : '-',
            local_lehrgaengeapi_summarise_run($run),
            html_writer::link(
                new moodle_url('/local/lehrgaengeapi/admin/import_runs.php', ['id' => $run->id]),
                get_string('viewdetails', 'local_lehrgaengeapi')
            ),
        ];
    }

    echo html_writer::table($table);
}

echo $OUTPUT->footer();

/**
 * Render a small status badge.
 *
 * @param string $status One of import_run_repository::STATUS_*.
 * @return string
 */
function local_lehrgaengeapi_status_badge(string $status): string {
    $classmap = [
        import_run_repository::STATUS_RUNNING => 'badge bg-info',
        import_run_repository::STATUS_SUCCESS => 'badge bg-success',
        import_run_repository::STATUS_ERROR => 'badge bg-danger',
        import_run_repository::STATUS_SKIPPED => 'badge bg-warning text-dark',
    ];
    $class = $classmap[$status] ?? 'badge bg-secondary';
    return html_writer::tag('span', get_string('status' . $status, 'local_lehrgaengeapi'), ['class' => $class]);
}

/**
 * Resolve a display name for the user who triggered a run.
 *
 * @param int|null $userid Moodle user.id, null/0 for automatic/cron runs.
 * @return string
 */
function local_lehrgaengeapi_triggeredby_name(?int $userid): string {
    static $cache = [];

    if (empty($userid)) {
        return get_string('triggeredbysystem', 'local_lehrgaengeapi');
    }
    if (!isset($cache[$userid])) {
        $namefields = implode(',', \core_user\fields::for_name()->get_required_fields());
        $user = \core_user::get_user($userid, 'id, ' . $namefields);
        $cache[$userid] = $user ? fullname($user) : get_string('triggeredbyunknown', 'local_lehrgaengeapi');
    }
    return $cache[$userid];
}

/**
 * Build a one-line summary for a run row.
 *
 * @param stdClass $run Run row.
 * @return string
 */
function local_lehrgaengeapi_summarise_run(stdClass $run): string {
    $decoded = import_run_repository::decode_summary($run);

    if (local_lehrgaengeapi_is_link_run($run) && $run->status === import_run_repository::STATUS_SUCCESS) {
        $outcomes = $decoded['outcomes'] ?? [];
        return get_string('linksummarytotals', 'local_lehrgaengeapi', (object)[
            'users' => (int)($decoded['users'] ?? 0),
            'linked' => (int)($outcomes[ausbildungen_linker::OUTCOME_LINKED_OWN] ?? 0)
                + (int)($outcomes[ausbildungen_linker::OUTCOME_LINKED_HLFS] ?? 0),
            'notfound' => (int)($outcomes[ausbildungen_linker::OUTCOME_NOTFOUND] ?? 0),
            'errors' => (int)($outcomes[ausbildungen_linker::OUTCOME_ERROR] ?? 0) + count($decoded['failedusers'] ?? []),
        ]);
    }

    if ($run->runtype === import_run_repository::RUNTYPE_UNDO && $run->status === import_run_repository::STATUS_SUCCESS) {
        return get_string('undosummarytotals', 'local_lehrgaengeapi', (object)[
            'run' => (int)($decoded['importrunid'] ?? 0),
            'reverted' => array_sum($decoded['reverted'] ?? []),
            'skipped' => array_sum($decoded['skipped'] ?? []),
            'errors' => count($decoded['errors'] ?? []),
        ]);
    }

    if (in_array($run->status, [import_run_repository::STATUS_SUCCESS, import_run_repository::STATUS_RUNNING], true)) {
        $totals = ['created' => 0, 'skipped' => 0, 'failed' => 0, 'total' => 0];
        foreach ($decoded as $tenantresult) {
            $totals['created'] += (int)($tenantresult['created'] ?? 0);
            $totals['skipped'] += (int)($tenantresult['skipped'] ?? 0);
            $totals['failed'] += count($tenantresult['failed'] ?? []);
            $totals['total'] += (int)($tenantresult['total'] ?? 0);
        }
        return get_string('summarytotals', 'local_lehrgaengeapi', (object)$totals);
    }
    if ($run->status === import_run_repository::STATUS_ERROR) {
        return s($decoded['error'] ?? '');
    }
    if ($run->status === import_run_repository::STATUS_SKIPPED) {
        return s($decoded['reason'] ?? '');
    }
    return '';
}

/**
 * Whether a run is a linking run (runs logged before the run type existed are imports).
 *
 * @param stdClass $run Run row.
 * @return bool
 */
function local_lehrgaengeapi_is_link_run(stdClass $run): bool {
    return ($run->runtype ?? import_run_repository::RUNTYPE_IMPORT) === import_run_repository::RUNTYPE_LINK;
}

/**
 * Display name of a run's type.
 *
 * @param stdClass $run Run row.
 * @return string
 */
function local_lehrgaengeapi_runtype_name(stdClass $run): string {
    $names = [
        import_run_repository::RUNTYPE_LINK => 'runtypelink',
        import_run_repository::RUNTYPE_UNDO => 'runtypeundo',
    ];
    return get_string($names[$run->runtype ?? ''] ?? 'runtypeimport', 'local_lehrgaengeapi');
}

/**
 * Detail view of a linking run: users, counts per outcome, failed users, link to the report.
 *
 * @param stdClass $run Run row.
 * @return void
 */
function local_lehrgaengeapi_render_link_run(stdClass $run): void {
    global $OUTPUT;

    $decoded = import_run_repository::decode_summary($run);

    if ($run->status === import_run_repository::STATUS_ERROR) {
        echo $OUTPUT->notification(s($decoded['error'] ?? ''), 'error');
        return;
    }
    if ($run->status === import_run_repository::STATUS_SKIPPED) {
        echo $OUTPUT->notification(s($decoded['reason'] ?? ''), 'warning');
        return;
    }

    $resultsurl = new moodle_url('/local/lehrgaengeapi/admin/link_results.php', ['runid' => $run->id]);
    $counts = new html_table();
    $counts->attributes['class'] = 'generaltable w-auto';
    $counts->data[] = [get_string('linkusers', 'local_lehrgaengeapi'), (int)($decoded['users'] ?? 0)];
    $outcomes = $decoded['outcomes'] ?? [];
    foreach (link_result_table::outcome_options() as $outcome => $label) {
        if (!empty($outcomes[$outcome])) {
            $counts->data[] = [
                html_writer::link(new moodle_url($resultsurl, ['outcome' => $outcome]), $label),
                (int)$outcomes[$outcome],
            ];
        }
    }
    echo $OUTPUT->heading(get_string('linkoutcomecounts', 'local_lehrgaengeapi'), 4);
    echo html_writer::table($counts);

    $failedusers = $decoded['failedusers'] ?? [];
    if ($failedusers) {
        $items = [];
        foreach ($failedusers as $userid => $message) {
            $items[] = html_writer::tag('li', html_writer::link(
                new moodle_url('/user/profile.php', ['id' => $userid]),
                (int)$userid
            ) . ' – ' . s($message));
        }
        echo $OUTPUT->notification(get_string('linkfailedusers', 'local_lehrgaengeapi'), 'warning');
        echo html_writer::tag('ul', implode('', $items));
    }

    echo html_writer::link($resultsurl, get_string('viewlinkresults', 'local_lehrgaengeapi'), ['class' => 'btn btn-primary']);
}

/**
 * Detail view of an undo run: the reverted import run, counts per change and what failed.
 *
 * @param stdClass $run Run row.
 * @return void
 */
function local_lehrgaengeapi_render_undo_run(stdClass $run): void {
    global $OUTPUT;

    $decoded = import_run_repository::decode_summary($run);

    if ($run->status === import_run_repository::STATUS_ERROR) {
        echo $OUTPUT->notification(s($decoded['error'] ?? ''), 'error');
        return;
    }
    if ($run->status === import_run_repository::STATUS_SKIPPED) {
        echo $OUTPUT->notification(s($decoded['reason'] ?? ''), 'warning');
        return;
    }

    $importrunid = (int)($decoded['importrunid'] ?? 0);
    echo $OUTPUT->heading(html_writer::link(
        new moodle_url('/local/lehrgaengeapi/admin/import_runs.php', ['id' => $importrunid]),
        get_string('undoofrun', 'local_lehrgaengeapi', $importrunid)
    ), 4);

    $counts = new html_table();
    $counts->attributes['class'] = 'generaltable w-auto';
    $counts->head = [
        get_string('colaction', 'local_lehrgaengeapi'),
        get_string('colreverted', 'local_lehrgaengeapi'),
        get_string('colskippedgone', 'local_lehrgaengeapi'),
    ];
    $reverted = $decoded['reverted'] ?? [];
    $skipped = $decoded['skipped'] ?? [];
    foreach (array_keys($reverted + $skipped) as $action) {
        if (empty($reverted[$action]) && empty($skipped[$action])) {
            continue;
        }
        $counts->data[] = [
            import_journal::action_label((string)$action),
            (int)($reverted[$action] ?? 0),
            (int)($skipped[$action] ?? 0),
        ];
    }
    echo html_writer::table($counts);

    $errors = $decoded['errors'] ?? [];
    if ($errors) {
        $items = [];
        foreach ($errors as $error) {
            $parts = [import_journal::action_label((string)($error['action'] ?? ''))];
            if (!empty($error['userid'])) {
                $parts[] = html_writer::link(
                    new moodle_url('/user/profile.php', ['id' => $error['userid']]),
                    get_string('coluserid', 'local_lehrgaengeapi') . ' ' . (int)$error['userid']
                );
            }
            if (!empty($error['courseid'])) {
                $parts[] = html_writer::link(
                    new moodle_url('/course/view.php', ['id' => $error['courseid']]),
                    get_string('colcourse', 'local_lehrgaengeapi') . ' ' . (int)$error['courseid']
                );
            }
            $items[] = html_writer::tag('li', implode(' – ', $parts) . ': ' . s((string)($error['error'] ?? '')));
        }
        echo $OUTPUT->notification(get_string('undoerrors', 'local_lehrgaengeapi'), 'warning');
        echo html_writer::tag('ul', implode('', $items));
    }
}
