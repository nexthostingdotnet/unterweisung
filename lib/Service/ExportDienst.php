<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Lizenz\AnkerSchluessel;
use OCA\Unterweisung\Plus\AnkerDienst;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IL10N;

/**
 * Export der Bestätigungen: CSV für Tabellen (Gratis) und ein Nachweis-Paket (ZIP) mit Kette, Fassungen, Dokumenten,
 * Anker-Belegen und einem Prüfskript, mit dem sich alles ohne Nextcloud und ohne uns nachrechnen lässt.
 *
 * CSV-Spalten (feste Reihenfolge, das Prüfskript vergleicht sie mit der Kette): Zeit, Name, Konto, Zusatzangabe,
 * Teilnahme, Inhalt (Titel der bestätigten Fassung in deren Sprache), Version, Sprache, Quiz, Eintrag, Bezug
 * (stornierter Eintrag), Storniert durch, Kettenwert, Art als Code (konto, link, storno). Große Exporte laufen über
 * Zwischenspeicher-Ströme. Das Nachweis-Paket liest alles bis zu einem festen Kopf der Kette (Stand beim Start).
 */
class ExportDienst {
	private const BLOCK = 2000;

	/** @var array<string, array{daten: array, hash: string, veroeffentlicht: int, veroeffentlicht_von: string}|null> */
	private array $fassungen = [];

	public function __construct(
		private BestaetigungDienst $bestaetigungen,
		private AnkerDienst $anker,
		private IDBConnection $db,
		private IL10N $l,
		private InhaltDienst $inhalte,
	) {
	}

	/** Zelle gegen Formel-Ausführung in Tabellenprogrammen sichern und für CSV quoten. */
	public static function zelle(string|int|null $w): string {
		$s = (string)($w ?? '');
		if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r", "\n", '|', '%'], true) && !is_int($w)) {
			$s = "'" . $s;
		}
		$s = str_replace(["\r\n", "\r", "\n"], ' ', $s);
		return '"' . str_replace('"', '""', $s) . '"';
	}

	/** @param callable(string): void $aus */
	public function csv(callable $aus, ?int $inhaltId = null, ?int $bisSeq = null): void {
		$aus("\xEF\xBB\xBF");
		$kopf = [
			$this->l->t('Confirmed at (UTC)'), $this->l->t('Name'), $this->l->t('Account'), $this->l->t('Additional information'),
			$this->l->t('Participation'), $this->l->t('Content'), $this->l->t('Version'), $this->l->t('Language'),
			$this->l->t('Quiz'), $this->l->t('Entry'), $this->l->t('Cancels entry'), $this->l->t('Cancelled by entry'), $this->l->t('Chain value'),
			$this->l->t('Type code'),
		];
		$aus(implode(';', array_map(self::zelle(...), $kopf)) . "\r\n");
		$nach = 0;
		do {
			// storno_seq kommt aus der Kette selbst (Storno-Eintrag mit bezug = seq), nicht aus einem Kennzeichen
			$zeilen = $this->bestaetigungen->liste($inhaltId, null, $nach, self::BLOCK, null, false, $bisSeq);
			foreach ($zeilen as $z) {
				$nach = Zeile::int($z, 'seq');
				$qr = Zeile::intOderNull($z, 'quiz_gesamt');
				$art = Zeile::str($z, 'art');
				$aus(implode(';', array_map(self::zelle(...), [
					gmdate('Y-m-d H:i:s', Zeile::int($z, 'zeit')),
					Zeile::str($z, 'name'),
					Zeile::strOderNull($z, 'uid'),
					Zeile::strOderNull($z, 'zusatz'),
					match ($art) {
						'link' => $this->l->t('Without account'),
						'storno' => $this->l->t('Cancellation'),
						default => $this->l->t('Account'),
					},
					$this->titel(Zeile::int($z, 'inhalt_id'), Zeile::int($z, 'version'), Zeile::str($z, 'sprache')) ?? Zeile::str($z, 'titel'),
					Zeile::int($z, 'version'),
					Zeile::str($z, 'sprache'),
					$qr === null ? '' : Zeile::int($z, 'quiz_richtig') . '/' . $qr,
					$nach,
					Zeile::intOderNull($z, 'bezug'),
					Zeile::intOderNull($z, 'storno_seq'),
					Zeile::str($z, 'kette'),
					$art,
				])) . "\r\n");
			}
		} while (count($zeilen) === self::BLOCK);
	}

	/** Titel der bestätigten Fassung in der bestätigten Sprache (steht im Fassungs-Hash, anders als die Spalte titel). */
	private function titel(int $id, int $version, string $sprache): ?string {
		$f = $this->fassungLaden($id, $version);
		$t = $f['daten']['sprachen'][$sprache]['titel'] ?? null;
		return is_string($t) ? $t : null;
	}

	/** @return array{daten: array, hash: string, veroeffentlicht: int, veroeffentlicht_von: string}|null */
	private function fassungLaden(int $id, int $version): ?array {
		$k = $id . ':' . $version;
		if (!array_key_exists($k, $this->fassungen)) {
			$q = $this->db->getQueryBuilder();
			$q->select('daten', 'hash', 'veroeffentlicht', 'veroeffentlicht_von')->from('uw_fassung')
				->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
				->andWhere($q->expr()->eq('version', $q->createNamedParameter($version, IQueryBuilder::PARAM_INT)));
			$f = Zeile::eine($q->executeQuery());
			$this->fassungen[$k] = $f === null ? null : [
				'daten' => Zeile::json($f, 'daten'), 'hash' => Zeile::str($f, 'hash'),
				'veroeffentlicht' => Zeile::int($f, 'veroeffentlicht'), 'veroeffentlicht_von' => Zeile::str($f, 'veroeffentlicht_von'),
			];
			if (count($this->fassungen) > 500) {
				$this->fassungen = [$k => $this->fassungen[$k]];
			}
		}
		return $this->fassungen[$k];
	}

	/** @return resource */
	private static function zwischen() {
		$s = fopen('php://temp/maxmemory:4194304', 'w+b');
		if ($s === false) {
			throw new \RuntimeException('Zwischenspeicher nicht verfügbar');
		}
		return $s;
	}

	/**
	 * @param callable(string): void $senke
	 * @return array{kopf: int, fehlend: int} Stand des Pakets und Zahl der Fassungen/Dokumente, die nicht im Paket sind
	 */
	public function nachweis(callable $senke): array {
		$zip = new ZipSchreiber($senke);
		// Fester Stand: Was während des Exports dazukommt (Bestätigung, Storno, Anker), bleibt draußen
		$kopf = $this->bestaetigungen->kopf()['seq'] ?? 0;
		$csv = self::zwischen();
		$this->csv(static function (string $t) use ($csv): void {
			fwrite($csv, $t);
		}, null, $kopf);
		$zip->strom('bestaetigungen.csv', $csv);

		$kette = self::zwischen();
		$fassungen = [];
		$nach = 0;
		$eintraege = 0;
		do {
			$zeilen = $this->bestaetigungen->liste(null, null, $nach, self::BLOCK, null, false, $kopf);
			foreach ($zeilen as $z) {
				$nach = Zeile::int($z, 'seq');
				$e = BestaetigungDienst::ausZeile($z);
				fwrite($kette, json_encode(['seq' => $nach] + $e + [
					'zeit' => Zeile::int($z, 'zeit'), 'vorher' => Zeile::str($z, 'vorher'), 'kette' => Zeile::str($z, 'kette'),
				], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
				$fassungen[$e['inhalt_id'] . ':' . $e['version']] = true;
				$eintraege++;
			}
		} while (count($zeilen) === self::BLOCK);
		$zip->strom('kette.jsonl', $kette);

		$dokumente = [];
		$fassungenGeschrieben = 0;
		$dokumenteGeschrieben = 0;
		foreach (array_keys($fassungen) as $k) {
			[$id, $v] = array_map('intval', explode(':', $k));
			$f = $this->fassungLaden($id, $v);
			if ($f === null) {
				continue; // das Prüfskript meldet die fehlende Fassung
			}
			$zip->text('fassungen/' . $id . '-v' . $v . '.json', (string)json_encode([
				'inhalt_id' => $id, 'version' => $v, 'hash' => $f['hash'], 'veroeffentlicht' => $f['veroeffentlicht'],
				'veroeffentlicht_von' => $f['veroeffentlicht_von'], 'daten' => $f['daten'],
			], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
			$fassungenGeschrieben++;
			// Dokument der Fassung (Datei-Hash steht in den Daten und damit im Fassungs-Hash)
			$d = is_array($f['daten']['datei'] ?? null) ? $f['daten']['datei'] : null;
			if ($d !== null && is_string($d['hash'] ?? null) && !isset($dokumente[$d['hash']])) {
				$dokumente[$d['hash']] = true;
				try {
					$datei = $this->inhalte->datei($d['hash']);
					$endung = is_string($d['mime'] ?? null) ? (Daten::MIME[$d['mime']] ?? 'bin') : 'bin';
					$zip->datei('dokumente/' . $d['hash'] . '.' . $endung, static function () use ($datei) {
						$s = $datei->read();
						if ($s === false) {
							throw new \RuntimeException('Dokument nicht lesbar');
						}
						return $s;
					});
					$dokumenteGeschrieben++;
				} catch (Fehler) {
					// Dokument fehlt im Speicher: das Prüfskript meldet es
				}
			}
		}

		$belege = array_map(
			static fn (array $a): array => ['tag' => $a['tag'], 'seq' => $a['seq'], 'kopf_hash' => $a['kopf_hash'], 'beleg' => json_decode($a['beleg'], true)],
			array_values(array_filter($this->anker->alle(), static fn (array $a): bool => $a['seq'] <= $kopf)),
		);
		$zip->text('anker.json', (string)json_encode($belege, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
		// Die echten Anker-Schlüssel stehen fest im Prüfskript. Nur Testinstallationen legen ihre Testschlüssel bei.
		$test = array_diff_key($this->anker->schluesselBase64(), AnkerSchluessel::EINGEBAUT);
		if ($test !== []) {
			$zip->text('testschluessel.json', (string)json_encode($test, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
		}
		$zip->text('pruefen.php', (string)file_get_contents(dirname(__DIR__, 2) . '/vorlagen/nachweis/pruefen.php'));
		$zip->text('LIESMICH.txt', (string)file_get_contents(dirname(__DIR__, 2) . '/vorlagen/nachweis/LIESMICH.txt'));
		// Letzte Datei: Fehlt sie, brach der Export ab (zum Beispiel ein Dokument war beim Lesen kürzer). Das Prüfskript verlangt sie.
		$zip->text('VOLLSTAENDIG.txt', "Export vollständig geschrieben. / Export written completely.\n"
			. 'eintraege=' . $eintraege . "\nfassungen=" . $fassungenGeschrieben . "\ndokumente=" . $dokumenteGeschrieben . "\n");
		$zip->abschliessen();
		return ['kopf' => $kopf, 'fehlend' => count($fassungen) - $fassungenGeschrieben + count($dokumente) - $dokumenteGeschrieben];
	}
}
