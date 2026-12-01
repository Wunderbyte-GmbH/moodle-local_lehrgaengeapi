<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     local_lehrgaengeapi
 * @category    string
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
$string['apikey'] = 'API-Schlüssel';
$string['apikeydesc'] = 'Geben Sie den API-Schlüssel für diesen Mandanten ein.';
$string['apirequestfailed'] = 'Externe API-Anfrage ist fehlgeschlagen.';
$string['autoimporterrorbody'] = 'Der automatische Import der Lehrgaenge ist mit einem Fehler abgebrochen. Details findest du in der Import-Historie.';
$string['autoimporterrorsubject'] = 'Automatischer Lehrgaenge-Import fehlgeschlagen';
$string['autoimportsuccessbody'] = 'Der automatische Import der Lehrgaenge ist abgeschlossen. Die Ergebnisse findest du in der Import-Historie.';
$string['autoimportsuccesssubject'] = 'Automatischer Lehrgaenge-Import abgeschlossen';
$string['backtooverview'] = 'Zurück zur Übersicht';
$string['baseurl'] = 'Basis-URL';
$string['baseurldesc'] = 'Basis-URL der externen API, z. B. https://api.example.com';
$string['cannotundo'] = 'Lauf {$a} kann nicht rückgängig gemacht werden. Nur der letzte abgeschlossene Import-Lauf mit Protokoll lässt sich einmalig rückgängig machen.';
$string['certificatefile'] = 'Dateiname des Client-Zertifikats';
$string['certificatefiledesc'] = 'Dateiname des Client-Zertifikats für diesen Mandanten. Moodle prüft, ob die Datei im konfigurierten Zertifikatspfad vorhanden ist.';
$string['certificationpath'] = 'Zertifikatspfad';
$string['certificationpathdesc'] = 'Absoluter Pfad zu einem Verzeichnis mit Client-Zertifikats- und Schlüsseldateien. Moodle prüft, ob dieser Pfad existiert und ein Verzeichnis ist.';
$string['colaction'] = 'Änderung';
$string['colalreadyenrolled'] = 'Bereits eingeschrieben';
$string['colalreadyunenrolled'] = 'Bereits ausgeschrieben';
$string['colapistatus'] = 'API-Status';
$string['colassignmentskipped'] = 'Zuordnung übersprungen';
$string['colausbildungenupdated'] = 'Ausbildungen aktualisiert';
$string['colbezeichnung'] = 'Bezeichnung';
$string['colbis'] = 'Bis';
$string['colcompleted'] = 'Abgeschlossen';
$string['colcount'] = 'Anzahl';
$string['colcourse'] = 'Kurs';
$string['colcreated'] = 'Erstellt';
$string['colended'] = 'Beendet am';
$string['colenrolled'] = 'Eingeschrieben';
$string['colexternalid'] = 'Florix-ID';
$string['colfailed'] = 'Fehlgeschlagen';
$string['colkurzbezeichnung'] = 'Kurzbezeichnung';
$string['collectioncourse'] = 'Sammelkurs (kein Moodle-Kurs)';
$string['collectionkurzbezeichnung'] = 'Kurzbezeichnung des Florix-Sammelkurses';
$string['collectionkurzbezeichnungdesc'] = 'Florix führt Personen ohne echten Lehrgang (z. B. letzter Lehrgang vor 2000) in einem Sammelkurs mit dieser Kurzbezeichnung. Für diesen Lehrgang legt der Import keinen Moodle-Kurs an und schreibt niemanden ein; er übernimmt nur die Personen, ihre Ausbildungen und den Mandanten. Groß-/Kleinschreibung spielt keine Rolle. Leer lassen, um die Erkennung abzuschalten.';
$string['collehrgaenge'] = 'Anzahl Lehrgänge';
$string['collehrgaengelist'] = 'Lehrgänge (Mandant: Kurzbezeichnung (Florix-ID))';
$string['colmessage'] = 'Meldung';
$string['colnoop'] = 'Keine Aktion';
$string['colort'] = 'Ort';
$string['coloutcome'] = 'Ergebnis';
$string['colparticipantid'] = 'Teilnehmer-ID (Florix)';
$string['colreverted'] = 'Zurückgenommen';
$string['colruntype'] = 'Art';
$string['colshortname'] = 'Geplanter Kurzname';
$string['colskipped'] = 'Übersprungen';
$string['colskippedgone'] = 'Übersprungen (nicht mehr vorhanden)';
$string['colsourceshortname'] = 'Ursprünglicher Kurzname';
$string['colstarted'] = 'Gestartet am';
$string['colstatus'] = 'Status';
$string['colsummary'] = 'Ergebnis';
$string['coltenant'] = 'Mandant';
$string['coltotal'] = 'Gesamt';
$string['coltriggeredby'] = 'Ausgelöst von';
$string['colunenrolled'] = 'Ausgeschrieben';
$string['coluser'] = 'Moodle-Nutzer';
$string['colusercreated'] = 'Neue Nutzer';
$string['coluserexisting'] = 'Bestehende Nutzer';
$string['coluserid'] = 'User-ID';
$string['coluserskipped'] = 'Nutzer übersprungen';
$string['colvon'] = 'Von';
$string['colyear'] = 'Jahr';
$string['completion'] = 'Abschluss';
$string['failedentry'] = 'Lehrgang {$a->id}: {$a->error}';
$string['failedlehrgaenge'] = 'Lehrgänge mit fehlgeschlagenem Teilnehmer-Sync';
$string['filterall'] = 'Alle';
$string['filtercourse'] = 'Kurs-Kurzname enthält';
$string['filterexternalid'] = 'Florix-ID';
$string['filteroutcome'] = 'Ergebnis';
$string['filterremove'] = 'Filter entfernen';
$string['filtertenant'] = 'Mandant';
$string['filtertenantnone'] = 'Ohne Mandant';
$string['filteruserid'] = 'User-ID';
$string['importbusy'] = 'Es läuft bereits ein anderer Sync. Bitte versuche es in ein paar Minuten erneut.';
$string['importresultscoursefilter'] = 'Nur Lehrgänge des Kurses mit ID {$a}';
$string['importresultsheading'] = 'Import-Ergebnis von Lauf {$a}';
$string['importresultslink'] = 'Ergebnis pro Kurs und Lehrgang';
$string['importresultspagename'] = 'Import-Ergebnis';
$string['importresultsviewcourse'] = 'Pro Moodle-Kurs';
$string['importresultsviewlehrgang'] = 'Pro Lehrgang';
$string['importrunspagename'] = 'Import-Historie';
$string['importstarted'] = 'Import für das Jahr {$a} wurde gestartet. Das kann je nach Datenmenge einige Minuten dauern — du erhältst eine Benachrichtigung, sobald er fertig ist.';
$string['intervallehrgaenge'] = 'Synchronisierungsintervall: Lehrgänge-Liste (Sekunden)';
$string['intervallehrgaengedesc'] = 'Legt fest, wie oft die geplante Aufgabe die Lehrgänge-Liste synchronisieren soll.';
$string['intervalteilnehmer'] = 'Synchronisierungsintervall: Teilnehmer (Sekunden)';
$string['intervalteilnehmerdesc'] = 'Legt fest, wie oft die geplante Aufgabe Teilnehmer für Lehrgänge synchronisieren soll.';
$string['journalaction_completed'] = 'Kursabschluss gesetzt';
$string['journalaction_coursecreated'] = 'Kurs angelegt';
$string['journalaction_enrolled'] = 'Eingeschrieben';
$string['journalaction_groupcreated'] = 'Gruppe angelegt';
$string['journalaction_groupmemberadded'] = 'Zu Gruppe hinzugefügt';
$string['journalaction_unenrolled'] = 'Ausgeschrieben';
$string['journalaction_usercreated'] = 'User angelegt';
$string['keyfile'] = 'Dateiname des Client-Schlüssels';
$string['keyfiledesc'] = 'Dateiname des Client-Schlüssels für diesen Mandanten. Moodle prüft, ob die Datei im konfigurierten Zertifikatspfad vorhanden ist.';
$string['linkerrornomanualenrol'] = 'Der Kurs hat keine manuelle Einschreibung, der User konnte nicht eingeschrieben werden.';
$string['linkerrornomapping'] = 'Für diesen User gibt es keine Zuordnung zu einer Florix-ID, er konnte nicht eingeschrieben werden.';
$string['linkfailedusers'] = 'Bei folgenden Usern ist die Verknüpfung unerwartet abgebrochen (die übrigen wurden verarbeitet):';
$string['linkintro'] = 'Schreibt alle User anhand ihrer abgeschlossenen Ausbildungen (Status BESTANDEN oder TEILGENOMMEN) in den passenden Abschlusskurs (_alt) ein und markiert den Kurs als abgeschlossen. Gesucht wird zuerst in den Mandanten des Users, dann bei der HLFS. Ausbildungen ohne passenden Kurs werden übersprungen. Der Lauf erfolgt im Hintergrund; du wirst benachrichtigt, sobald er fertig ist, und findest das Ergebnis je User und Ausbildung in der Import-Historie.';
$string['linkoutcome_already'] = 'Bereits zugeordnet';
$string['linkoutcome_error'] = 'Fehler';
$string['linkoutcome_linked_hlfs'] = 'Zugeordnet (HLFS)';
$string['linkoutcome_linked_own'] = 'Zugeordnet (eigener Mandant)';
$string['linkoutcome_notcompleted'] = 'Nicht abgeschlossen';
$string['linkoutcome_notfound'] = 'Kurs nicht gefunden';
$string['linkoutcome_notype'] = 'Ohne Kurstyp';
$string['linkoutcome_statusopen'] = 'Status offen';
$string['linkoutcomecounts'] = 'Ergebnisse';
$string['linkpagename'] = 'Ausbildungen verknüpfen';
$string['linkresultsheading'] = 'Verknüpfung #{$a} – Ergebnis je Ausbildung';
$string['linkresultspagename'] = 'Ergebnis der Verknüpfung';
$string['linkrunerrorbody'] = 'Die Verknüpfung der Ausbildungen ist mit einem Fehler abgebrochen. Details findest du in der Import-Historie.';
$string['linkrunerrorsubject'] = 'Verknüpfung der Ausbildungen fehlgeschlagen';
$string['linkrunskippedbody'] = 'Die Verknüpfung der Ausbildungen konnte nicht starten, da zu diesem Zeitpunkt ein Import lief. Bitte versuche es erneut.';
$string['linkrunskippedsubject'] = 'Verknüpfung der Ausbildungen konnte nicht starten';
$string['linkrunsuccessbody'] = 'Die Verknüpfung der Ausbildungen mit den Abschlusskursen ist abgeschlossen. Das Ergebnis je User und Ausbildung findest du in der Import-Historie.';
$string['linkrunsuccesssubject'] = 'Verknüpfung der Ausbildungen abgeschlossen';
$string['linkstarted'] = 'Die Verknüpfung der Ausbildungen wurde gestartet. Du erhältst eine Benachrichtigung, sobald sie fertig ist.';
$string['linksummarytotals'] = '{$a->users} User, {$a->linked} zugeordnet, {$a->notfound} Kurs nicht gefunden, {$a->errors} Fehler';
$string['linkusers'] = 'Verarbeitete User';
$string['lockbusy'] = 'Ein anderer Lehrgaenge-Sync läuft bereits. Dieser Lauf wird automatisch per faildelay wiederholt.';
$string['manualimporterrorbody'] = 'Der manuelle Import der Lehrgaenge für das Jahr {$a} ist mit einem Fehler abgebrochen. Details findest du in der Import-Historie.';
$string['manualimporterrorsubject'] = 'Lehrgaenge-Import {$a} fehlgeschlagen';
$string['manualimportintro'] = 'Wähle ein Jahr aus und starte den Import. Der Import läuft im Hintergrund und kann je nach Datenmenge mehrere Minuten dauern. Du wirst benachrichtigt, sobald er abgeschlossen ist, und findest das Ergebnis danach in der Import-Historie.';
$string['manualimportpagename'] = 'Manueller Lehrgaenge-Import';
$string['manualimportskippedbody'] = 'Der manuelle Import der Lehrgaenge für das Jahr {$a} konnte nicht starten, da zu diesem Zeitpunkt bereits ein anderer Sync lief. Bitte versuche es erneut.';
$string['manualimportskippedsubject'] = 'Lehrgaenge-Import {$a} konnte nicht gestartet werden';
$string['manualimportsuccessbody'] = 'Der manuelle Import der Lehrgaenge für das Jahr {$a} ist abgeschlossen. Die Ergebnisse findest du in der Import-Historie.';
$string['manualimportsuccesssubject'] = 'Lehrgaenge-Import {$a} abgeschlossen';
$string['messageprovider:importcomplete'] = 'Benachrichtigung über abgeschlossenen Lehrgaenge-Import (manuell und automatisch)';
$string['norunsyet'] = 'Es wurden noch keine Import-Läufe protokolliert.';
$string['notifyusers'] = 'Benachrichtigung bei automatischem Import';
$string['notifyusersdesc'] = 'Diese Benutzer werden benachrichtigt, wenn der automatische Lehrgaenge-Import abgeschlossen ist oder mit einem Fehler abbricht. Benutzer können über Namen oder E-Mail-Adresse gesucht werden, Mehrfachauswahl ist möglich. Der Link in der Benachrichtigung öffnet die Import-Historie, die nur mit der Berechtigung zum Ändern der Website-Konfiguration einsehbar ist.';
$string['outcome_alreadyenrolled'] = 'Bereits eingeschrieben';
$string['outcome_alreadyunenrolled'] = 'Bereits ausgeschrieben (war nicht eingeschrieben)';
$string['outcome_completed'] = ' + abgeschlossen';
$string['outcome_enrolled'] = 'Eingeschrieben';
$string['outcome_noop'] = 'Keine Aktion (Status ohne Regel)';
$string['outcome_skipped'] = 'Übersprungen';
$string['outcome_skipped_noid'] = 'Übersprungen: keine Teilnehmer-ID';
$string['outcome_skipped_nouser'] = 'Übersprungen: kein Moodle-Nutzer';
$string['outcome_unenrolled'] = 'Ausgeschrieben';
$string['participantdetails'] = 'Teilnehmer-Details je Kurs';
$string['participantoutcomes'] = 'Teilnehmer je Kurs und Lehrgang (Aktion)';
$string['pluginname'] = 'Lehrgaenge API';
$string['rawsummary'] = 'Rohdaten (JSON)';
$string['requestdelayms'] = 'Verzögerung zwischen Teilnehmer-Anfragen (ms)';
$string['requestdelaymsdesc'] = 'Wartezeit in Millisekunden vor jeder /teilnehmer-API-Anfrage. Erhöhen Sie diesen Wert, wenn die externe API HTTP 429 (Rate-Limit) zurückgibt. Standard: 500 ms.';
$string['rundetailheading'] = 'Import-Lauf #{$a}';
$string['runnotfound'] = 'Dieser Import-Lauf wurde nicht gefunden.';
$string['runtypeimport'] = 'Import';
$string['runtypelink'] = 'Verknüpfung';
$string['runtypeundo'] = 'Rückgängig';
$string['settingsheading'] = 'Einstellungen der externen API';
$string['skipnamepatterns'] = 'Platzhalter-Teilnehmende nicht übernehmen';
$string['skipnamepatternsdesc'] = 'Ein regulärer Ausdruck pro Zeile. Passt der Vor- oder Nachname einer Person auf einen davon, legt der Import für sie kein Konto an und schreibt sie nirgends ein. Vorgabe: Platzhalter wie „1xNN“ oder „2 x NN“ und Namen ohne Buchstaben wie „? !“. Leer lassen, um nichts zu filtern.';
$string['startimport'] = 'Import starten';
$string['startlink'] = 'Verknüpfung starten';
$string['startnewimport'] = 'Neuen Import starten';
$string['statuserror'] = 'Fehler';
$string['statusrunning'] = 'Läuft';
$string['statusskipped'] = 'Übersprungen';
$string['statussuccess'] = 'Erfolgreich';
$string['summarytotals'] = '{$a->created} erstellt, {$a->skipped} übersprungen, {$a->failed} fehlgeschlagen, {$a->total} gesamt';
$string['targetcourseid'] = 'Zielkurs-ID für die Synchronisierung von Lehrgaengen';
$string['targetcourseiddesc'] = 'Zielkurs-ID für die Synchronisierung von Lehrgaengen. Dieser Kurs wird als Masterkurs verwendet.';
$string['tasklinkausbildungen'] = 'Ausbildungen mit Abschlusskursen verknüpfen';
$string['taskmanualimportlehrgaenge'] = 'Manueller Lehrgaenge-Import (Jahr)';
$string['tasksynclehrgaenge'] = 'Lehrgaenge synchronisieren (externe API)';
$string['taskundoimport'] = 'Import-Lauf rückgängig machen';
$string['tenantdescription'] = 'Für jeden Mandanten können Sie ein eigenes API-Token, ein Client-Zertifikat und einen Client-Schlüssel angeben.';
$string['tenantheading'] = 'Mandanten-Einstellungen';
$string['tenantserrors'] = 'Bei folgenden Mandanten ist der Abruf der Lehrgänge-Liste fehlgeschlagen (übersprungen, restliche Mandanten wurden trotzdem verarbeitet):';
$string['timeout'] = 'Zeitlimit für Anfragen (Sekunden)';
$string['timeoutdesc'] = 'HTTP-Zeitlimit in Sekunden für externe API-Aufrufe.';
$string['token'] = 'API-Token';
$string['tokendesc'] = 'Token zur Authentifizierung gegenüber der externen API. Wird in der Moodle-Konfiguration gespeichert.';
$string['triggeredbysystem'] = 'System (automatisch)';
$string['triggeredbyunknown'] = 'Unbekannter Benutzer';
$string['undobutton'] = 'Diesen Import rückgängig machen';
$string['undoconfirm'] = 'Import-Lauf {$a->id} vom {$a->time} wirklich rückgängig machen? Das kann nicht zurückgenommen werden. Um die Daten wieder zu bekommen, ist danach ein neuer Import nötig.';
$string['undoerrors'] = 'Nicht zurückgenommen (Fehler)';
$string['undointro'] = 'Folgende Änderungen dieses Laufs werden zurückgenommen. Angelegte User und Kurse werden gelöscht, auch wenn sie inzwischen genutzt wurden. Bereits ausgestellte Zertifikate, Badges und verschickte Mails bleiben bestehen. Ändert eine Florix-Quelle nichts, holt der nächste Import dieselben Daten wieder – den automatischen Import vorher aussetzen.';
$string['undoneby'] = 'Dieser Lauf wurde durch Lauf {$a} rückgängig gemacht.';
$string['undoofrun'] = 'Rückgängig gemacht: Import-Lauf {$a}';
$string['undopagename'] = 'Import-Lauf rückgängig machen';
$string['undorunerrorbody'] = 'Das Rückgängigmachen des Import-Laufs ist mit einem Fehler abgebrochen. Details findest du in der Import-Historie.';
$string['undorunerrorsubject'] = 'Rückgängigmachen des Imports fehlgeschlagen';
$string['undorunskippedbody'] = 'Das Rückgängigmachen konnte nicht starten, da zu diesem Zeitpunkt ein Import oder eine Verknüpfung lief. Bitte versuche es erneut.';
$string['undorunskippedsubject'] = 'Rückgängigmachen des Imports konnte nicht starten';
$string['undorunsuccessbody'] = 'Der Import-Lauf wurde rückgängig gemacht. Was zurückgenommen wurde, findest du in der Import-Historie. Für die Daten ist jetzt ein neuer Import nötig.';
$string['undorunsuccesssubject'] = 'Import-Lauf rückgängig gemacht';
$string['undostarted'] = 'Das Rückgängigmachen wurde gestartet. Du wirst benachrichtigt, sobald es fertig ist.';
$string['undosummarytotals'] = 'Import-Lauf {$a->run}: {$a->reverted} zurückgenommen, {$a->skipped} übersprungen, {$a->errors} Fehler';
$string['unfoundhlfscourses'] = 'HLFS-Lehrgänge ohne Kurs';
$string['unfoundhlfscoursesinfo'] = '{$a} HLFS-Lehrgänge konnten nicht angelegt werden, da weder eine Vorlage, ein Vorjahreskurs noch ein gültiger Musterkurs (Zielkurs-ID) gefunden wurde oder bereits ein Kurs mit dem geplanten Kurznamen existiert.';
$string['viewdetails'] = 'Details ansehen';
$string['viewlinkresults'] = 'Ergebnis je Ausbildung ansehen';
$string['yearautomatic'] = 'Automatisch';
$string['yearfield'] = 'Jahr';
$string['yearfield_help'] = 'Es werden alle Lehrgaenge mit Datum vom 1. Januar bis 31. Dezember des ausgewählten Jahres importiert bzw. aktualisiert, über alle konfigurierten Mandanten hinweg.';
