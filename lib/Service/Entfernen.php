<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\AppInfo\Application;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Alle Daten der App endgültig entfernen – nur über „occ unterweisung:entfernen“, nie in einem Reparaturschritt
 * (Nextcloud führt Uninstall-Schritte schon beim Deaktivieren aus).
 *
 * Ablauf: auf Wunsch zuerst das Nachweis-Paket (ZIP) an einen Pfad auf dem Server schreiben; gelingt das nicht, bleibt
 * alles stehen. Danach Tabellen, Migrationseinträge, App-Daten (übernommene Dokumente, Inhaltspakete) und
 * App-Einstellungen (ohne lizenz*) löschen. Die Lizenz verwaltet das Lizenzpaket selbst.
 */
class Entfernen {
	public const TABELLEN = ['uw_erinnerung', 'uw_anker', 'uw_link', 'uw_bestaetigung', 'uw_zuweisung', 'uw_fassung', 'uw_inhalt'];

	public function __construct(
		private IDBConnection $db,
		private IAppConfig $config,
		private IAppData $appData,
		private ExportDienst $export,
		private BestaetigungDienst $bestaetigungen,
		private LoggerInterface $log,
	) {
	}

	/** Gibt es noch Daten (Tabellen) der App? Nach einem abgebrochenen Lauf nicht mehr. */
	public function datenDa(): bool {
		return $this->db->tableExists('uw_bestaetigung');
	}

	/**
	 * Nachweis-Paket in eine neue Datei schreiben (überschreibt nichts, nur für den Besitzer lesbar). Vorher wird die
	 * Kette nachgerechnet. Fehlt im Paket eine Fassung oder ein Dokument, oder kam während des Schreibens ein Eintrag
	 * dazu, gilt das als Fehler: Das Paket wäre nicht vollständig, gelöscht wird dann nichts.
	 *
	 * @throws \RuntimeException wenn die Datei nicht vollständig und prüfbar entsteht
	 */
	public function nachweisSichern(string $pfad): int {
		$kette = $this->bestaetigungen->pruefen();
		if (!$kette['ok']) {
			throw new \RuntimeException('The confirmation chain is broken at entry ' . (string)$kette['fehler_seq'] . '; the export would not pass the check');
		}
		if (file_exists($pfad)) {
			throw new \RuntimeException('File already exists: ' . $pfad);
		}
		$h = @fopen($pfad, 'xb');
		if ($h === false) {
			throw new \RuntimeException('Cannot create file: ' . $pfad);
		}
		@chmod($pfad, 0600);
		$geschrieben = 0;
		try {
			$stand = $this->export->nachweis(static function (string $teil) use ($h, &$geschrieben): void {
				$n = fwrite($h, $teil);
				if ($n === false || $n !== strlen($teil)) {
					throw new \RuntimeException('Writing failed');
				}
				$geschrieben += $n;
			});
			if (!fflush($h)) {
				throw new \RuntimeException('Writing failed');
			}
			if ($stand['fehlend'] > 0) {
				throw new \RuntimeException($stand['fehlend'] . ' versions or documents are missing in the storage, the export would not pass the check');
			}
			if (($this->bestaetigungen->kopf()['seq'] ?? 0) !== $stand['kopf']) {
				throw new \RuntimeException('New confirmations arrived while saving; run again (best in maintenance mode)');
			}
		} catch (\Throwable $e) {
			fclose($h);
			@unlink($pfad);
			throw $e instanceof \RuntimeException ? $e : new \RuntimeException($e->getMessage(), 0, $e);
		}
		fclose($h);
		return $geschrieben;
	}

	/**
	 * @param callable(string, bool): void $melde Text und ob es ein Fehler ist
	 */
	public function alles(callable $melde): void {
		foreach (self::TABELLEN as $t) {
			if ($this->db->tableExists($t)) {
				$this->db->dropTable($t);
			}
		}
		// Ohne das hielte Nextcloud die Migrationen für erledigt und legte bei erneuter Installation keine Tabellen an
		$q = $this->db->getQueryBuilder();
		$q->delete('migrations')->where($q->expr()->eq('app', $q->createNamedParameter(Application::APP_ID)))->executeStatement();
		foreach ($this->config->getKeys(Application::APP_ID) as $k) {
			// Lizenzdaten verwaltet das Lizenzpaket. installed_version geht mit: Beim erneuten Aktivieren gilt die App
			// als neu und Nextcloud legt die Tabellen wieder an.
			if (!str_starts_with($k, 'lizenz')) {
				$this->config->deleteKey(Application::APP_ID, $k);
			}
		}
		foreach (['dokumente', 'nh-inhalte'] as $ordner) {
			try {
				$this->appData->getFolder($ordner)->delete();
			} catch (NotFoundException) {
			} catch (\Throwable $e) {
				$melde('App data "' . $ordner . '" not deleted: ' . $e->getMessage(), true);
				$this->log->warning('Unterweisungen: App-Daten nicht gelöscht', ['app' => Application::APP_ID, 'exception' => $e]);
			}
		}
		$melde('Tables, documents and settings removed.', false);
	}
}
