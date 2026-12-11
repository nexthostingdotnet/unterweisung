<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Plus;

use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Lizenz\Inhalte;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\InhaltDienst;

/**
 * Gepflegte Inhaltspakete (Plus „pakete“): IT-Sicherheit, Phishing, Datenschutz, NIS2-Schulung der Geschäftsleitung.
 * Abgeholt, geprüft (Signatur, Bindung, Hash, Schema aus PaketQuelle) und gespeichert werden sie vom gemeinsamen
 * Lizenzpaket (Lizenz\Inhalte, SCHNITTSTELLE 3.15): im Lizenzjob höchstens einmal am Tag oder über „Jetzt
 * aktualisieren“ auf der Plus-Seite. Hier wird nur gelesen, was gültig gespeichert ist.
 *
 * Übernommen wird ein Paket als Entwurf: Die verwaltende Person sieht es durch, ergänzt es bei Bedarf und
 * veröffentlicht es selbst. Ein neuer Stand des Pakets ersetzt den Entwurf erst auf Knopfdruck. Bereits übernommene
 * Inhalte bleiben auch ohne Plus vollständig nutzbar.
 */
class PaketDienst {
	public function __construct(
		private Inhalte $lieferungen,
		private InhaltDienst $inhalte,
	) {
	}

	/**
	 * Alle Pakete mit Zustand; Titel und Zusammenfassung nur, wenn das Paket jetzt verwendet werden darf.
	 *
	 * @return array{pakete: list<array<string, mixed>>}
	 */
	public function katalog(): array {
		$pakete = [];
		foreach ($this->lieferungen->alleStaende() as $s) {
			$p = $this->lieferungen->aktuell($s['paket']) ?? [];
			$zf = is_array($p['zusammenfassung'] ?? null) ? $p['zusammenfassung'] : [];
			$titel = [];
			$zusammenfassung = [];
			foreach (is_array($p['sprachen'] ?? null) ? $p['sprachen'] : [] as $sprache => $t) {
				if (is_string($sprache) && is_array($t)) {
					$titel[$sprache] = is_string($t['titel'] ?? null) ? $t['titel'] : '';
					$z = is_string($zf[$sprache] ?? null) ? $zf[$sprache] : '';
					$zusammenfassung[$sprache] = mb_substr($z, 0, 400);
				}
			}
			$pakete[] = [
				'id' => $s['paket'],
				'zustand' => $s['zustand'],
				'version' => $s['version'],
				'stand' => $s['stand'],
				'pruefen_bis' => $s['pruefen_bis'],
				'letzter_abruf' => $s['letzter_abruf'],
				'norm' => is_array($p['norm'] ?? null) ? array_values(array_filter($p['norm'], 'is_string')) : [],
				'titel' => $titel,
				'zusammenfassung' => $zusammenfassung,
				'sprachen' => array_keys($titel),
			];
		}
		return ['pakete' => $pakete];
	}

	/** Paket als neuen Entwurf anlegen. */
	public function uebernehmen(string $paketId, string $standard, string $uid): int {
		$daten = $this->daten($paketId, $standard);
		$id = $this->inhalte->anlegen($daten['sprachen'][$daten['standard']]['titel'], $daten['standard'], $uid, $daten, 'paket', $paketId);
		$this->inhalte->speichern($id, ['daten' => $daten, 'wiederholung_monate' => 12, 'frist_tage' => 30, 'quiz_mindest' => 80], true);
		return $id;
	}

	/** Aktuellen Stand eines Pakets in den Entwurf eines bestehenden Inhalts holen (veröffentlicht wird von Hand). */
	public function aktualisieren(int $inhaltId): void {
		$z = $this->inhalte->zeile($inhaltId);
		$paketId = Zeile::strOderNull($z, 'paket_id');
		if ($paketId === null) {
			throw Fehler::ungueltig('kein_paket');
		}
		$alt = Zeile::json($z, 'daten');
		$this->inhalte->speichern($inhaltId, ['daten' => $this->daten($paketId, is_string($alt['standard'] ?? null) ? $alt['standard'] : 'en')], true);
	}

	/**
	 * @return array{standard: string, sprachen: array<string, array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, richtig: list<int>}>}>, datei: array{name: string, mime: string, hash: string, groesse: int}|null, paket: array{id: string, version: string, stand: string, norm: list<string>, hinweis: string}|null, quiz_mindest?: int}
	 */
	private function daten(string $paketId, string $standard): array {
		if (!isset($this->lieferungen->pakete()[$paketId])) {
			throw Fehler::nichtGefunden();
		}
		$p = $this->lieferungen->aktuell($paketId);
		$s = $this->lieferungen->stand($paketId);
		if ($p === null || !is_array($p['sprachen'] ?? null) || $s['version'] === null || $s['stand'] === null) {
			throw Fehler::konflikt('paket_fehlt');
		}
		$sprachen = array_map('strval', array_keys($p['sprachen']));
		$standard = Daten::spracheWaehlen($sprachen, $standard, 'en');
		$hinweis = is_array($p['hinweis'] ?? null) && is_string($p['hinweis'][$standard] ?? null) ? $p['hinweis'][$standard] : '';
		return Daten::pruefen([
			'standard' => $standard,
			'sprachen' => $p['sprachen'],
			'paket' => ['id' => $paketId, 'version' => (string)$s['version'], 'stand' => $s['stand'], 'norm' => is_array($p['norm'] ?? null) ? $p['norm'] : [], 'hinweis' => $hinweis],
		], true);
	}
}
