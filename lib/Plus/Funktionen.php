<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Plus;

use OCA\Unterweisung\Lizenz\FunktionenQuelle;
use OCA\Unterweisung\Service\StatusDienst;
use OCP\IL10N;

/**
 * Plus-Funktionen dieser App für das Lizenzpaket (Namen aus PLAN-0 3.8, Quelle der Wahrheit:
 * lizenz-server/config/lizenz.php). Diese Datei gehört der App – sie wird NICHT von lizenz-kopieren überschrieben.
 * Durchsetzung im App-Code: $this->lizenz->hat('<name>') serverseitig an jeder Plus-Aktion.
 *
 * @psalm-api
 */
class Funktionen implements FunktionenQuelle {
	public function __construct(
		private IL10N $l,
		private StatusDienst $status,
	) {
	}

	#[\Override]
	public function plusFunktionen(): array {
		return [
			'pakete' => $this->l->t('Maintained content packages with version, date and references, in 8 languages'),
			'anker' => $this->l->t('Signed record with external timestamp anchor'),
			'ohne_konto' => $this->l->t('Participation without an account by link or QR code'),
		];
	}

	#[\Override]
	public function plaetzeAusStufe(string $stufe): ?int {
		return match ($stufe) {
			'u1' => 50,
			'u2' => 250,
			'u3' => 0,
			'test' => 50,
			default => null,
		};
	}

	#[\Override]
	public function plaetzeBezeichnung(): ?string {
		return $this->l->t('active participants');
	}

	#[\Override]
	public function plaetzeGenutzt(): ?int {
		// Konten in zugewiesenen Gruppen + Personen ohne Konto der letzten 12 Monate. Wird nie an den Server gesendet.
		return $this->status->aktiveTeilnehmerGemerkt();
	}
}
