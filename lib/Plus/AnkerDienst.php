<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Plus;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Lizenz\Anker;
use OCA\Unterweisung\Lizenz\AnkerSchluessel;
use OCA\Unterweisung\Lizenz\LizenzFehler;
use OCA\Unterweisung\Lizenz\Paket;
use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\Konfig;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Signierte Dokumentation (Plus „anker“): Der Kopf der Bestätigungskette geht höchstens einmal täglich (und auf Knopfdruck)
 * über die gemeinsame Klasse LizenzAnker an den Lizenzserver (Kette „nachweis“, SCHNITTSTELLE 3.13) und kommt mit
 * Serverzeit und Ed25519-Signatur zurück. Gesendet: die Felder der Lizenzprüfung plus Tag, Folgenummer und Kopf-Hash –
 * keine Namen, keine Inhalte. Einzeln abschaltbar.
 */
class AnkerDienst {
	public const KETTE = 'nachweis';

	public function __construct(
		private Anker $anker,
		private BestaetigungDienst $bestaetigungen,
		private Konfig $konfig,
		private IConfig $config,
		private IDBConnection $db,
		private ITimeFactory $zeit,
		private LoggerInterface $logger,
	) {
	}

	public function moeglich(): bool {
		return $this->konfig->ankerAn() && $this->anker->moeglich();
	}

	/**
	 * Öffentliche Anker-Schlüssel für den Export (prüfbar ohne uns): die eingebauten, im Testmodus dazu die Testschlüssel
	 * aus config.php ('nh_lizenz' => ['test_pubkeys' => …]).
	 *
	 * @return array<string, string> kid => base64
	 */
	public function schluesselBase64(): array {
		$aus = AnkerSchluessel::EINGEBAUT;
		if (Paket::testmodus()) {
			$nh = (array)$this->config->getSystemValue('nh_lizenz', []);
			foreach (is_array($nh['test_pubkeys'] ?? null) ? $nh['test_pubkeys'] : [] as $kid => $b64) {
				if (is_string($kid) && str_starts_with($kid, 'anker-') && is_string($b64) && !isset($aus[$kid])) {
					$aus[$kid] = $b64;
				}
			}
		}
		return $aus;
	}

	/**
	 * Kopf der Kette verankern, wenn seit dem letzten Anker etwas dazukam.
	 *
	 * @return string ok | nichts_neu | heute_schon | aus | fehler
	 */
	public function verankern(bool $auchHeuteSchon = false): string {
		if (!$this->moeglich()) {
			return 'aus';
		}
		$kopf = $this->bestaetigungen->kopf();
		$letzter = $this->letzter();
		if ($kopf === null || ($letzter !== null && $letzter['seq'] >= $kopf['seq'])) {
			return 'nichts_neu';
		}
		$tag = gmdate('Y-m-d', $this->zeit->getTime());
		if (!$auchHeuteSchon && $letzter !== null && $letzter['tag'] === $tag) {
			return 'nichts_neu';
		}
		try {
			$u = $this->anker->verankern(self::KETTE, $tag, $kopf['seq'], $kopf['kette']);
		} catch (LizenzFehler $e) {
			// Der Lizenzserver nimmt je Tag nur einen Anker für diese Kette an. Das ist keine Störung: Neues kommt morgen dran.
			if ($e->grund === 'anker_abgelehnt' && $e->detail === 'anker_vergeben' && $letzter !== null && $letzter['tag'] === $tag) {
				return 'heute_schon';
			}
			$this->logger->info('Anker: {grund}', ['app' => Application::APP_ID, 'grund' => $e->grund]);
			return 'fehler';
		} catch (\InvalidArgumentException $e) {
			// Eingaben außerhalb der Grenzen des Lizenzpakets (z. B. sehr lange Kette): melden statt 500
			$this->logger->warning('Anker: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return 'fehler';
		}
		$d = $this->anker->pruefen($u, self::KETTE, $tag, $kopf['seq'], $kopf['kette']);
		$zeit = $d !== null && is_string($d['zeit'] ?? null) ? strtotime($d['zeit']) : false;
		try {
			$q = $this->db->getQueryBuilder();
			$q->insert('uw_anker')->values([
				'tag' => $q->createNamedParameter($tag),
				'seq' => $q->createNamedParameter($kopf['seq'], IQueryBuilder::PARAM_INT),
				'kopf_hash' => $q->createNamedParameter($kopf['kette']),
				'beleg' => $q->createNamedParameter((string)json_encode($u, JSON_UNESCAPED_SLASHES)),
				'zeit' => $q->createNamedParameter($zeit === false ? $this->zeit->getTime() : $zeit, IQueryBuilder::PARAM_INT),
			])->executeStatement();
		} catch (DbException $e) {
			// Hintergrundjob und Knopf gleichzeitig: derselbe Kopf ist schon verankert
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return 'nichts_neu';
			}
			throw $e;
		}
		return 'ok';
	}

	/** @return array{tag: string, seq: int, zeit: int}|null */
	public function letzter(): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('tag', 'seq', 'zeit')->from('uw_anker')->orderBy('seq', 'DESC')->setMaxResults(1);
		$z = Zeile::eine($q->executeQuery());
		return $z === null ? null : ['tag' => Zeile::str($z, 'tag'), 'seq' => Zeile::int($z, 'seq'), 'zeit' => Zeile::int($z, 'zeit')];
	}

	/** @return list<array{tag: string, seq: int, kopf_hash: string, zeit: int, beleg: string}> */
	public function alle(): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_anker')->orderBy('seq');
		return array_map(static fn (array $z): array => [
			'tag' => Zeile::str($z, 'tag'), 'seq' => Zeile::int($z, 'seq'), 'kopf_hash' => Zeile::str($z, 'kopf_hash'),
			'zeit' => Zeile::int($z, 'zeit'), 'beleg' => Zeile::str($z, 'beleg'),
		], Zeile::alle($q->executeQuery()));
	}

	/**
	 * Gespeicherte Belege gegen die Kette prüfen: Signatur gültig und der verankerte Kopf-Hash steht an seiner Stelle
	 * in der Kette.
	 *
	 * @return array{gesamt: int, gueltig: int}
	 */
	public function belegePruefen(): array {
		$gesamt = 0;
		$gueltig = 0;
		foreach ($this->alle() as $a) {
			$gesamt++;
			$u = json_decode($a['beleg'], true);
			if ($this->anker->pruefen($u, self::KETTE, $a['tag'], $a['seq'], $a['kopf_hash']) !== null
				&& $this->bestaetigungen->ketteAn($a['seq']) === $a['kopf_hash']) {
				$gueltig++;
			}
		}
		return ['gesamt' => $gesamt, 'gueltig' => $gueltig];
	}
}
