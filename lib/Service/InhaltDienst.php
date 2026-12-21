<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\Db\Zeile;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\IAppData;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Files\Storage\ISharedStorage;
use OCP\IDBConnection;
use OCP\IGroupManager;

/**
 * Inhalte (Entwurf) und ihre veröffentlichten Fassungen. Eine Fassung ist unveränderlich: Text, Quiz und Dokument
 * werden beim Veröffentlichen als Schnappschuss gespeichert, Dokumente als Kopie im App-Speicher (Name = SHA-256).
 * Bestätigungen verweisen auf Fassung und Hash, damit später belegbar ist, was genau bestätigt wurde.
 */
class InhaltDienst {
	public const STATUS = ['entwurf', 'aktiv', 'archiv'];
	public const ARTEN = ['seite', 'dokument', 'paket'];
	public const WIEDERHOLUNG = [0, 3, 6, 12, 24, 36];

	public function __construct(
		private IDBConnection $db,
		private IAppData $appData,
		private IRootFolder $root,
		private IGroupManager $gruppen,
		private ITimeFactory $zeit,
	) {
	}

	/** @return list<array<string, mixed>> */
	public function liste(): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_inhalt')->orderBy('status')->addOrderBy('titel');
		$aus = [];
		foreach (Zeile::alle($q->executeQuery()) as $z) {
			$aus[] = $this->kurz($z);
		}
		return $aus;
	}

	/**
	 * @param array<string, mixed> $z
	 * @return array<string, mixed>
	 */
	public function kurz(array $z): array {
		$d = Zeile::json($z, 'daten');
		$paket = is_array($d['paket'] ?? null) ? $d['paket'] : null;
		return [
			'id' => Zeile::int($z, 'id'),
			'titel' => Zeile::str($z, 'titel'),
			'art' => Zeile::str($z, 'art'),
			'status' => Zeile::str($z, 'status'),
			'version' => Zeile::int($z, 'version'),
			'wiederholung_monate' => Zeile::int($z, 'wiederholung_monate'),
			'frist_tage' => Zeile::int($z, 'frist_tage'),
			'quiz_mindest' => Zeile::int($z, 'quiz_mindest'),
			'sprachen' => is_array($d['sprachen'] ?? null) ? array_keys($d['sprachen']) : [],
			'paket' => $paket === null ? null : ['id' => $paket['id'] ?? '', 'version' => $paket['version'] ?? '', 'stand' => $paket['stand'] ?? ''],
			'geaendert' => Zeile::int($z, 'geaendert'),
		];
	}

	/** @return array<string, mixed> Zeile oder 404 */
	public function zeile(int $id): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_inhalt')->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$z = Zeile::eine($q->executeQuery());
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/** @return array<string, mixed> Inhalt mit Entwurf, Zuweisungen und Angabe, ob der Entwurf von der Fassung abweicht */
	public function voll(int $id): array {
		$z = $this->zeile($id);
		$entwurf = Zeile::json($z, 'daten');
		$fassung = $this->fassung($id, Zeile::int($z, 'version'));
		return $this->kurz($z) + [
			'daten' => $entwurf,
			'gruppen' => $gruppen = $this->zuweisungen($id),
			'gruppen_namen' => $this->gruppenNamen($gruppen),
			'geaendert_seit_fassung' => $fassung === null || Daten::kanonisch($fassung['daten']) !== Daten::kanonisch(self::fassungsInhalt($entwurf, Zeile::int($z, 'quiz_mindest'))),
			'veroeffentlicht' => $fassung === null ? null : $fassung['veroeffentlicht'],
		];
	}

	/**
	 * Inhalt, so wie er in einer Fassung gespeichert wird (mit Bestehensgrenze des Quiz). Veröffentlichen und der
	 * Vergleich „Entwurf weicht von der Fassung ab“ verwenden dieselbe Form, sonst gilt ein frisch veröffentlichter
	 * Entwurf sofort als geändert.
	 *
	 * @param array<array-key, mixed> $entwurf
	 * @return array{standard: string, sprachen: array<string, array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, richtig: list<int>}>}>, datei: array{name: string, mime: string, hash: string, groesse: int}|null, paket: array{id: string, version: string, stand: string, norm: list<string>, hinweis: string}|null, quiz_mindest?: int}
	 */
	public static function fassungsInhalt(array $entwurf, int $quizMindest, bool $streng = false): array {
		return Daten::pruefen(['quiz_mindest' => $quizMindest] + $entwurf, $streng);
	}

	public function anlegen(string $titel, string $sprache, string $uid, ?array $daten = null, string $art = 'seite', ?string $paketId = null): int {
		$titel = Daten::kurz($titel, 'titel');
		if ($titel === '' || preg_match(Daten::SPRACHE, $sprache) !== 1 || !in_array($art, self::ARTEN, true)) {
			throw Fehler::ungueltig('titel');
		}
		$daten = Daten::pruefen($daten ?? [
			'standard' => $sprache,
			'sprachen' => [$sprache => ['titel' => $titel, 'einleitung' => '', 'abschnitte' => [], 'quiz' => []]],
		]);
		$jetzt = $this->zeit->getTime();
		$q = $this->db->getQueryBuilder();
		$q->insert('uw_inhalt')->values([
			'titel' => $q->createNamedParameter($titel),
			'art' => $q->createNamedParameter($art),
			'status' => $q->createNamedParameter('entwurf'),
			'version' => $q->createNamedParameter(0, IQueryBuilder::PARAM_INT),
			'daten' => $q->createNamedParameter(Daten::kanonisch($daten)),
			'paket_id' => $q->createNamedParameter($paketId),
			'erstellt_von' => $q->createNamedParameter($uid),
			'erstellt' => $q->createNamedParameter($jetzt, IQueryBuilder::PARAM_INT),
			'geaendert' => $q->createNamedParameter($jetzt, IQueryBuilder::PARAM_INT),
		])->executeStatement();
		return $q->getLastInsertId();
	}

	/**
	 * Entwurf und Einstellungen speichern. Ein veröffentlichter Inhalt bleibt sichtbar, bis der Entwurf als neue
	 * Fassung veröffentlicht wird.
	 *
	 * @param array<array-key, mixed> $e
	 */
	public function speichern(int $id, array $e, bool $paketVomServer = false): void {
		$z = $this->zeile($id);
		if (Zeile::str($z, 'status') === 'archiv') {
			throw Fehler::konflikt('archiviert');
		}
		$alt = Zeile::json($z, 'daten');
		$daten = Daten::pruefen($e['daten'] ?? null);
		// Paket-Angaben und Dokument kommen nur über eigene Wege (Paket vom Server, Dokument wählen), nie aus der Oberfläche
		if (!$paketVomServer) {
			$daten['paket'] = isset($alt['paket']) && is_array($alt['paket']) ? Daten::pruefen(['sprachen' => ['en' => ['titel' => 'x']], 'paket' => $alt['paket']])['paket'] : null;
		}
		$daten['datei'] = isset($alt['datei']) && is_array($alt['datei']) && ($e['datei_behalten'] ?? true) !== false
			? Daten::pruefen(['sprachen' => ['en' => ['titel' => 'x']], 'datei' => $alt['datei']])['datei'] : null;
		$wdh = is_int($e['wiederholung_monate'] ?? null) ? $e['wiederholung_monate'] : Zeile::int($z, 'wiederholung_monate');
		$frist = is_int($e['frist_tage'] ?? null) ? $e['frist_tage'] : Zeile::int($z, 'frist_tage');
		$mindest = is_int($e['quiz_mindest'] ?? null) ? $e['quiz_mindest'] : Zeile::int($z, 'quiz_mindest');
		if (!in_array($wdh, self::WIEDERHOLUNG, true) || $frist < 1 || $frist > 365 || $mindest < 0 || $mindest > 100) {
			throw Fehler::ungueltig('einstellungen');
		}
		$q = $this->db->getQueryBuilder();
		$q->update('uw_inhalt')
			->set('titel', $q->createNamedParameter($daten['sprachen'][$daten['standard']]['titel']))
			->set('daten', $q->createNamedParameter(Daten::kanonisch($daten)))
			->set('wiederholung_monate', $q->createNamedParameter($wdh, IQueryBuilder::PARAM_INT))
			->set('frist_tage', $q->createNamedParameter($frist, IQueryBuilder::PARAM_INT))
			->set('quiz_mindest', $q->createNamedParameter($mindest, IQueryBuilder::PARAM_INT))
			->set('geaendert', $q->createNamedParameter($this->zeit->getTime(), IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/** Entwurf als neue Fassung veröffentlichen. Neue Fassung = alle Zugewiesenen müssen erneut bestätigen. */
	public function veroeffentlichen(int $id, string $uid): int {
		$z = $this->zeile($id);
		if (Zeile::str($z, 'status') === 'archiv') {
			throw Fehler::konflikt('archiviert');
		}
		$daten = self::fassungsInhalt(Zeile::json($z, 'daten'), Zeile::int($z, 'quiz_mindest'), true);
		$version = Zeile::int($z, 'version');
		$alt = $this->fassung($id, $version);
		if ($alt !== null && Daten::kanonisch($alt['daten']) === Daten::kanonisch($daten)) {
			throw Fehler::konflikt('unveraendert');
		}
		if ($daten['datei'] !== null) {
			$this->dateiOrdner()->getFile($daten['datei']['hash']); // muss vorhanden sein (sonst NotFoundException → 404)
		}
		$neu = $version + 1;
		$jetzt = $this->zeit->getTime();
		$hash = self::fassungHash($id, $neu, $daten);
		$this->db->beginTransaction();
		try {
			$q = $this->db->getQueryBuilder();
			$q->insert('uw_fassung')->values([
				'inhalt_id' => $q->createNamedParameter($id, IQueryBuilder::PARAM_INT),
				'version' => $q->createNamedParameter($neu, IQueryBuilder::PARAM_INT),
				'daten' => $q->createNamedParameter(Daten::kanonisch($daten)),
				'hash' => $q->createNamedParameter($hash),
				'datei_name' => $q->createNamedParameter($daten['datei']['name'] ?? null),
				'datei_mime' => $q->createNamedParameter($daten['datei']['mime'] ?? null),
				'datei_hash' => $q->createNamedParameter($daten['datei']['hash'] ?? null),
				'datei_groesse' => $q->createNamedParameter($daten['datei']['groesse'] ?? null, IQueryBuilder::PARAM_INT),
				'paket_version' => $q->createNamedParameter($daten['paket']['version'] ?? null),
				'veroeffentlicht' => $q->createNamedParameter($jetzt, IQueryBuilder::PARAM_INT),
				'veroeffentlicht_von' => $q->createNamedParameter($uid),
			])->executeStatement();
			$q = $this->db->getQueryBuilder();
			$q->update('uw_inhalt')
				->set('version', $q->createNamedParameter($neu, IQueryBuilder::PARAM_INT))
				->set('status', $q->createNamedParameter('aktiv'))
				->set('geaendert', $q->createNamedParameter($jetzt, IQueryBuilder::PARAM_INT))
				->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
				->andWhere($q->expr()->eq('version', $q->createNamedParameter($version, IQueryBuilder::PARAM_INT)));
			if ($q->executeStatement() !== 1) {
				throw Fehler::konflikt('gleichzeitig');
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		return $neu;
	}

	/** Hash einer Fassung: bindet Inhalt-Nummer, Version und den kanonischen Inhalt (inkl. Dokument-Hash). */
	public static function fassungHash(int $id, int $version, array $daten): string {
		return hash('sha256', "nh-unterweisung-fassung-v1\n" . $id . "\n" . $version . "\n" . Daten::kanonisch($daten));
	}

	public function statusSetzen(int $id, string $status): void {
		$z = $this->zeile($id);
		// ein nie veröffentlichter Entwurf lässt sich nicht archivieren: er käme nie wieder zurück
		if (!in_array($status, ['aktiv', 'archiv'], true) || Zeile::int($z, 'version') === 0) {
			throw Fehler::ungueltig('status');
		}
		$q = $this->db->getQueryBuilder();
		$q->update('uw_inhalt')->set('status', $q->createNamedParameter($status))
			->set('geaendert', $q->createNamedParameter($this->zeit->getTime(), IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** Nur Inhalte ohne Bestätigung lassen sich löschen; sonst archivieren (der Nachweis bleibt). */
	public function loeschen(int $id): void {
		$this->zeile($id);
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*', 'n'))->from('uw_bestaetigung')->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		if (Zeile::int(Zeile::eine($q->executeQuery()) ?? [], 'n') > 0) {
			throw Fehler::konflikt('hat_bestaetigungen');
		}
		foreach (['uw_fassung', 'uw_zuweisung', 'uw_link', 'uw_erinnerung'] as $tabelle) {
			$q = $this->db->getQueryBuilder();
			$q->delete($tabelle)->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
		}
		$q = $this->db->getQueryBuilder();
		$q->delete('uw_inhalt')->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
		$this->dateienAufraeumen();
	}

	/**
	 * @return array{id: int, inhalt_id: int, version: int, daten: array, hash: string, veroeffentlicht: int}|null
	 */
	public function fassung(int $id, int $version): ?array {
		if ($version < 1) {
			return null;
		}
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_fassung')
			->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('version', $q->createNamedParameter($version, IQueryBuilder::PARAM_INT)));
		$z = Zeile::eine($q->executeQuery());
		if ($z === null) {
			return null;
		}
		return [
			'id' => Zeile::int($z, 'id'),
			'inhalt_id' => $id,
			'version' => $version,
			'daten' => Zeile::json($z, 'daten'),
			'hash' => Zeile::str($z, 'hash'),
			'veroeffentlicht' => Zeile::int($z, 'veroeffentlicht'),
		];
	}

	/** @return list<string> */
	public function zuweisungen(int $id): array {
		$q = $this->db->getQueryBuilder();
		$q->select('gruppe')->from('uw_zuweisung')->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->orderBy('gruppe');
		return array_map(static fn (array $z): string => Zeile::str($z, 'gruppe'), Zeile::alle($q->executeQuery()));
	}

	/** @return array<string, int> Gruppe => seit (Unix-Zeit) */
	public function zuweisungenMitZeit(int $id): array {
		$q = $this->db->getQueryBuilder();
		$q->select('gruppe', 'erstellt')->from('uw_zuweisung')->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$aus = [];
		foreach (Zeile::alle($q->executeQuery()) as $z) {
			$aus[Zeile::str($z, 'gruppe')] = Zeile::int($z, 'erstellt');
		}
		return $aus;
	}

	/**
	 * Anzeigenamen zu Gruppen-IDs (bei LDAP ist die ID oft nicht lesbar). Gelöschte Gruppen behalten ihre ID.
	 *
	 * @param list<string> $ids
	 * @return array<string, string>
	 */
	public function gruppenNamen(array $ids): array {
		$aus = [];
		foreach ($ids as $id) {
			$aus[$id] = $this->gruppen->get($id)?->getDisplayName() ?? $id;
		}
		return $aus;
	}

	/**
	 * Zuweisungen ersetzen. Inzwischen gelöschte Gruppen, die noch zugewiesen waren, fallen dabei still weg, sonst
	 * ließe sich die Zuweisung nie wieder speichern.
	 *
	 * @param list<mixed> $gruppen
	 */
	public function zuweisungenSetzen(int $id, array $gruppen): void {
		$this->zeile($id);
		$alt = array_fill_keys($this->zuweisungen($id), true);
		$neu = [];
		foreach ($gruppen as $g) {
			if (!is_string($g) || $g === '' || strlen($g) > 64) {
				throw Fehler::ungueltig('gruppe');
			}
			if (!$this->gruppen->groupExists($g)) {
				if (isset($alt[$g])) {
					continue;
				}
				throw Fehler::ungueltig('gruppe');
			}
			$neu[$g] = true;
		}
		if (count($neu) > 200) {
			throw Fehler::ungueltig('gruppe');
		}
		$jetzt = $this->zeit->getTime();
		foreach (array_keys($neu) as $g) {
			if (!isset($alt[$g])) {
				$q = $this->db->getQueryBuilder();
				$q->insert('uw_zuweisung')->values([
					'inhalt_id' => $q->createNamedParameter($id, IQueryBuilder::PARAM_INT),
					'gruppe' => $q->createNamedParameter($g),
					'erstellt' => $q->createNamedParameter($jetzt, IQueryBuilder::PARAM_INT),
				])->executeStatement();
			}
		}
		foreach (array_keys($alt) as $g) {
			if (!isset($neu[$g])) {
				$q = $this->db->getQueryBuilder();
				$q->delete('uw_zuweisung')
					->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
					->andWhere($q->expr()->eq('gruppe', $q->createNamedParameter($g)))->executeStatement();
			}
		}
	}

	/**
	 * Dokument aus den eigenen Dateien der verwaltenden Person übernehmen (Kopie im App-Speicher, Name = SHA-256).
	 * Nur PDF, PNG, JPEG, ODT, DOCX – Formate, die im Browser keinen Code ausführen.
	 */
	public function dateiUebernehmen(int $id, string $uid, int $dateiId): void {
		$z = $this->zeile($id);
		$knoten = $this->root->getUserFolder($uid)->getFirstNodeById($dateiId);
		if (!$knoten instanceof File || !$knoten->isReadable()) {
			throw Fehler::nichtGefunden();
		}
		// Freigaben „nur ansehen“ (ohne Herunterladen) nicht weitergeben: die Kopie ginge an alle Zugewiesenen und über Links
		$speicher = $knoten->getStorage();
		if ($speicher->instanceOfStorage(ISharedStorage::class)) {
			// unter Hüllen (z. B. Verschlüsselung) liegt die Freigabe tiefer; nicht ermittelbar = nicht übernehmen
			$freigabe = $speicher instanceof ISharedStorage ? $speicher
				: (method_exists($speicher, 'getInstanceOfStorage') ? $speicher->getInstanceOfStorage(ISharedStorage::class) : null);
			if (!$freigabe instanceof ISharedStorage || $freigabe->getShare()->getAttributes()?->getAttribute('permissions', 'download') === false) {
				throw Fehler::verboten('datei_download');
			}
		}
		$mime = $knoten->getMimetype();
		if (!isset(Daten::MIME[$mime])) {
			throw Fehler::ungueltig('datei_typ');
		}
		if ($knoten->getSize() > Daten::MAX_DATEI) {
			throw Fehler::ungueltig('datei_gross');
		}
		$inhalt = $knoten->getContent();
		if (strlen($inhalt) > Daten::MAX_DATEI || !self::signaturPasst($mime, $inhalt)) {
			throw Fehler::ungueltig('datei_typ');
		}
		$hash = hash('sha256', $inhalt);
		$ordner = $this->dateiOrdner();
		if (!$ordner->fileExists($hash)) {
			$ordner->newFile($hash, $inhalt);
		}
		$daten = Zeile::json($z, 'daten');
		$daten['datei'] = ['name' => Daten::kurz($knoten->getName(), 'datei'), 'mime' => $mime, 'hash' => $hash, 'groesse' => strlen($inhalt)];
		$daten = Daten::pruefen($daten);
		$q = $this->db->getQueryBuilder();
		$q->update('uw_inhalt')->set('daten', $q->createNamedParameter(Daten::kanonisch($daten)))
			->set('geaendert', $q->createNamedParameter($this->zeit->getTime(), IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** Die ersten Bytes müssen zum Typ passen (kein HTML, das sich als PDF ausgibt). */
	public static function signaturPasst(string $mime, string $inhalt): bool {
		return match ($mime) {
			'application/pdf' => str_starts_with($inhalt, '%PDF-'),
			'image/png' => str_starts_with($inhalt, "\x89PNG\r\n\x1a\n"),
			'image/jpeg' => str_starts_with($inhalt, "\xFF\xD8\xFF"),
			'application/vnd.oasis.opendocument.text', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => str_starts_with($inhalt, "PK\x03\x04"),
			default => false,
		};
	}

	public function datei(string $hash): ISimpleFile {
		if (preg_match('/^[0-9a-f]{64}$/D', $hash) !== 1) {
			throw Fehler::nichtGefunden();
		}
		try {
			return $this->dateiOrdner()->getFile($hash);
		} catch (NotFoundException) {
			throw Fehler::nichtGefunden();
		}
	}

	private function dateiOrdner(): ISimpleFolder {
		try {
			return $this->appData->getFolder('dokumente');
		} catch (NotFoundException) {
			return $this->appData->newFolder('dokumente');
		}
	}

	/** Dokumente löschen, auf die weder ein Entwurf noch eine Fassung verweist. */
	public function dateienAufraeumen(): void {
		$benutzt = [];
		$q = $this->db->getQueryBuilder();
		$q->select('datei_hash')->from('uw_fassung')->where($q->expr()->isNotNull('datei_hash'));
		foreach (Zeile::alle($q->executeQuery()) as $z) {
			$benutzt[Zeile::str($z, 'datei_hash')] = true;
		}
		$q = $this->db->getQueryBuilder();
		$q->select('daten')->from('uw_inhalt');
		foreach (Zeile::alle($q->executeQuery()) as $z) {
			$d = Zeile::json($z, 'daten');
			if (is_array($d['datei'] ?? null) && is_string($d['datei']['hash'] ?? null)) {
				$benutzt[$d['datei']['hash']] = true;
			}
		}
		$grenze = $this->zeit->getTime() - 3600;
		foreach ($this->dateiOrdner()->getDirectoryListing() as $f) {
			// gerade übernommene Dokumente (die ein zweiter Verwalter evtl. noch nicht gespeichert hat) bleiben eine Stunde
			if (!isset($benutzt[$f->getName()]) && $f->getMTime() < $grenze) {
				$f->delete();
			}
		}
	}

	/**
	 * Mitgelieferte Vorlage als Entwurf anlegen (z. B. Gerüst Arbeitsschutz). Vorlagen liegen je Sprache als JSON im
	 * Ordner vorlagen/<name>/ der App.
	 *
	 * @param list<string> $sprachen
	 */
	public function vorlageAnlegen(string $name, array $sprachen, string $standard, string $uid): int {
		if (preg_match('/^[a-z-]{2,40}$/D', $name) !== 1 || !is_dir(self::vorlagenOrdner() . '/' . $name)) {
			throw Fehler::nichtGefunden();
		}
		$daten = ['standard' => $standard, 'sprachen' => []];
		foreach ($sprachen as $s) {
			$datei = self::vorlagenOrdner() . '/' . $name . '/' . $s . '.json';
			if (preg_match(Daten::SPRACHE, $s) === 1 && is_file($datei)) {
				$daten['sprachen'][$s] = json_decode((string)file_get_contents($datei), true);
			}
		}
		if ($daten['sprachen'] === []) {
			$daten['sprachen']['en'] = json_decode((string)file_get_contents(self::vorlagenOrdner() . '/' . $name . '/en.json'), true);
		}
		$daten = Daten::pruefen($daten);
		return $this->anlegen($daten['sprachen'][$daten['standard']]['titel'], $daten['standard'], $uid, $daten);
	}

	/** @return list<string> Sprachen, in denen es die Vorlage gibt */
	public static function vorlageSprachen(string $name): array {
		$aus = [];
		$dateien = glob(self::vorlagenOrdner() . '/' . $name . '/*.json');
		foreach ($dateien === false ? [] : $dateien as $f) {
			$aus[] = basename($f, '.json');
		}
		sort($aus);
		return $aus;
	}

	private static function vorlagenOrdner(): string {
		return dirname(__DIR__, 2) . '/vorlagen';
	}

}
