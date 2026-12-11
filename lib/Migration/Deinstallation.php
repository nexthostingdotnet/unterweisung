<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Migration;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\BackgroundJob\AnkerJob;
use OCA\Unterweisung\BackgroundJob\ErinnerungJob;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use OCP\Notification\IManager;

/**
 * Reparaturschritt <uninstall>: entfernt NUR Hintergrundjobs und Benachrichtigungen.
 *
 * Nextcloud führt Uninstall-Schritte schon beim DEAKTIVIEREN aus, auch wenn es die App bei einem Upgrade selbst
 * abschaltet. Bestätigungen sind Nachweise; Tabellen, Fassungen und Dokumente bleiben deshalb stehen. Gelöscht wird
 * nur ausdrücklich mit „occ unterweisung:entfernen“ (Service\Entfernen).
 *
 * @psalm-api
 */
class Deinstallation implements IRepairStep {
	public const JOBS = [ErinnerungJob::class, AnkerJob::class];

	public function __construct(
		private IJobList $jobs,
		private IManager $benachrichtigungen,
	) {
	}

	#[\Override]
	public function getName(): string {
		return 'Remove background jobs and notifications of ' . Application::APP_ID . ' (data is kept)';
	}

	#[\Override]
	public function run(IOutput $output): void {
		foreach (self::JOBS as $job) {
			$this->jobs->remove($job);
		}
		$n = $this->benachrichtigungen->createNotification();
		$n->setApp(Application::APP_ID);
		$this->benachrichtigungen->markProcessed($n);
		$output->info('Background jobs and notifications removed; briefings and confirmations are kept.');
	}
}
