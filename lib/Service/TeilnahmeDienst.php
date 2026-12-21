<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\Db\Zeile;

/**
 * Anzeigen und Bestätigen einer veröffentlichten Fassung – gemeinsam für Konten und die Teilnahme ohne Konto.
 * Geprüft wird immer auf dem Server: Fassung aktuell, Hash passt, „gelesen“ angekreuzt, Quiz bestanden.
 */
class TeilnahmeDienst {
	public function __construct(
		private InhaltDienst $inhalte,
		private BestaetigungDienst $bestaetigungen,
	) {
	}

	/**
	 * Aktuelle Fassung eines aktiven Inhalts.
	 *
	 * @return array{inhalt: array<string, mixed>, fassung: array{id: int, inhalt_id: int, version: int, daten: array, hash: string, veroeffentlicht: int}}
	 */
	public function aktuell(int $inhaltId): array {
		$z = $this->inhalte->zeile($inhaltId);
		$f = Zeile::str($z, 'status') === 'aktiv' ? $this->inhalte->fassung($inhaltId, Zeile::int($z, 'version')) : null;
		if ($f === null) {
			throw Fehler::nichtGefunden();
		}
		return ['inhalt' => $z, 'fassung' => $f];
	}

	/**
	 * Was Teilnehmende sehen: eine Sprache, Quiz ohne Lösungen. Der Hinweis eines Pakets („vor dem Veröffentlichen
	 * anpassen …“) richtet sich an Verwaltende und steht nur im Editor.
	 *
	 * @return array<string, mixed>
	 */
	public function ansicht(int $inhaltId, string $wunschSprache): array {
		['inhalt' => $z, 'fassung' => $f] = $this->aktuell($inhaltId);
		$d = Daten::pruefen($f['daten']);
		$verfuegbar = array_keys($d['sprachen']);
		$sprache = Daten::spracheWaehlen($verfuegbar, $wunschSprache, $d['standard']);
		return [
			'id' => $inhaltId,
			'version' => $f['version'],
			'hash' => $f['hash'],
			'veroeffentlicht' => $f['veroeffentlicht'],
			'sprache' => $sprache,
			'sprachen' => $verfuegbar,
			'inhalt' => Daten::ohneLoesung($d['sprachen'][$sprache]),
			'datei' => $d['datei'] === null ? null : ['name' => $d['datei']['name'], 'mime' => $d['datei']['mime'], 'groesse' => $d['datei']['groesse']],
			'paket' => $d['paket'] === null ? null : ['version' => $d['paket']['version'], 'stand' => $d['paket']['stand'], 'norm' => $d['paket']['norm']],
			'quiz_mindest' => $d['quiz_mindest'] ?? Zeile::int($z, 'quiz_mindest'),
		];
	}

	/**
	 * Bestätigung prüfen und eintragen.
	 *
	 * @param array{art: string, uid: ?string, name: string, zusatz: ?string, link_id: ?int} $wer
	 * @return array{bestanden: bool, falsch: list<int>, richtig: int, gesamt: int, eintrag: ?array{id: int, seq: int, zeit: int, kette: string}, titel: string, version: int}
	 */
	public function bestaetigen(int $inhaltId, int $version, string $hash, string $sprache, mixed $antworten, bool $gelesen, array $wer, ?string $marke = null): array {
		['inhalt' => $z, 'fassung' => $f] = $this->aktuell($inhaltId);
		if ($f['version'] !== $version || !hash_equals($f['hash'], $hash)) {
			// inzwischen neu veröffentlicht: neu laden lassen
			throw Fehler::konflikt('neue_fassung');
		}
		if (!$gelesen) {
			throw Fehler::ungueltig('gelesen');
		}
		$d = Daten::pruefen($f['daten']);
		if (!isset($d['sprachen'][$sprache])) {
			throw Fehler::ungueltig('sprache');
		}
		$quiz = $d['sprachen'][$sprache]['quiz'];
		$erg = Daten::auswerten($quiz, $antworten);
		$titel = $d['sprachen'][$sprache]['titel'];
		// Grenze aus der veröffentlichten Fassung (im Fassungs-Hash), nicht aus dem änderbaren Entwurf
		if (!Daten::bestanden($erg['richtig'], $erg['gesamt'], $d['quiz_mindest'] ?? Zeile::int($z, 'quiz_mindest'))) {
			return ['bestanden' => false, 'eintrag' => null, 'titel' => $titel, 'version' => $version] + $erg;
		}
		$eintrag = $this->bestaetigungen->eintragen([
			'inhalt_id' => $inhaltId,
			'version' => $version,
			'fassung_hash' => $f['hash'],
			'titel' => $titel,
			'sprache' => $sprache,
			'art' => $wer['art'],
			'uid' => $wer['uid'],
			'name' => $wer['name'],
			'zusatz' => $wer['zusatz'],
			'link_id' => $wer['link_id'],
			'quiz_richtig' => $erg['gesamt'] > 0 ? $erg['richtig'] : null,
			'quiz_gesamt' => $erg['gesamt'] > 0 ? $erg['gesamt'] : null,
		], $marke);
		return ['bestanden' => true, 'eintrag' => $eintrag, 'titel' => $titel, 'version' => $version] + $erg;
	}
}
