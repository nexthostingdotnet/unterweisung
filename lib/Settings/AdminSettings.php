<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Settings;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Lizenz\Uebersicht;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * Einstellungsseite der App im eigenen Abschnitt. Nur Admins sehen sie (Nextcloud prüft das für Admin-Einstellungen).
 *
 * @psalm-api
 */
class AdminSettings implements ISettings {
	public function __construct(
		private IInitialState $initialState,
		private Uebersicht $uebersicht,
	) {
	}

	#[\Override]
	public function getForm(): TemplateResponse {
		// Plus-Seite: vollständiger Stand für Admins (ohne Klartext-Schlüssel), dazu der Kurzstand „lizenz“
		$this->initialState->provideInitialState('plus', $this->uebersicht->fuerAdmin());
		$this->uebersicht->bereitstellen($this->initialState);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-einstellungen');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-einstellungen');
		return new TemplateResponse(Application::APP_ID, 'einstellungen', [], TemplateResponse::RENDER_AS_BLANK);
	}

	#[\Override]
	public function getSection(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getPriority(): int {
		return 10;
	}
}
