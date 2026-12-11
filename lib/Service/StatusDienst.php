<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\Db\Zeile;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;

/**
 * Wer muss was bis wann bestätigen (Wiedervorlage). Fällig wird ein Inhalt
 *  - mit der Zuweisung (frühestens mit der Veröffentlichung),
 *  - mit jeder neuen Fassung (alle bestätigen erneut),
 *  - nach Ablauf der Wiederholung (z. B. 12 Monate nach der letzten Bestätigung).
 * Überfällig ist er „frist_tage“ nach dem Fälligwerden.
 */
class StatusDienst {
	/** Obergrenze für die Personenliste einer Übersicht (große Gruppen) */
	public const MAX_PERSONEN = 5000;

	public function __construct(
		private IDBConnection $db,
		private IGroupManager $gruppen,
		private InhaltDienst $inhalte,
		private BestaetigungDienst $bestaetigungen,
		private ITimeFactory $zeit,
		private ICacheFactory $cache,
	) {
	}

	/**
	 * Aktive Inhalte, die einer der Gruppen zugewiesen sind: Inhalt-ID => frühester Zuweisungszeitpunkt.
	 *
	 * @param list<string> $gruppen
	 * @return array<int, int>
	 */
	public function zugewiesen(array $gruppen): array {
		if ($gruppen === []) {
			return [];
		}
		$aus = [];
		foreach (array_chunk($gruppen, 500) as $teil) {
			$q = $this->db->getQueryBuilder();
			$q->select('z.inhalt_id', 'z.erstellt')->from('uw_zuweisung', 'z')
				->innerJoin('z', 'uw_inhalt', 'i', $q->expr()->eq('i.id', 'z.inhalt_id'))
				->where($q->expr()->in('z.gruppe', $q->createNamedParameter($teil, IQueryBuilder::PARAM_STR_ARRAY)))
				->andWhere($q->expr()->eq('i.status', $q->createNamedParameter('aktiv')));
			foreach (Zeile::alle($q->executeQuery()) as $z) {
				$id = Zeile::int($z, 'inhalt_id');
				$seit = Zeile::int($z, 'erstellt');
				$aus[$id] = isset($aus[$id]) ? min($aus[$id], $seit) : $seit;
			}
		}
		return $aus;
	}

	/**
	 * Status einer Person für einen Inhalt.
	 *
	 * @param array{zeit: int, version: int, seq: int, kette?: string, quiz_richtig?: ?int, quiz_gesamt?: ?int}|null $letzte
	 * @return array{status: string, faellig_ab: ?int, frist_bis: ?int, naechste: ?int, letzte: ?int, letzte_version: ?int}
	 */
	public function berechnen(int $version, int $veroeffentlicht, int $zugewiesenSeit, int $wiederholungMonate, int $fristTage, ?array $letzte): array {
		$jetzt = $this->zeit->getTime();
		$start = max($zugewiesenSeit, $veroeffentlicht);
		$naechste = null;
		if ($letzte !== null && $letzte['version'] === $version) {
			if ($wiederholungMonate === 0) {
				return ['status' => 'erledigt', 'faellig_ab' => null, 'frist_bis' => null, 'naechste' => null, 'letzte' => $letzte['zeit'], 'letzte_version' => $letzte['version']];
			}
			$naechste = self::monateSpaeter($letzte['zeit'], $wiederholungMonate);
			if ($jetzt < $naechste) {
				return ['status' => 'erledigt', 'faellig_ab' => null, 'frist_bis' => null, 'naechste' => $naechste, 'letzte' => $letzte['zeit'], 'letzte_version' => $letzte['version']];
			}
			$start = $naechste;
		}
		$frist = $start + $fristTage * 86400;
		return [
			'status' => $jetzt > $frist ? 'ueberfaellig' : 'offen',
			'faellig_ab' => $start,
			'frist_bis' => $frist,
			'naechste' => $naechste,
			'letzte' => $letzte['zeit'] ?? null,
			'letzte_version' => $letzte['version'] ?? null,
		];
	}

	public static function monateSpaeter(int $zeit, int $monate): int {
		$d = (new \DateTimeImmutable('@' . $zeit))->modify('+' . $monate . ' months');
		return $d === false ? $zeit + $monate * 30 * 86400 : $d->getTimestamp();
	}

	/**
	 * „Meine Unterweisungen“ einer Person.
	 *
	 * @param list<string> $gruppen
	 * @return list<array<string, mixed>>
	 */
	public function meine(string $uid, array $gruppen): array {
		$aus = [];
		foreach ($this->zugewiesen($gruppen) as $id => $seit) {
			$z = $this->inhalte->zeile($id);
			$version = Zeile::int($z, 'version');
			$f = $this->inhalte->fassung($id, $version);
			if ($f === null) {
				continue;
			}
			$s = $this->berechnen($version, $f['veroeffentlicht'], $seit, Zeile::int($z, 'wiederholung_monate'), Zeile::int($z, 'frist_tage'), $this->bestaetigungen->letzteVon($id, $uid));
			$aus[] = ['id' => $id, 'titel' => Zeile::str($z, 'titel'), 'version' => $version, 'wiederholung_monate' => Zeile::int($z, 'wiederholung_monate')] + $s;
		}
		usort($aus, static fn (array $a, array $b): int => [self::rang((string)$a['status']), (int)($a['frist_bis'] ?? PHP_INT_MAX)] <=> [self::rang((string)$b['status']), (int)($b['frist_bis'] ?? PHP_INT_MAX)]);
		return $aus;
	}

	/**
	 * Status einer Person für einen Inhalt, null wenn nicht (mehr) zugewiesen oder nicht aktiv.
	 *
	 * @param list<string> $gruppen
	 * @return array<string, mixed>|null
	 */
	public function von(int $inhaltId, string $uid, array $gruppen): ?array {
		$seit = $this->zugewiesen($gruppen)[$inhaltId] ?? null;
		if ($seit === null) {
			return null;
		}
		$z = $this->inhalte->zeile($inhaltId);
		$version = Zeile::int($z, 'version');
		$f = $this->inhalte->fassung($inhaltId, $version);
		if ($f === null) {
			return null;
		}
		return ['id' => $inhaltId, 'titel' => Zeile::str($z, 'titel')]
			+ $this->berechnen($version, $f['veroeffentlicht'], $seit, Zeile::int($z, 'wiederholung_monate'), Zeile::int($z, 'frist_tage'), $this->bestaetigungen->letzteVon($inhaltId, $uid));
	}

	private static function rang(string $status): int {
		return match ($status) {
			'ueberfaellig' => 0,
			'offen' => 1,
			default => 2,
		};
	}

	/**
	 * Darf die Person diese Fassung sehen und bestätigen? (zugewiesen über eine ihrer Gruppen, Inhalt aktiv)
	 *
	 * @param list<string> $gruppen
	 */
	public function istZugewiesen(int $inhaltId, array $gruppen): bool {
		return isset($this->zugewiesen($gruppen)[$inhaltId]);
	}

	/**
	 * Stand eines Inhalts: alle Personen aus den zugewiesenen Gruppen mit Status und letzter Bestätigung.
	 *
	 * @return array{personen: list<array<string, mixed>>, zaehler: array<string, int>, gekuerzt: bool}
	 */
	public function stand(int $id): array {
		$z = $this->inhalte->zeile($id);
		$version = Zeile::int($z, 'version');
		$f = $this->inhalte->fassung($id, $version);
		$personen = [];
		$gekuerzt = false;
		foreach ($this->inhalte->zuweisungenMitZeit($id) as $gid => $seit) {
			$g = $this->gruppen->get($gid);
			if ($g === null) {
				continue;
			}
			foreach ($g->getUsers() as $u) {
				$uid = $u->getUID();
				if (!isset($personen[$uid])) {
					if (count($personen) >= self::MAX_PERSONEN) {
						$gekuerzt = true;
						break 2;
					}
					$personen[$uid] = ['uid' => $uid, 'name' => $u->getDisplayName(), 'seit' => $seit, 'aktiv' => $u->isEnabled()];
				} else {
					$personen[$uid]['seit'] = min($personen[$uid]['seit'], $seit);
				}
			}
		}
		$letzte = $this->bestaetigungen->letzteJeKonto($id);
		$zaehler = ['erledigt' => 0, 'offen' => 0, 'ueberfaellig' => 0];
		$liste = [];
		foreach ($personen as $uid => $p) {
			if ($f === null || Zeile::str($z, 'status') !== 'aktiv') {
				$s = ['status' => 'inaktiv', 'faellig_ab' => null, 'frist_bis' => null, 'naechste' => null, 'letzte' => $letzte[$uid]['zeit'] ?? null, 'letzte_version' => $letzte[$uid]['version'] ?? null];
			} else {
				$s = $this->berechnen($version, $f['veroeffentlicht'], $p['seit'], Zeile::int($z, 'wiederholung_monate'), Zeile::int($z, 'frist_tage'), $letzte[$uid] ?? null);
				$zaehler[$s['status']]++;
			}
			unset($p['seit']);
			$liste[] = $p + $s;
		}
		usort($liste, static fn (array $a, array $b): int => strcasecmp((string)$a['name'], (string)$b['name']));
		return ['personen' => $liste, 'zaehler' => $zaehler, 'gekuerzt' => $gekuerzt];
	}

	/**
	 * Aktive Teilnehmende für die Plus-Stufe: Konten in Gruppen, denen aktive Inhalte zugewiesen sind, plus Personen
	 * ohne Konto mit einer Bestätigung in den letzten 12 Monaten. Wird nie gesendet.
	 */
	public function aktiveTeilnehmer(): int {
		$q = $this->db->getQueryBuilder();
		$q->selectDistinct('z.gruppe')->from('uw_zuweisung', 'z')
			->innerJoin('z', 'uw_inhalt', 'i', $q->expr()->eq('i.id', 'z.inhalt_id'))
			->where($q->expr()->eq('i.status', $q->createNamedParameter('aktiv')));
		$konten = [];
		foreach (Zeile::alle($q->executeQuery()) as $r) {
			$g = $this->gruppen->get(Zeile::str($r, 'gruppe'));
			foreach ($g === null ? [] : $g->getUsers() as $u) {
				if ($u->isEnabled()) {
					$konten[$u->getUID()] = true;
				}
			}
		}
		return count($konten) + $this->bestaetigungen->ohneKontoAktiv();
	}

	/** aktiveTeilnehmer() für 10 Minuten gemerkt (Zählen über alle Gruppenmitglieder ist teuer). */
	public function aktiveTeilnehmerGemerkt(): int {
		$c = $this->cache->createLocal('unterweisung');
		$w = $c->get('aktive');
		if (is_int($w)) {
			return $w;
		}
		$w = $this->aktiveTeilnehmer();
		$c->set('aktive', $w, 600);
		return $w;
	}
}
