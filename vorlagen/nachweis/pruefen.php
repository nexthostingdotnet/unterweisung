<?php

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Prüft ein Nachweis-Paket der Nextcloud-App „Unterweisungen & Richtlinien“ ohne Nextcloud und ohne Nexthosting.
// Checks a record export of the Nextcloud app "Staff Briefings & Policies" without Nextcloud and without Nexthosting.
//
//   php pruefen.php [ordner/folder]      (PHP 8.1+ mit/with sodium)
//
// Rückgabe / exit code: 0 = stimmig, jeder Eintrag zeitnah verankert / consistent, every entry anchored in time
//                       3 = stimmig, nur teilweise oder verspätet verankert / consistent, anchored only partly or late
//                       2 = in sich stimmig, aber nicht (gültig) verankert / consistent but not (validly) anchored
//                       1 = Fehler / errors
//
// Für eine ernsthafte Prüfung dieses Skript nicht aus dem Paket nehmen, sondern aus dem veröffentlichten Quellcode der
// App (vorlagen/nachweis/pruefen.php). Die Anker-Schlüssel unten stehen dort auch in lib/Lizenz/AnkerSchluessel.php.
// For a serious check, take this script from the published source code of the app, not from the export.

declare(strict_types=1);

/** Öffentliche Anker-Schlüssel des Lizenzservers (Ed25519, kid => base64). Nur diese belegen einen Zeitstempel. */
const ANKER_SCHLUESSEL = [
	'anker-2026a' => 'U+O1SSHwqwSpeUVj6YYC9JkIANYo1vcc30KHuOT6c18=',
	'anker-2026b' => 't/dzLCsE89qBdKqKj7SKu3flupqVgVMvfFtu+UkimLs=',
];
const ARTEN = ['konto', 'link', 'storno'];
/** Uhren von Nextcloud und Lizenzserver dürfen so weit auseinanderliegen (Sekunden). */
const TOLERANZ = 600;
/** Ein Anker gilt als zeitnah, wenn er höchstens so lange nach dem Eintrag entstand (Sekunden). */
const ZEITNAH = 3 * 86400;
/** Spalten von bestaetigungen.csv; die letzte ist die Art als Code (konto, link, storno). */
const SPALTEN = 14;
/** Was im Paket stehen darf (alles andere meldet das Skript). */
const DATEIEN = ['bestaetigungen.csv', 'kette.jsonl', 'anker.json', 'testschluessel.json', 'pruefen.php', 'LIESMICH.txt', 'VOLLSTAENDIG.txt', 'fassungen', 'dokumente'];

$ordner = rtrim($argv[1] ?? __DIR__, '/\\');
$fehler = 0;
$warnungen = 0;

function meldung(string $de, string $en): void {
	echo $de . ' / ' . $en . "\n";
}

function fehler(string $de, string $en): void {
	global $fehler;
	$fehler++;
	meldung('FEHLER ' . $de, 'ERROR ' . $en);
}

function warnung(string $de, string $en): void {
	global $warnungen;
	$warnungen++;
	meldung('WARNUNG ' . $de, 'WARNING ' . $en);
}

function kanonisch(mixed $d): mixed {
	if (!is_array($d)) {
		return $d;
	}
	if (!array_is_list($d)) {
		ksort($d, SORT_STRING);
	}
	return array_map('kanonisch', $d);
}

function json(mixed $d): string {
	return (string)json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

/** Wie die App eine CSV-Zelle schreibt (Formelschutz, Zeilenumbrüche) – zum Vergleich mit der Kette. */
function zelle(string|int|null $w): string {
	$s = (string)($w ?? '');
	if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r", "\n", '|', '%'], true) && !is_int($w)) {
		$s = "'" . $s;
	}
	return str_replace(["\r\n", "\r", "\n"], ' ', $s);
}

if (!extension_loaded('sodium')) {
	meldung('PHP-Erweiterung sodium fehlt', 'PHP extension sodium is missing');
	exit(1);
}
if (!is_file($ordner . '/kette.jsonl')) {
	meldung('kette.jsonl nicht gefunden in ' . $ordner, 'kette.jsonl not found in ' . $ordner);
	exit(1);
}

// 1. Fassungen: Hash = sha256("nh-unterweisung-fassung-v1\n" + id + "\n" + version + "\n" + kanonisches JSON)
foreach (glob($ordner . '/*') ?: [] as $datei) {
	if (!in_array(basename($datei), DATEIEN, true)) {
		warnung('Unbekannte Datei im Paket: ' . basename($datei), 'unknown file in the export: ' . basename($datei));
	}
}
$fassungen = [];
foreach (glob($ordner . '/fassungen/*') ?: [] as $datei) {
	$f = str_ends_with($datei, '.json') ? json_decode((string)file_get_contents($datei), true) : null;
	if (!is_array($f) || !is_int($f['inhalt_id'] ?? null) || !is_int($f['version'] ?? null) || !is_string($f['hash'] ?? null) || !is_array($f['daten'] ?? null)) {
		fehler('Fassung nicht lesbar: ' . basename($datei), 'version unreadable: ' . basename($datei));
		continue;
	}
	$k = $f['inhalt_id'] . ':' . $f['version'];
	// Der Fassungs-Hash hat kein Geheimnis: Nur der Name der Datei und die Kette legen fest, welche Fassung gilt.
	if (basename($datei) !== $f['inhalt_id'] . '-v' . $f['version'] . '.json') {
		fehler('Dateiname passt nicht zur Fassung: ' . basename($datei), 'file name does not match the version: ' . basename($datei));
	}
	if (isset($fassungen[$k])) {
		fehler("Fassung {$f['inhalt_id']} v{$f['version']} steht mehrfach im Paket", "version {$f['inhalt_id']} v{$f['version']} appears more than once");
	}
	$soll = hash('sha256', "nh-unterweisung-fassung-v1\n" . $f['inhalt_id'] . "\n" . $f['version'] . "\n" . json(kanonisch($f['daten'])));
	if (!hash_equals($soll, $f['hash'])) {
		fehler("Fassung {$f['inhalt_id']} v{$f['version']}: Hash passt nicht", "version {$f['inhalt_id']} v{$f['version']}: hash mismatch");
	}
	$fassungen[$k] = $f;
}
meldung(count($fassungen) . ' Fassungen geprüft', count($fassungen) . ' versions checked');

// 2. Dokumente: jede Datei muss zu dem Hash passen, den ihre Fassung nennt
$dokumente = 0;
$bekannt = [];
foreach ($fassungen as $f) {
	$d = $f['daten']['datei'] ?? null;
	if (!is_array($d) || !is_string($d['hash'] ?? null)) {
		continue;
	}
	if (isset($bekannt[$d['hash']])) {
		continue; // mehrere Fassungen mit demselben Dokument
	}
	$bekannt[$d['hash']] = true;
	if ((glob($ordner . '/dokumente/' . $d['hash'] . '.*') ?: []) === []) {
		fehler("Dokument zu Fassung {$f['inhalt_id']} v{$f['version']} fehlt", "document of version {$f['inhalt_id']} v{$f['version']} is missing");
		continue;
	}
	$dokumente++;
}
// Jede Datei nachrechnen: Name bis zum ersten Punkt = SHA-256 des Inhalts, höchstens eine Datei je Hash
$jeHash = [];
foreach (glob($ordner . '/dokumente/*') ?: [] as $datei) {
	$h = explode('.', basename($datei))[0];
	if (!hash_equals($h, (string)hash_file('sha256', $datei))) {
		fehler('Dokument ' . basename($datei) . ' passt nicht zu seinem Hash', 'document ' . basename($datei) . ' does not match its hash');
	}
	if (isset($jeHash[$h])) {
		fehler('Mehr als eine Datei für Dokument ' . $h, 'more than one file for document ' . $h);
	}
	$jeHash[$h] = true;
	if (!isset($bekannt[$h])) {
		warnung('Dokument ohne Fassung: ' . basename($datei), 'document without version: ' . basename($datei));
	}
}
meldung($dokumente . ' Dokumente geprüft', $dokumente . ' documents checked');

// 3. Kette: kette = sha256("nh-unterweisung-kette-v1\n" + vorher + "\n" + JSON([...]))
$vorher = str_repeat('0', 64);
$kette = [];
$eintraege = [];
$storniert = [];
$benutzt = [];
$rueckwaerts = 0;
$n = 0;
$gebrochen = false;
foreach (file($ordner . '/kette.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $zeile) {
	$e = json_decode($zeile, true);
	$n++;
	if (!is_array($e) || !isset($e['seq'], $e['kette'], $e['vorher'], $e['art']) || !is_int($e['zeit'] ?? null)) {
		fehler("Eintrag {$n} nicht lesbar", "entry {$n} unreadable");
		$gebrochen = true;
		break;
	}
	$feld = [$e['seq'], $e['inhalt_id'], $e['version'], $e['fassung_hash'], $e['sprache'], $e['art'], $e['uid'] ?? '', $e['name'],
		$e['zusatz'] ?? '', $e['link_id'] ?? 0, $e['quiz_richtig'] ?? -1, $e['quiz_gesamt'] ?? -1, $e['zeit'], $e['bezug'] ?? 0];
	$soll = hash('sha256', "nh-unterweisung-kette-v1\n" . $vorher . "\n" . json($feld));
	if ($e['seq'] !== $n || $e['vorher'] !== $vorher || !hash_equals($soll, (string)$e['kette'])) {
		fehler("Kette bricht bei Eintrag {$n}", "chain breaks at entry {$n}");
		$gebrochen = true;
		break;
	}
	$k = $e['inhalt_id'] . ':' . $e['version'];
	$benutzt[$k] = true;
	if (!isset($fassungen[$k])) {
		fehler("Eintrag {$n}: Fassung {$e['inhalt_id']} v{$e['version']} fehlt im Paket", "entry {$n}: version {$e['inhalt_id']} v{$e['version']} missing from export");
	} elseif ($fassungen[$k]['hash'] !== $e['fassung_hash']) {
		fehler("Eintrag {$n}: Fassung passt nicht", "entry {$n}: version mismatch");
	} elseif (!is_string($e['sprache']) || !is_array($fassungen[$k]['daten']['sprachen'][$e['sprache']] ?? null)) {
		fehler("Eintrag {$n}: Sprache fehlt in der Fassung", "entry {$n}: language missing from the version");
	}
	if ($n > 1 && $eintraege[$n - 1]['zeit'] > $e['zeit'] + TOLERANZ) {
		$rueckwaerts++;
	}
	if (!in_array($e['art'], ARTEN, true)) {
		fehler("Eintrag {$n}: unbekannte Art", "entry {$n}: unknown type");
	}
	if ($e['art'] === 'storno') {
		$b = $e['bezug'] ?? null;
		$o = is_int($b) ? ($eintraege[$b] ?? null) : null;
		if ($o === null || $o['art'] !== 'link' || isset($storniert[$b])) {
			fehler("Eintrag {$n}: Storno ohne gültigen Bezug", "entry {$n}: cancellation without valid reference");
		} elseif ($o['inhalt_id'] !== $e['inhalt_id'] || $o['version'] !== $e['version'] || $o['fassung_hash'] !== $e['fassung_hash'] || ($o['link_id'] ?? null) !== ($e['link_id'] ?? null)) {
			fehler("Eintrag {$n}: Storno passt nicht zum stornierten Eintrag", "entry {$n}: cancellation does not match the cancelled entry");
		} else {
			$storniert[$b] = $n;
		}
	} elseif (($e['bezug'] ?? null) !== null) {
		fehler("Eintrag {$n}: Bezug nur bei Storno erlaubt", "entry {$n}: reference only allowed for cancellations");
	}
	$kette[$n] = $e['kette'];
	$eintraege[$n] = $e;
	$vorher = $e['kette'];
}
meldung($n . ' Einträge in der Kette, davon ' . count($storniert) . ' storniert', $n . ' entries in the chain, ' . count($storniert) . ' of them cancelled');
if ($rueckwaerts > 0) {
	warnung("{$rueckwaerts} Einträge haben eine frühere Zeit als ihr Vorgänger", "{$rueckwaerts} entries have an earlier time than their predecessor");
}
if (!$gebrochen) {
	// Der Export schreibt nur Fassungen, auf die Einträge verweisen
	foreach (array_diff_key($fassungen, $benutzt) as $f) {
		fehler("Fassung {$f['inhalt_id']} v{$f['version']}: kein Eintrag verweist darauf", "version {$f['inhalt_id']} v{$f['version']}: no entry refers to it");
	}
}

// Vollständigkeit: Der Export schreibt VOLLSTAENDIG.txt als letzte Datei. Fehlt sie, brach der Export ab.
$voll = is_file($ordner . '/VOLLSTAENDIG.txt') ? (string)file_get_contents($ordner . '/VOLLSTAENDIG.txt') : null;
if ($voll === null) {
	fehler('VOLLSTAENDIG.txt fehlt: Der Export ist unvollständig oder abgebrochen.', 'VOLLSTAENDIG.txt is missing: the export is incomplete or was cut off.');
} else {
	$soll = ['eintraege' => $n, 'fassungen' => count($fassungen), 'dokumente' => count(glob($ordner . '/dokumente/*') ?: [])];
	foreach ($soll as $was => $wert) {
		if (preg_match('/^' . $was . '=(\d+)$/m', $voll, $m) !== 1 || (int)$m[1] !== $wert) {
			fehler("VOLLSTAENDIG.txt: Anzahl {$was} passt nicht", "VOLLSTAENDIG.txt: number of {$was} does not match");
		}
	}
}

// 4. bestaetigungen.csv muss genau die Kette wiedergeben (wer die CSV ändert, fällt hier auf)
$csvDatei = $ordner . '/bestaetigungen.csv';
if (!is_file($csvDatei)) {
	fehler('bestaetigungen.csv fehlt', 'bestaetigungen.csv is missing');
} elseif (!$gebrochen) {
	$zeilen = preg_split("/\r\n|\n/", (string)file_get_contents($csvDatei)) ?: [];
	$zeilen = array_values(array_filter($zeilen, static fn (string $z): bool => $z !== ''));
	$kopf = array_shift($zeilen); // Kopfzeile (mit BOM)
	if ($kopf === null || count(str_getcsv($kopf, ';', '"', '')) !== SPALTEN) {
		fehler('bestaetigungen.csv: Kopfzeile hat nicht ' . SPALTEN . ' Spalten', 'bestaetigungen.csv: header does not have ' . SPALTEN . ' columns');
	}
	if (count($zeilen) !== $n) {
		fehler('bestaetigungen.csv hat ' . count($zeilen) . " Zeilen, die Kette {$n} Einträge", 'bestaetigungen.csv has ' . count($zeilen) . " rows, the chain {$n} entries");
	}
	foreach ($zeilen as $i => $zeile) {
		$z = str_getcsv($zeile, ';', '"', '');
		$e = $eintraege[$i + 1] ?? null;
		if ($e === null) {
			break;
		}
		$titel = $fassungen[$e['inhalt_id'] . ':' . $e['version']]['daten']['sprachen'][$e['sprache']]['titel'] ?? null;
		$quiz = is_int($e['quiz_gesamt'] ?? null) ? ($e['quiz_richtig'] ?? '') . '/' . $e['quiz_gesamt'] : '';
		$soll = [
			0 => gmdate('Y-m-d H:i:s', (int)$e['zeit']), 1 => zelle($e['name']), 2 => zelle($e['uid'] ?? null), 3 => zelle($e['zusatz'] ?? null),
			5 => zelle(is_string($titel) ? $titel : null), 6 => (string)$e['version'], 7 => zelle($e['sprache']), 8 => $quiz,
			9 => (string)$e['seq'], 10 => (string)($e['bezug'] ?? ''), 11 => (string)($storniert[$e['seq']] ?? ''), 12 => (string)$e['kette'],
			13 => (string)$e['art'],
		];
		// Spalte 4 (Teilnahme) ist übersetzt; ihr Inhalt steht als Code in Spalte 13 und wird dort verglichen.
		foreach ($soll as $spalte => $wert) {
			if (count($z) !== SPALTEN || ($z[$spalte] ?? null) !== $wert) {
				fehler('bestaetigungen.csv Zeile ' . ($i + 2) . ' weicht von der Kette ab', 'bestaetigungen.csv row ' . ($i + 2) . ' differs from the chain');
				break;
			}
		}
	}
}

// 5. Anker-Belege: Ed25519 über "nh-lizenz-anker-v1\n" + kid + "\n" + daten, nur mit den Schlüsseln oben
$test = is_file($ordner . '/testschluessel.json') ? (json_decode((string)file_get_contents($ordner . '/testschluessel.json'), true) ?: []) : [];
if ($test !== []) {
	warnung('Paket enthält Testschlüssel. Damit geprüfte Anker sind KEIN Beleg.', 'export contains test keys. Anchors checked with them are NO proof.');
}
$belege = is_file($ordner . '/anker.json') ? (json_decode((string)file_get_contents($ordner . '/anker.json'), true) ?: []) : [];
$verankertBis = 0;
$verankertAm = '';
$verankertZeit = PHP_INT_MAX;
$nurTest = false;
/** @var list<array{seq: int, zeit: int}> $gueltig */
$gueltig = [];
$herkunft = [];
foreach ($belege as $b) {
	$u = $b['beleg'] ?? null;
	if (!is_array($u) || !is_string($u['kid'] ?? null) || !is_string($u['daten'] ?? null) || !is_string($u['signatur'] ?? null)) {
		fehler('Anker ' . ($b['tag'] ?? '?') . ' nicht lesbar', 'anchor ' . ($b['tag'] ?? '?') . ' unreadable');
		continue;
	}
	$echt = isset(ANKER_SCHLUESSEL[$u['kid']]);
	$b64 = ANKER_SCHLUESSEL[$u['kid']] ?? (is_string($test[$u['kid']] ?? null) ? $test[$u['kid']] : '');
	$pub = base64_decode($b64, true);
	$sig = base64_decode(strtr($u['signatur'], '-_', '+/'), true);
	$ok = $pub !== false && strlen($pub) === 32 && $sig !== false && strlen($sig) === 64
		&& sodium_crypto_sign_verify_detached($sig, "nh-lizenz-anker-v1\n" . $u['kid'] . "\n" . $u['daten'], $pub);
	$d = json_decode((string)base64_decode(strtr($u['daten'], '-_', '+/')), true);
	$zeit = is_array($d) && is_string($d['zeit'] ?? null) ? strtotime($d['zeit']) : false;
	// Gleiche Prüfung wie die App: Format 1, diese App, Kette „nachweis“ (ein Beleg einer anderen App gilt nicht)
	if (!$ok || !is_array($d) || ($d['v'] ?? null) !== 1 || ($d['app'] ?? null) !== 'unterweisung' || ($d['kette'] ?? null) !== 'nachweis'
		|| $zeit === false || ($d['seq'] ?? null) !== $b['seq'] || ($d['kopf_hash'] ?? null) !== $b['kopf_hash'] || ($kette[$b['seq']] ?? null) !== $b['kopf_hash']) {
		fehler('Anker ' . ($b['tag'] ?? '?') . " (Eintrag {$b['seq']}) ungültig", 'anchor ' . ($b['tag'] ?? '?') . " (entry {$b['seq']}) invalid");
		continue;
	}
	if (!$echt) {
		$nurTest = true;
		meldung("Anker mit Testschlüssel: Eintrag {$b['seq']}", "anchor with test key: entry {$b['seq']}");
		continue;
	}
	meldung("Anker ok: Eintrag {$b['seq']} bestand spätestens am {$d['zeit']}", "anchor ok: entry {$b['seq']} existed at the latest on {$d['zeit']}");
	$gueltig[] = ['seq' => $b['seq'], 'zeit' => $zeit];
	$herkunft[(is_string($d['instanz'] ?? null) ? $d['instanz'] : '?') . ' / ' . (is_string($d['schluessel_fp'] ?? null) ? $d['schluessel_fp'] : '?')] = true;
	// „Stand spätestens“: frühester Anker am höchsten gedeckten Eintrag
	if ($b['seq'] > $verankertBis || ($b['seq'] === $verankertBis && $zeit < $verankertZeit)) {
		$verankertBis = $b['seq'];
		$verankertAm = (string)$d['zeit'];
		$verankertZeit = $zeit;
	}
}

// 6. Zeit der Anker: Ein Anker belegt nur, was zu seiner Zeit schon da war. Jeder Eintrag wird mit dem ersten Anker
//    verglichen, der ihn deckt. Liegt der Anker vor dem Eintrag, ist das unmöglich; liegt er weit danach, war der Eintrag
//    bis dahin nicht belegt (zum Beispiel eine neu geschriebene, rückdatierte Kette mit heutigem Anker). Zusätzlich
//    wird jeder Eintrag mit dem letzten Anker davor verglichen: Trägt er eine Zeit vor diesem Anker, fehlte er damals
//    (rückdatiert). Die App legt Anker nur bei höchstens TOLERANZ Uhrabweichung an, ein echter Eintrag löst das nicht aus.
usort($gueltig, static fn (array $a, array $b): int => [$a['seq'], $a['zeit']] <=> [$b['seq'], $b['zeit']]);
$spaet = 0;
$ersterSpaet = 0;
$ankerZeitSpaet = 0;
$unmoeglich = 0;
$rueckdatiert = 0;
$ersterRueck = 0;
$letzteAnkerZeit = 0;
foreach ($gueltig as $i => $a) {
	if ($letzteAnkerZeit > $a['zeit'] + TOLERANZ) {
		fehler("Anker für Eintrag {$a['seq']} ist älter als ein Anker für einen früheren Eintrag", "anchor for entry {$a['seq']} is older than an anchor for an earlier entry");
	}
	$letzteAnkerZeit = max($letzteAnkerZeit, $a['zeit']);
}
if ($herkunft !== []) {
	meldung('Anker von Nextcloud / Lizenz: ' . implode(', ', array_keys($herkunft)), 'anchors from Nextcloud / licence: ' . implode(', ', array_keys($herkunft)));
	if (count($herkunft) > 1) {
		warnung('Die Anker stammen von mehr als einer Nextcloud oder Lizenz.', 'the anchors come from more than one Nextcloud or licence.');
	}
}
if (!$gebrochen && $gueltig !== []) {
	$ai = 0;
	$ankerDavor = 0;
	for ($s = 1; $s <= $n; $s++) {
		while ($ai < count($gueltig) && $gueltig[$ai]['seq'] < $s) {
			$ankerDavor = max($ankerDavor, $gueltig[$ai]['zeit']);
			$ai++;
		}
		$z = $eintraege[$s]['zeit'];
		if ($ankerDavor > $z + TOLERANZ) {
			$rueckdatiert++;
			if ($ersterRueck === 0) {
				$ersterRueck = $s;
			}
		}
		if ($ai >= count($gueltig)) {
			continue;
		}
		$a = $gueltig[$ai];
		if ($z > $a['zeit'] + TOLERANZ) {
			$unmoeglich++;
		} elseif ($a['zeit'] > $z + ZEITNAH) {
			$spaet++;
			if ($ersterSpaet === 0) {
				$ersterSpaet = $s;
				$ankerZeitSpaet = $a['zeit'];
			}
		}
	}
	if ($unmoeglich > 0) {
		fehler("{$unmoeglich} Einträge sind jünger als der Anker, der sie decken soll", "{$unmoeglich} entries are newer than the anchor that is supposed to cover them");
	}
}

// Ergebnis in vier Stufen
if ($fehler > 0) {
	meldung("ERGEBNIS: {$fehler} Fehler", "RESULT: {$fehler} errors");
	exit(1);
}
meldung('In sich stimmig: Fassungen, Dokumente, Kette und Tabelle passen zusammen.', 'Internally consistent: versions, documents, chain and table match.');
$letzte = $n > 0 ? gmdate('Y-m-d H:i', $eintraege[$n]['zeit']) . ' UTC' : '-';
meldung("Das Paket endet bei Eintrag {$n} ({$letzte}). Spätere Einträge, auch Stornos, kann es nicht ausschließen; für einen neueren Stand ein frisches Paket verlangen.",
	"The export ends at entry {$n} ({$letzte}). It cannot rule out later entries, cancellations included; ask for a fresh export for a newer state.");
if ($verankertBis === 0) {
	meldung('ERGEBNIS: NICHT verankert. Ohne gültigen Zeitstempel beweist das Paket nicht, dass nichts nachträglich geändert oder neu geschrieben wurde.'
		. ($nurTest ? ' (nur Testanker)' : ''),
		'RESULT: NOT anchored. Without a valid timestamp the export does not prove that nothing was changed or rewritten later.'
		. ($nurTest ? ' (test anchors only)' : ''));
	exit(2);
}
if ($spaet === 0 && $rueckdatiert === 0 && $verankertBis >= $n) {
	meldung("ERGEBNIS: verankert, jeder Eintrag zeitnah (Stand spätestens {$verankertAm}).", "RESULT: anchored, every entry in time (state existed at the latest on {$verankertAm}).");
	exit(0);
}
meldung("ERGEBNIS: nur teilweise verankert. Verankert bis Eintrag {$verankertBis} (Stand spätestens {$verankertAm}).", "RESULT: anchored only partly. Anchored up to entry {$verankertBis} (state existed at the latest on {$verankertAm}).");
if ($spaet > 0) {
	$tage = (int)(ZEITNAH / 86400);
	meldung("{$spaet} Einträge wurden erst mehr als {$tage} Tage nach ihrer angegebenen Zeit verankert (zuerst Eintrag {$ersterSpaet}, Anker vom " . gmdate('Y-m-d', $ankerZeitSpaet) . '). Für sie belegt der Anker nur den späteren Stand, nicht die angegebene Zeit.',
		"{$spaet} entries were anchored more than {$tage} days after their stated time (first entry {$ersterSpaet}, anchor of " . gmdate('Y-m-d', $ankerZeitSpaet) . '). For them the anchor only proves the later state, not the stated time.');
}
if ($rueckdatiert > 0) {
	warnung("{$rueckdatiert} Einträge tragen eine Zeit vor einem Anker, der sie noch nicht enthielt (zuerst Eintrag {$ersterRueck}): rückdatiert oder die Uhr der Nextcloud wurde zurückgestellt",
		"{$rueckdatiert} entries carry a time before an anchor that did not contain them yet (first entry {$ersterRueck}): backdated, or the clock of the Nextcloud was set back");
}
if ($verankertBis < $n) {
	meldung('Einträge ' . ($verankertBis + 1) . " bis {$n} sind nicht durch einen Zeitstempel gedeckt.", 'Entries ' . ($verankertBis + 1) . " to {$n} are not covered by a timestamp.");
}
exit(3);
