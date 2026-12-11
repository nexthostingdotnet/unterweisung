<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Diagnose;

use OCA\Unterweisung\Lizenz\Bereich;
use OCA\Unterweisung\Lizenz\DiagnoseQuelle;
use OCA\Unterweisung\Service\Konfig;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Beitrag dieser App zu Diagnosebericht und anonymer Nutzungsstatistik (Lizenzpaket). Diese Datei gehört der App.
 * Nur Zählwerte, Ja/Nein und feste Kürzel – nie Titel, Namen, Gruppen, Links oder Inhalte. Neue Schlüssel für
 * nutzung()/funktionenAktiv() muss der Lizenzserver kennen (lizenz-server/config/lizenz.php → statistik).
 *
 * @psalm-api
 */
class AppDiagnose implements DiagnoseQuelle {
	public function __construct(
		private IDBConnection $db,
		private Konfig $konfig,
		private ITimeFactory $zeit,
	) {
	}

	#[\Override]
	public function gesundheit(): array {
		return [
			'contents_active' => $this->zaehlen('uw_inhalt', 'status', 'aktiv'),
			'contents_draft' => $this->zaehlen('uw_inhalt', 'status', 'entwurf'),
			'contents_archived' => $this->zaehlen('uw_inhalt', 'status', 'archiv'),
			'contents_from_packages' => $this->zaehlen('uw_inhalt', 'art', 'paket'),
			'versions' => $this->zaehlen('uw_fassung'),
			'assignments' => $this->zaehlen('uw_zuweisung'),
			'confirmations' => Bereich::klein($this->zaehlen('uw_bestaetigung')),
			'confirmations_last_30_days' => Bereich::klein($this->seit('uw_bestaetigung', 'zeit', 30)),
			'links_active' => $this->zaehlen('uw_link', 'aktiv', 1),
			'anchors' => $this->zaehlen('uw_anker'),
			'anchor_on' => $this->konfig->ankerAn(),
			'reminders_on' => $this->konfig->erinnerungenAn(),
			'manager_groups' => count($this->konfig->verwalterGruppen()),
		];
	}

	#[\Override]
	public function nutzung(): array {
		return [
			'inhalte' => $this->zaehlen('uw_inhalt', 'status', 'aktiv'),
			'bestaetigungen_30_tage' => $this->seit('uw_bestaetigung', 'zeit', 30),
		];
	}

	#[\Override]
	public function nutzungGross(): array {
		return [];
	}

	#[\Override]
	public function funktionenAktiv(): array {
		return [
			'quiz' => $this->zaehlen('uw_bestaetigung') > 0 && $this->mitQuiz(),
			'wiederholung' => $this->wiederholung(),
			'pakete' => $this->zaehlen('uw_inhalt', 'art', 'paket') > 0,
			'ohne_konto' => $this->zaehlen('uw_link', 'aktiv', 1) > 0,
			'anker' => $this->konfig->ankerAn() && $this->zaehlen('uw_anker') > 0,
			'erinnerungen' => $this->konfig->erinnerungenAn(),
		];
	}

	#[\Override]
	public function erweiterungen(): array {
		return [];
	}

	#[\Override]
	public function streng(): bool {
		return false;
	}

	private function zaehlen(string $tabelle, ?string $spalte = null, int|string|null $wert = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from($tabelle);
		if ($spalte !== null) {
			$qb->where($qb->expr()->eq($spalte, is_int($wert)
				? $qb->createNamedParameter($wert, IQueryBuilder::PARAM_INT)
				: $qb->createNamedParameter((string)$wert)));
		}
		return $this->zahl($qb);
	}

	private function seit(string $tabelle, string $spalte, int $tage): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from($tabelle)
			->where($qb->expr()->gte($spalte, $qb->createNamedParameter($this->zeit->getTime() - $tage * 86400, IQueryBuilder::PARAM_INT)));
		return $this->zahl($qb);
	}

	private function mitQuiz(): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from('uw_bestaetigung')->where($qb->expr()->isNotNull('quiz_gesamt'));
		return $this->zahl($qb) > 0;
	}

	private function wiederholung(): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from('uw_inhalt')
			->where($qb->expr()->gt('wiederholung_monate', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('aktiv')));
		return $this->zahl($qb) > 0;
	}

	private function zahl(IQueryBuilder $qb): int {
		$r = $qb->executeQuery();
		/** @var mixed $w */
		$w = $r->fetchOne();
		$r->closeCursor();
		return is_numeric($w) ? (int)$w : 0;
	}
}
