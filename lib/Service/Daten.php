<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

/**
 * Aufbau und strenge Prüfung des Inhalts einer Unterweisung (Entwurf und veröffentlichte Fassung):
 *
 *   {standard: "de", sprachen: {de: {titel, einleitung, abschnitte: [{titel, text}], quiz: [{frage, antworten[], richtig[]}]}},
 *    datei: {name, mime, hash, groesse} | null, paket: {id, version, stand, norm[], hinweis} | null}
 *
 * Texte sind reiner Text (kein HTML). Die Oberfläche zeigt Absätze, Zeilen mit „- “ als Aufzählung. Alles, was nicht
 * passt, wird abgelehnt statt still gekürzt – so gilt eine Bestätigung genau dem gespeicherten Text.
 */
final class Daten {
	public const SPRACHE = '/^[a-z]{2}(_[A-Z]{2})?$/D';
	public const MAX_SPRACHEN = 12;
	public const MAX_ABSCHNITTE = 40;
	public const MAX_FRAGEN = 30;
	public const MAX_ANTWORTEN = 8;
	public const MAX_TEXT = 20000;
	public const MAX_EINLEITUNG = 4000;
	public const MAX_KURZ = 200;
	public const MAX_ANTWORT = 500;
	/** Dokumente, die die App ausliefert: nur Formate ohne aktive Inhalte im Browser */
	public const MIME = [
		'application/pdf' => 'pdf',
		'image/png' => 'png',
		'image/jpeg' => 'jpg',
		'application/vnd.oasis.opendocument.text' => 'odt',
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
	];
	public const MAX_DATEI = 25 * 1024 * 1024;

	/**
	 * Prüft und normalisiert. Wirft Fehler 400 mit einem Kürzel, das die Oberfläche übersetzt.
	 *
	 * @param mixed $d
	 * @return array{standard: string, sprachen: array<string, array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, richtig: list<int>}>}>, datei: array{name: string, mime: string, hash: string, groesse: int}|null, paket: array{id: string, version: string, stand: string, norm: list<string>, hinweis: string}|null, quiz_mindest?: int}
	 */
	public static function pruefen(mixed $d, bool $fuerVeroeffentlichung = false): array {
		if (!is_array($d) || !is_array($d['sprachen'] ?? null) || $d['sprachen'] === [] || count($d['sprachen']) > self::MAX_SPRACHEN) {
			throw Fehler::ungueltig('sprachen');
		}
		$sprachen = [];
		foreach ($d['sprachen'] as $code => $s) {
			if (!is_string($code) || preg_match(self::SPRACHE, $code) !== 1 || !is_array($s)) {
				throw Fehler::ungueltig('sprache');
			}
			$sprachen[$code] = self::sprache($s, $fuerVeroeffentlichung);
		}
		ksort($sprachen);
		$standard = is_string($d['standard'] ?? null) ? $d['standard'] : '';
		if (!isset($sprachen[$standard])) {
			$standard = (string)array_key_first($sprachen);
		}
		$datei = null;
		if (isset($d['datei']) && $d['datei'] !== null) {
			$f = $d['datei'];
			if (!is_array($f) || !is_string($f['name'] ?? null) || !is_string($f['mime'] ?? null) || !isset(self::MIME[$f['mime']])
				|| !is_string($f['hash'] ?? null) || preg_match('/^[0-9a-f]{64}$/D', $f['hash']) !== 1 || !is_int($f['groesse'] ?? null)) {
				throw Fehler::ungueltig('datei');
			}
			$datei = ['name' => self::kurz($f['name'], 'datei'), 'mime' => $f['mime'], 'hash' => $f['hash'], 'groesse' => $f['groesse']];
		}
		$paket = null;
		if (isset($d['paket']) && $d['paket'] !== null) {
			$p = $d['paket'];
			if (!is_array($p) || !is_string($p['id'] ?? null) || preg_match('/^[a-z0-9_-]{2,64}$/D', $p['id']) !== 1
				|| !is_string($p['version'] ?? null) || preg_match('/^\d{1,4}(\.\d{1,4}){0,2}$/D', $p['version']) !== 1
				|| !is_string($p['stand'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $p['stand']) !== 1 || !is_array($p['norm'] ?? null)) {
				throw Fehler::ungueltig('paket');
			}
			$norm = [];
			foreach ($p['norm'] as $n) {
				if (!is_string($n) || count($norm) >= 20) {
					throw Fehler::ungueltig('paket');
				}
				$norm[] = self::kurz($n, 'paket');
			}
			$hinweis = is_string($p['hinweis'] ?? null) ? self::text($p['hinweis'], self::MAX_EINLEITUNG, 'paket') : '';
			$paket = ['id' => $p['id'], 'version' => $p['version'], 'stand' => $p['stand'], 'norm' => $norm, 'hinweis' => $hinweis];
		}
		if ($fuerVeroeffentlichung) {
			foreach ($sprachen as $s) {
				if ($s['abschnitte'] === [] && $datei === null && trim($s['einleitung']) === '') {
					throw Fehler::ungueltig('leer');
				}
			}
		}
		$aus = ['standard' => $standard, 'sprachen' => $sprachen, 'datei' => $datei, 'paket' => $paket];
		// Bestehensgrenze des Quiz: steht nur in veröffentlichten Fassungen (und damit im Fassungs-Hash)
		if (array_key_exists('quiz_mindest', $d)) {
			if (!is_int($d['quiz_mindest']) || $d['quiz_mindest'] < 0 || $d['quiz_mindest'] > 100) {
				throw Fehler::ungueltig('einstellungen');
			}
			$aus['quiz_mindest'] = $d['quiz_mindest'];
		}
		return $aus;
	}

	/**
	 * Name einer Person ohne Konto: einzeilig, NFC, mindestens zwei echte Buchstaben. Füllzeichen, die leer aussehen
	 * (Hangul-Füller, Braille-Leerzeichen), private und nicht vergebene Zeichen werden abgelehnt.
	 */
	public static function name(string $t, string $kuerzel, int $max = 100): string {
		$t = self::kurz($t, $kuerzel, $max);
		if (class_exists(\Normalizer::class)) {
			$n = \Normalizer::normalize($t, \Normalizer::FORM_C);
			$t = is_string($n) ? $n : $t;
		}
		if (preg_match('/[\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}\p{Co}\p{Cn}\p{Cs}]/u', $t) === 1) {
			throw Fehler::ungueltig($kuerzel);
		}
		if (mb_strlen($t) < 2 || preg_match_all('/\p{L}/u', $t) < 2) {
			throw Fehler::ungueltig($kuerzel);
		}
		return $t;
	}

	/**
	 * @param array<array-key, mixed> $s
	 * @return array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, richtig: list<int>}>}
	 */
	private static function sprache(array $s, bool $streng): array {
		$titel = self::kurz(is_string($s['titel'] ?? null) ? $s['titel'] : '', 'titel');
		if ($titel === '') {
			throw Fehler::ungueltig('titel');
		}
		$einleitung = self::text(is_string($s['einleitung'] ?? null) ? $s['einleitung'] : '', self::MAX_EINLEITUNG, 'einleitung');
		$abschnitte = [];
		$roh = $s['abschnitte'] ?? [];
		if (!is_array($roh) || count($roh) > self::MAX_ABSCHNITTE) {
			throw Fehler::ungueltig('abschnitte');
		}
		foreach ($roh as $a) {
			if (!is_array($a)) {
				throw Fehler::ungueltig('abschnitte');
			}
			$abschnitte[] = [
				'titel' => self::kurz(is_string($a['titel'] ?? null) ? $a['titel'] : '', 'abschnitte'),
				'text' => self::text(is_string($a['text'] ?? null) ? $a['text'] : '', self::MAX_TEXT, 'abschnitte'),
			];
		}
		$quiz = [];
		$roh = $s['quiz'] ?? [];
		if (!is_array($roh) || count($roh) > self::MAX_FRAGEN) {
			throw Fehler::ungueltig('quiz');
		}
		foreach ($roh as $q) {
			if (!is_array($q) || !is_array($q['antworten'] ?? null) || !is_array($q['richtig'] ?? null)) {
				throw Fehler::ungueltig('quiz');
			}
			$frage = self::text(is_string($q['frage'] ?? null) ? $q['frage'] : '', self::MAX_ANTWORT, 'quiz');
			$antworten = [];
			foreach ($q['antworten'] as $a) {
				if (!is_string($a)) {
					throw Fehler::ungueltig('quiz');
				}
				$antworten[] = self::text($a, self::MAX_ANTWORT, 'quiz');
			}
			$richtig = [];
			foreach ($q['richtig'] as $r) {
				if (!is_int($r) || $r < 0 || $r >= count($antworten) || in_array($r, $richtig, true)) {
					throw Fehler::ungueltig('quiz');
				}
				$richtig[] = $r;
			}
			sort($richtig);
			if ($streng && ($frage === '' || count($antworten) < 2 || count($antworten) > self::MAX_ANTWORTEN || $richtig === [] || in_array('', $antworten, true))) {
				throw Fehler::ungueltig('quiz');
			}
			if (count($antworten) > self::MAX_ANTWORTEN) {
				throw Fehler::ungueltig('quiz');
			}
			$quiz[] = ['frage' => $frage, 'antworten' => $antworten, 'richtig' => $richtig];
		}
		return ['titel' => $titel, 'einleitung' => $einleitung, 'abschnitte' => $abschnitte, 'quiz' => $quiz];
	}

	/** Einzeiliger Text: Steuerzeichen weg, Leerraum zusammengezogen, höchstens MAX_KURZ Zeichen. */
	public static function kurz(string $t, string $kuerzel, int $max = self::MAX_KURZ): string {
		if (!mb_check_encoding($t, 'UTF-8')) {
			throw Fehler::ungueltig($kuerzel);
		}
		$t = trim((string)preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}\s]+/u', ' ', $t));
		if (mb_strlen($t) > $max) {
			throw Fehler::ungueltig($kuerzel);
		}
		return $t;
	}

	/** Mehrzeiliger Text: Zeilenumbrüche bleiben (\n), andere Steuerzeichen und Richtungszeichen weg. */
	public static function text(string $t, int $max, string $kuerzel): string {
		if (!mb_check_encoding($t, 'UTF-8')) {
			throw Fehler::ungueltig($kuerzel);
		}
		$t = str_replace(["\r\n", "\r"], "\n", $t);
		$t = (string)preg_replace('/[^\P{Cc}\n\t]|\p{Cf}|[\x{2028}\x{2029}]/u', '', $t);
		$t = trim($t);
		if (mb_strlen($t) > $max) {
			throw Fehler::ungueltig($kuerzel);
		}
		return $t;
	}

	/**
	 * Text in Absätze und Aufzählungen zerlegen (Zeilen, die mit „- “, „– “ oder „• “ beginnen), wie bloecke() in
	 * src/texte.ts. Für die öffentliche Seite (templates/oeffentlich/formular.php); Ausgabe dort nur als Text.
	 *
	 * @psalm-api
	 *
	 * @return list<array{art: 'absatz', text: string}|array{art: 'liste', punkte: non-empty-list<string>}>
	 */
	public static function bloecke(string $text): array {
		$aus = [];
		$absatz = [];
		$liste = [];
		foreach ([...explode("\n", $text), ''] as $zeile) {
			$istPunkt = preg_match('/^\s*[-–•]\s+(.*)$/u', $zeile, $m) === 1;
			if ($absatz !== [] && ($istPunkt || trim($zeile) === '')) {
				$aus[] = ['art' => 'absatz', 'text' => implode("\n", $absatz)];
				$absatz = [];
			}
			if ($liste !== [] && !$istPunkt) {
				$aus[] = ['art' => 'liste', 'punkte' => $liste];
				$liste = [];
			}
			if ($istPunkt) {
				$liste[] = $m[1];
			} elseif (trim($zeile) !== '') {
				$absatz[] = $zeile;
			}
		}
		return $aus;
	}

	/** JSON mit sortierten Schlüsseln (rekursiv): gleiche Daten ergeben dieselben Bytes und denselben Hash. */
	public static function kanonisch(mixed $d): string {
		return json_encode(self::sortiert($d), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
	}

	private static function sortiert(mixed $d): mixed {
		if (!is_array($d)) {
			return $d;
		}
		if (!array_is_list($d)) {
			ksort($d, SORT_STRING);
		}
		return array_map(self::sortiert(...), $d);
	}

	/**
	 * Inhalt einer Sprache ohne die richtigen Antworten (für Teilnehmende; geprüft wird auf dem Server).
	 *
	 * @param array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, richtig: list<int>}>} $s
	 * @return array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, mehrfach: bool}>}
	 */
	public static function ohneLoesung(array $s): array {
		$quiz = [];
		foreach ($s['quiz'] as $q) {
			$quiz[] = ['frage' => $q['frage'], 'antworten' => $q['antworten'], 'mehrfach' => count($q['richtig']) > 1];
		}
		return ['titel' => $s['titel'], 'einleitung' => $s['einleitung'], 'abschnitte' => $s['abschnitte'], 'quiz' => $quiz];
	}

	/**
	 * Wertet Antworten aus: eine Frage ist richtig, wenn genau die richtigen Antworten gewählt sind.
	 *
	 * @param list<array{frage: string, antworten: list<string>, richtig: list<int>}> $quiz
	 * @return array{richtig: int, gesamt: int, falsch: list<int>}
	 */
	public static function auswerten(array $quiz, mixed $antworten): array {
		$a = is_array($antworten) ? $antworten : [];
		$richtig = 0;
		$falsch = [];
		foreach ($quiz as $i => $q) {
			$gewaehlt = [];
			$roh = $a[$i] ?? ($a[(string)$i] ?? []);
			foreach (is_array($roh) ? $roh : [$roh] as $x) {
				if (is_numeric($x) && (int)$x >= 0 && (int)$x < count($q['antworten'])) {
					$gewaehlt[(int)$x] = true;
				}
			}
			$g = array_keys($gewaehlt);
			sort($g);
			if ($g === $q['richtig']) {
				$richtig++;
			} else {
				$falsch[] = $i;
			}
		}
		return ['richtig' => $richtig, 'gesamt' => count($quiz), 'falsch' => $falsch];
	}

	/** Bestanden, wenn mindestens $mindest Prozent richtig (ohne Quiz immer). */
	public static function bestanden(int $richtig, int $gesamt, int $mindest): bool {
		return $gesamt === 0 || $richtig * 100 >= $gesamt * max(0, min(100, $mindest));
	}

	/** Sprache wählen: gewünschte, dann ihre Grundsprache (de_DE → de), dann Englisch, dann die Standardsprache. */
	/** @param list<string> $verfuegbar */
	public static function spracheWaehlen(array $verfuegbar, string $wunsch, string $standard): string {
		$basis = explode('_', $wunsch)[0];
		foreach ([$wunsch, $basis] as $s) {
			if ($s !== '' && in_array($s, $verfuegbar, true)) {
				return $s;
			}
		}
		foreach ($verfuegbar as $s) {
			if ($basis !== '' && str_starts_with($s, $basis . '_')) {
				return $s;
			}
		}
		return in_array($standard, $verfuegbar, true) ? $standard : ($verfuegbar[0] ?? $standard);
	}
}
