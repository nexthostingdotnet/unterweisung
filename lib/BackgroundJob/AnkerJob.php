<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\BackgroundJob;

use OCA\Unterweisung\Plus\AnkerDienst;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Einmal am Tag (Plus „anker“, abschaltbar): Kopf der Bestätigungs-Kette beim Lizenzserver mit Zeitstempel
 * signieren lassen. Gesendet werden nur Tag, laufende Nummer und Hash – keine Namen, keine Inhalte.
 *
 * @psalm-api
 */
class AnkerJob extends TimedJob {
	public function __construct(
		ITimeFactory $zeit,
		private AnkerDienst $anker,
	) {
		parent::__construct($zeit);
		$this->setInterval(3 * 3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if ($this->anker->moeglich()) {
			$this->anker->verankern(false);
		}
	}
}
