<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\AppInfo\Application;
use OCP\IAppConfig;

/** Einstellungen der App (Verwaltergruppen, Anker, Erinnerungen). */
class Konfig {
	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/** @return list<string> Gruppen, deren Mitglieder Inhalte verwalten dürfen (Admins dürfen immer) */
	public function verwalterGruppen(): array {
		$d = json_decode($this->appConfig->getValueString(Application::APP_ID, 'verwalter_gruppen', '[]'), true);
		$aus = [];
		foreach (is_array($d) ? $d : [] as $g) {
			if (is_string($g) && $g !== '' && strlen($g) <= 64) {
				$aus[] = $g;
			}
		}
		return array_values(array_unique($aus));
	}

	/** @param list<string> $gruppen */
	public function verwalterGruppenSetzen(array $gruppen): void {
		$this->appConfig->setValueString(Application::APP_ID, 'verwalter_gruppen', (string)json_encode(array_values(array_unique($gruppen))));
	}

	public function ankerAn(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, 'anker_an', true);
	}

	public function ankerAnSetzen(bool $an): void {
		$this->appConfig->setValueBool(Application::APP_ID, 'anker_an', $an);
	}

	/** Erinnerungen an Teilnehmer (Nextcloud-Benachrichtigung) */
	public function erinnerungenAn(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, 'erinnerungen_an', true);
	}

	public function erinnerungenAnSetzen(bool $an): void {
		$this->appConfig->setValueBool(Application::APP_ID, 'erinnerungen_an', $an);
	}

}
