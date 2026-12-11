<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Plus;

use OCA\Unterweisung\Lizenz\InhaltQuelle;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;

/**
 * Die Inhaltspakete dieser App (wie lizenz-server/src/config/lizenz.php → apps.unterweisung.inhalte) und ihre strenge
 * Schemaprüfung. Ein Paket ist ein Objekt {norm: [..], hinweis: {sprache: text}, zusammenfassung: {sprache: text},
 * sprachen: {sprache: {titel, einleitung, abschnitte[{titel, text}], quiz[{frage, antworten[], richtig[]}]}}}.
 */
class PaketQuelle implements InhaltQuelle {
	public const PAKETE = [
		'it_sicherheit' => 'pakete',
		'phishing' => 'pakete',
		'datenschutz' => 'pakete',
		'nis2_leitung' => 'pakete',
	];

	public function inhaltPakete(): array {
		return self::PAKETE;
	}

	public function inhaltPruefen(string $paket, array $inhalt): bool {
		if (!isset(self::PAKETE[$paket]) || array_diff(array_keys($inhalt), ['norm', 'hinweis', 'zusammenfassung', 'sprachen']) !== []
			|| !is_array($inhalt['sprachen'] ?? null)) {
			return false;
		}
		foreach (['hinweis', 'zusammenfassung'] as $feld) {
			$m = $inhalt[$feld] ?? [];
			if (!is_array($m)) {
				return false;
			}
			foreach ($m as $sprache => $text) {
				if (!is_string($sprache) || preg_match(Daten::SPRACHE, $sprache) !== 1 || !is_string($text) || mb_strlen($text) > Daten::MAX_EINLEITUNG) {
					return false;
				}
			}
		}
		try {
			Daten::pruefen([
				'sprachen' => $inhalt['sprachen'],
				'paket' => ['id' => $paket, 'version' => '1', 'stand' => '2026-01-01', 'norm' => $inhalt['norm'] ?? [], 'hinweis' => ''],
			], true);
		} catch (Fehler) {
			return false;
		}
		return true;
	}
}
