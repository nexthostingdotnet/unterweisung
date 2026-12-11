<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\Db\Zeile;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Bestätigungen als Hash-Kette. Jeder Eintrag enthält den Hash seines Vorgängers; wer einen alten Eintrag ändert oder
 * löscht, bricht die Kette ab dieser Stelle. Mit Plus „anker“ wird der Kopf der Kette täglich beim Lizenzserver mit
 * Zeitstempel signiert (AnkerDienst) – dann lässt sich auch ein vollständiges Neuschreiben der Kette erkennen.
 *
 *   kette = sha256("nh-unterweisung-kette-v1\n" + vorher + "\n" + JSON([seq, inhalt_id, version, fassung_hash, sprache,
 *            art, uid, name, zusatz, link_id, quiz_richtig, quiz_gesamt, zeit, bezug]))
 *   vorher des ersten Eintrags: 64 Nullen. Leere Felder: "" bzw. 0 (link_id, bezug) bzw. -1 (Quiz).
 *
 * Arten: „konto“, „link“ (ohne Konto) und „storno“. Ein Storno-Eintrag erklärt einen früheren Eintrag ohne Konto für
 * ungültig (bezug = dessen seq, uid/name = wer storniert hat, zusatz = Grund). Gelöscht wird nie etwas.
 */
class BestaetigungDienst {
	public const NULL_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

	public const ARTEN = ['konto', 'link', 'storno'];

	public function __construct(
		private IDBConnection $db,
		private ITimeFactory $zeit,
	) {
	}

	/** Name ohne Konto für Vergleiche: NFC (wenn intl da ist), klein geschrieben. */
	public static function nameNorm(string $name): string {
		if (class_exists(\Normalizer::class)) {
			$n = \Normalizer::normalize($name, \Normalizer::FORM_C);
			if (is_string($n)) {
				$name = $n;
			}
		}
		return mb_substr(mb_strtolower($name), 0, 128);
	}

	/**
	 * @param array{inhalt_id: int, version: int, fassung_hash: string, titel: string, sprache: string, art: string, uid: ?string, name: string, zusatz: ?string, link_id: ?int, quiz_richtig: ?int, quiz_gesamt: ?int, bezug?: ?int} $e
	 * @return array{id: int, seq: int, zeit: int, kette: string}
	 */
	public function eintragen(array $e, ?string $marke = null): array {
		for ($versuch = 0; $versuch < 8; $versuch++) {
			$kopf = $this->kopf();
			$seq = ($kopf['seq'] ?? 0) + 1;
			$vorher = $kopf['kette'] ?? self::NULL_HASH;
			$zeit = $this->zeit->getTime();
			$kette = self::ketteRechnen($vorher, $seq, $e, $zeit);
			try {
				$q = $this->db->getQueryBuilder();
				$q->insert('uw_bestaetigung')->values([
					'seq' => $q->createNamedParameter($seq, IQueryBuilder::PARAM_INT),
					'inhalt_id' => $q->createNamedParameter($e['inhalt_id'], IQueryBuilder::PARAM_INT),
					'version' => $q->createNamedParameter($e['version'], IQueryBuilder::PARAM_INT),
					'fassung_hash' => $q->createNamedParameter($e['fassung_hash']),
					'titel' => $q->createNamedParameter(mb_substr($e['titel'], 0, 200)),
					'sprache' => $q->createNamedParameter($e['sprache']),
					'art' => $q->createNamedParameter($e['art']),
					'uid' => $q->createNamedParameter($e['uid']),
					'name' => $q->createNamedParameter($e['name']),
					'zusatz' => $q->createNamedParameter($e['zusatz']),
					'link_id' => $q->createNamedParameter($e['link_id'], IQueryBuilder::PARAM_INT),
					'marke' => $q->createNamedParameter($marke),
					'bezug' => $q->createNamedParameter($e['bezug'] ?? null, IQueryBuilder::PARAM_INT),
					'name_norm' => $q->createNamedParameter($e['art'] === 'link' ? self::nameNorm($e['name']) : null),
					'quiz_richtig' => $q->createNamedParameter($e['quiz_richtig'], IQueryBuilder::PARAM_INT),
					'quiz_gesamt' => $q->createNamedParameter($e['quiz_gesamt'], IQueryBuilder::PARAM_INT),
					'zeit' => $q->createNamedParameter($zeit, IQueryBuilder::PARAM_INT),
					'vorher' => $q->createNamedParameter($vorher),
					'kette' => $q->createNamedParameter($kette),
				])->executeStatement();
				return ['id' => $q->getLastInsertId(), 'seq' => $seq, 'zeit' => $zeit, 'kette' => $kette];
			} catch (DbException $ex) {
				// gleichzeitige Bestätigung hat dieselbe seq belegt (auf Galera auch als Deadlock): neu lesen und anhängen
				if (!in_array($ex->getReason(), [DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION, DbException::REASON_DEADLOCK, DbException::REASON_LOCK_WAIT_TIMEOUT], true)) {
					throw $ex;
				}
				if ($marke !== null && $this->markeBenutzt($marke)) {
					throw Fehler::konflikt('doppelt');
				}
				$bezug = $e['bezug'] ?? null;
				if ($bezug !== null && $this->stornoVon($bezug) !== null) {
					throw Fehler::konflikt('schon_storniert');
				}
				usleep(random_int(5000, 50000));
			}
		}
		throw Fehler::konflikt('gleichzeitig');
	}

	public function markeBenutzt(string $marke): bool {
		$q = $this->db->getQueryBuilder();
		$q->select('id')->from('uw_bestaetigung')->where($q->expr()->eq('marke', $q->createNamedParameter($marke)))->setMaxResults(1);
		return Zeile::eine($q->executeQuery()) !== null;
	}

	/** Bestätigungen über einen Link seit einem Zeitpunkt (Drossel ohne IP; Stornos zählen nicht). */
	public function ueberLinkSeit(int $linkId, int $seit): int {
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*', 'n'))->from('uw_bestaetigung')
			->where($q->expr()->eq('link_id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('art', $q->createNamedParameter('link')))
			->andWhere($q->expr()->gt('zeit', $q->createNamedParameter($seit, IQueryBuilder::PARAM_INT)));
		return Zeile::int(Zeile::eine($q->executeQuery()) ?? [], 'n');
	}

	/** @param array{inhalt_id: int, version: int, fassung_hash: string, titel?: string, sprache: string, art: string, uid: ?string, name: string, zusatz: ?string, link_id: ?int, quiz_richtig: ?int, quiz_gesamt: ?int, bezug?: ?int} $e */
	public static function ketteRechnen(string $vorher, int $seq, array $e, int $zeit): string {
		$feld = [
			$seq, $e['inhalt_id'], $e['version'], $e['fassung_hash'], $e['sprache'], $e['art'], $e['uid'] ?? '', $e['name'],
			$e['zusatz'] ?? '', $e['link_id'] ?? 0, $e['quiz_richtig'] ?? -1, $e['quiz_gesamt'] ?? -1, $zeit, $e['bezug'] ?? 0,
		];
		return hash('sha256', "nh-unterweisung-kette-v1\n" . $vorher . "\n" . json_encode($feld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
	}

	/** @return array{seq: int, kette: string}|null letzter Eintrag der Kette */
	public function kopf(): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('seq', 'kette')->from('uw_bestaetigung')->orderBy('seq', 'DESC')->setMaxResults(1);
		$z = Zeile::eine($q->executeQuery());
		return $z === null ? null : ['seq' => Zeile::int($z, 'seq'), 'kette' => Zeile::str($z, 'kette')];
	}

	/** Kettenwert an einer Stelle (für die Prüfung der Anker-Belege) */
	public function ketteAn(int $seq): ?string {
		$q = $this->db->getQueryBuilder();
		$q->select('kette')->from('uw_bestaetigung')->where($q->expr()->eq('seq', $q->createNamedParameter($seq, IQueryBuilder::PARAM_INT)));
		$z = Zeile::eine($q->executeQuery());
		return $z === null ? null : Zeile::str($z, 'kette');
	}

	/**
	 * Ganze Kette nachrechnen (in Blöcken, auch bei vielen Einträgen speicherschonend).
	 *
	 * @return array{ok: bool, eintraege: int, fehler_seq: ?int, kopf: ?string}
	 */
	public function pruefen(): array {
		$vorher = self::NULL_HASH;
		$erwartet = 1;
		$n = 0;
		$letzte = 0;
		while (true) {
			$q = $this->db->getQueryBuilder();
			$q->select('*')->from('uw_bestaetigung')->where($q->expr()->gt('seq', $q->createNamedParameter($letzte, IQueryBuilder::PARAM_INT)))
				->orderBy('seq')->setMaxResults(1000);
			$zeilen = Zeile::alle($q->executeQuery());
			if ($zeilen === []) {
				break;
			}
			foreach ($zeilen as $z) {
				$seq = Zeile::int($z, 'seq');
				$e = self::ausZeile($z);
				if ($seq !== $erwartet || Zeile::str($z, 'vorher') !== $vorher || self::ketteRechnen($vorher, $seq, $e, Zeile::int($z, 'zeit')) !== Zeile::str($z, 'kette')) {
					return ['ok' => false, 'eintraege' => $n, 'fehler_seq' => $erwartet, 'kopf' => null];
				}
				$vorher = Zeile::str($z, 'kette');
				$erwartet++;
				$n++;
				$letzte = $seq;
			}
		}
		return ['ok' => true, 'eintraege' => $n, 'fehler_seq' => null, 'kopf' => $n === 0 ? null : $vorher];
	}

	/**
	 * @param array<string, mixed> $z
	 * @return array{inhalt_id: int, version: int, fassung_hash: string, sprache: string, art: string, uid: ?string, name: string, zusatz: ?string, link_id: ?int, quiz_richtig: ?int, quiz_gesamt: ?int, bezug: ?int}
	 */
	public static function ausZeile(array $z): array {
		return [
			'inhalt_id' => Zeile::int($z, 'inhalt_id'),
			'version' => Zeile::int($z, 'version'),
			'fassung_hash' => Zeile::str($z, 'fassung_hash'),
			'sprache' => Zeile::str($z, 'sprache'),
			'art' => Zeile::str($z, 'art'),
			'uid' => Zeile::strOderNull($z, 'uid'),
			'name' => Zeile::str($z, 'name'),
			'zusatz' => Zeile::strOderNull($z, 'zusatz'),
			'link_id' => Zeile::intOderNull($z, 'link_id'),
			'quiz_richtig' => Zeile::intOderNull($z, 'quiz_richtig'),
			'quiz_gesamt' => Zeile::intOderNull($z, 'quiz_gesamt'),
			'bezug' => Zeile::intOderNull($z, 'bezug'),
		];
	}

	/**
	 * Letzte Bestätigung je Konto für einen Inhalt.
	 *
	 * @return array<string, array{zeit: int, version: int, seq: int}>
	 */
	public function letzteJeKonto(int $inhaltId): array {
		$q = $this->db->getQueryBuilder();
		$q->select('uid', 'zeit', 'version', 'seq')->from('uw_bestaetigung')
			->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('art', $q->createNamedParameter('konto')))->orderBy('seq');
		$aus = [];
		foreach (Zeile::alle($q->executeQuery()) as $z) {
			$aus[Zeile::str($z, 'uid')] = ['zeit' => Zeile::int($z, 'zeit'), 'version' => Zeile::int($z, 'version'), 'seq' => Zeile::int($z, 'seq')];
		}
		return $aus;
	}

	/** @return array{zeit: int, version: int, seq: int, kette: string, quiz_richtig: ?int, quiz_gesamt: ?int}|null */
	public function letzteVon(int $inhaltId, string $uid): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('zeit', 'version', 'seq', 'kette', 'quiz_richtig', 'quiz_gesamt')->from('uw_bestaetigung')
			->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('uid', $q->createNamedParameter($uid)))
			->andWhere($q->expr()->eq('art', $q->createNamedParameter('konto')))->orderBy('seq', 'DESC')->setMaxResults(1);
		$z = Zeile::eine($q->executeQuery());
		return $z === null ? null : [
			'zeit' => Zeile::int($z, 'zeit'), 'version' => Zeile::int($z, 'version'), 'seq' => Zeile::int($z, 'seq'), 'kette' => Zeile::str($z, 'kette'),
			'quiz_richtig' => Zeile::intOderNull($z, 'quiz_richtig'), 'quiz_gesamt' => Zeile::intOderNull($z, 'quiz_gesamt'),
		];
	}

	/** Hat dieses Konto diese Fassung bestätigt? */
	public function hatBestaetigt(int $inhaltId, int $version, string $uid): bool {
		$q = $this->db->getQueryBuilder();
		$q->select('id')->from('uw_bestaetigung')
			->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('uid', $q->createNamedParameter($uid)))
			->andWhere($q->expr()->eq('art', $q->createNamedParameter('konto')))
			->andWhere($q->expr()->eq('version', $q->createNamedParameter($version, IQueryBuilder::PARAM_INT)))->setMaxResults(1);
		return Zeile::eine($q->executeQuery()) !== null;
	}

	/** @return array<string, mixed>|null Eintrag mit dieser seq */
	public function eintrag(int $seq): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_bestaetigung')->where($q->expr()->eq('seq', $q->createNamedParameter($seq, IQueryBuilder::PARAM_INT)));
		return Zeile::eine($q->executeQuery());
	}

	/** @return array<string, mixed>|null Storno-Eintrag zu einer seq */
	public function stornoVon(int $seq): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_bestaetigung')->where($q->expr()->eq('bezug', $q->createNamedParameter($seq, IQueryBuilder::PARAM_INT)));
		return Zeile::eine($q->executeQuery());
	}

	/**
	 * Eintrag ohne Konto stornieren (zum Beispiel erfundene Namen über einen weitergegebenen Link). Der Eintrag bleibt in
	 * der Kette, ein neuer Storno-Eintrag verweist auf ihn. Stornierte zählen nicht für Plätze, Link-Zähler und Übersicht.
	 *
	 * @return array{id: int, seq: int, zeit: int, kette: string, link_id: ?int}
	 */
	public function stornieren(int $seq, string $uid, string $name, string $grund): array {
		$z = $this->eintrag($seq);
		if ($z === null || Zeile::str($z, 'art') !== 'link') {
			throw Fehler::nichtGefunden();
		}
		if ($this->stornoVon($seq) !== null) {
			throw Fehler::konflikt('schon_storniert');
		}
		$e = self::ausZeile($z);
		$eintrag = $this->eintragen([
			'inhalt_id' => $e['inhalt_id'],
			'version' => $e['version'],
			'fassung_hash' => $e['fassung_hash'],
			'titel' => Zeile::str($z, 'titel'),
			'sprache' => $e['sprache'],
			'art' => 'storno',
			'uid' => $uid,
			'name' => $name,
			'zusatz' => $grund === '' ? null : $grund,
			'link_id' => $e['link_id'],
			'quiz_richtig' => null,
			'quiz_gesamt' => null,
			'bezug' => $seq,
		]);
		return $eintrag + ['link_id' => $e['link_id']];
	}

	/** Link eines Eintrags ohne Konto (für das Neuzählen nach einem Storno), sonst null. */
	public function linkVon(int $seq): ?int {
		$z = $this->eintrag($seq);
		return $z !== null && Zeile::str($z, 'art') === 'link' ? Zeile::intOderNull($z, 'link_id') : null;
	}

	/**
	 * Bestätigungen für Übersicht und Export, mit storno_seq (seq des Storno-Eintrags, der diesen Eintrag storniert,
	 * sonst null). „Storniert“ kommt damit aus der Kette selbst. $bisSeq: fester Stand (Export), auch für die Stornos.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function liste(?int $inhaltId = null, ?int $linkId = null, int $nachSeq = 0, int $grenze = 5000, ?string $art = null, bool $neuesteZuerst = false, ?int $bisSeq = null): array {
		$q = $this->db->getQueryBuilder();
		$an = $q->expr()->eq('s.bezug', 'b.seq');
		if ($bisSeq !== null) {
			$an = $q->expr()->andX($an, $q->expr()->lte('s.seq', $q->createNamedParameter($bisSeq, IQueryBuilder::PARAM_INT)));
		}
		$q->select('b.*')->selectAlias('s.seq', 'storno_seq')->from('uw_bestaetigung', 'b')->leftJoin('b', 'uw_bestaetigung', 's', $an)
			->where($q->expr()->gt('b.seq', $q->createNamedParameter($nachSeq, IQueryBuilder::PARAM_INT)));
		if ($bisSeq !== null) {
			$q->andWhere($q->expr()->lte('b.seq', $q->createNamedParameter($bisSeq, IQueryBuilder::PARAM_INT)));
		}
		if ($art !== null) {
			$q->andWhere($q->expr()->eq('b.art', $q->createNamedParameter($art)));
		}
		if ($inhaltId !== null) {
			$q->andWhere($q->expr()->eq('b.inhalt_id', $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT)));
		}
		if ($linkId !== null) {
			$q->andWhere($q->expr()->eq('b.link_id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)));
		}
		$q->orderBy('b.seq', $neuesteZuerst ? 'DESC' : 'ASC')->setMaxResults($grenze);
		return Zeile::alle($q->executeQuery());
	}

	/**
	 * Aktive Teilnehmende der letzten 12 Monate ohne Konto (je Link und Name, ohne stornierte), für die Plus-Stufe.
	 * Nur auf Seiten angemeldeter Verwaltender und im Hintergrund, nie auf der öffentlichen Seite.
	 */
	public function ohneKontoAktiv(): int {
		$q = $this->db->getQueryBuilder();
		$q->selectDistinct(['b.link_id', 'b.name_norm'])->from('uw_bestaetigung', 'b')->leftJoin('b', 'uw_bestaetigung', 's', $q->expr()->eq('s.bezug', 'b.seq'))
			->where($q->expr()->eq('b.art', $q->createNamedParameter('link')))
			->andWhere($q->expr()->isNull('s.id'))
			->andWhere($q->expr()->gt('b.zeit', $q->createNamedParameter($this->zeit->getTime() - 365 * 86400, IQueryBuilder::PARAM_INT)));
		$n = 0;
		$r = $q->executeQuery();
		while ($r->fetch() !== false) {
			$n++;
		}
		$r->closeCursor();
		return $n;
	}
}
