<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\BackgroundJob;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Notification\Hinweise;
use OCA\Unterweisung\Service\InhaltDienst;
use OCA\Unterweisung\Service\Konfig;
use OCA\Unterweisung\Service\StatusDienst;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Notification\IManager;

/**
 * Alle 6 Stunden: Benachrichtigung an Personen, für die eine Unterweisung fällig (Stufe 1) oder überfällig (Stufe 2)
 * geworden ist. Jede Stufe je Fälligkeit nur einmal (uw_erinnerung, eindeutig). Abschaltbar in den Einstellungen.
 *
 * @psalm-api
 */
class ErinnerungJob extends TimedJob {
	public function __construct(
		ITimeFactory $zeit,
		private Konfig $konfig,
		private InhaltDienst $inhalte,
		private StatusDienst $status,
		private IDBConnection $db,
		private IManager $benachrichtigungen,
	) {
		parent::__construct($zeit);
		$this->setInterval(6 * 3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if (!$this->konfig->erinnerungenAn()) {
			return;
		}
		foreach ($this->inhalte->liste() as $inhalt) {
			if (($inhalt['status'] ?? null) !== 'aktiv' || (int)($inhalt['version'] ?? 0) < 1) {
				continue;
			}
			$id = (int)$inhalt['id'];
			foreach ($this->status->stand($id)['personen'] as $p) {
				if (($p['aktiv'] ?? false) !== true || !in_array($p['status'] ?? null, ['offen', 'ueberfaellig'], true) || !is_int($p['faellig_ab'] ?? null)) {
					continue;
				}
				$stufe = $p['status'] === 'ueberfaellig' ? 2 : 1;
				if ($this->merken($id, (string)$p['uid'], $p['faellig_ab'], $stufe)) {
					$this->senden($id, (string)$p['uid'], $stufe);
				}
			}
		}
	}

	/** true, wenn diese Erinnerung neu ist (eindeutiger Index verhindert doppelte). */
	private function merken(int $id, string $uid, int $faellig, int $stufe): bool {
		$q = $this->db->getQueryBuilder();
		$q->insert('uw_erinnerung')->values([
			'inhalt_id' => $q->createNamedParameter($id, IQueryBuilder::PARAM_INT),
			'uid' => $q->createNamedParameter($uid),
			'faellig' => $q->createNamedParameter($faellig, IQueryBuilder::PARAM_INT),
			'stufe' => $q->createNamedParameter($stufe, IQueryBuilder::PARAM_INT),
			'zeit' => $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
		]);
		try {
			$q->executeStatement();
			return true;
		} catch (DbException $e) {
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return false;
			}
			throw $e;
		}
	}

	private function senden(int $id, string $uid, int $stufe): void {
		$n = $this->benachrichtigungen->createNotification();
		$n->setApp(Application::APP_ID)->setUser($uid)->setObject(Hinweise::OBJEKT, (string)$id);
		// ältere Stufe ersetzen
		$this->benachrichtigungen->markProcessed($n);
		$n->setSubject($stufe === 2 ? 'ueberfaellig' : 'faellig')->setDateTime(new \DateTime('@' . $this->time->getTime()));
		$this->benachrichtigungen->notify($n);
	}
}
