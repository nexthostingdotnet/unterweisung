<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Controller;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Lizenz\Gratis;
use OCA\Unterweisung\Lizenz\Hinweise;
use OCA\Unterweisung\Lizenz\Uebersicht;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\Util;

/**
 * Oberfläche der App: „Meine Unterweisungen“ für alle Konten, Verwaltung für Admins und Verwaltergruppen.
 *
 * @psalm-api
 */
class SeiteController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private IInitialState $initialState,
		private Uebersicht $uebersicht,
		private Hinweise $hinweise,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	#[Gratis]
	public function index(): TemplateResponse {
		$uid = $this->zugriff->uid();
		$verwalter = $this->zugriff->istVerwalter($uid);
		if ($verwalter) {
			$this->uebersicht->bereitstellen($this->initialState);
			// Test- oder Bewertungskarte (nur Admins, höchstens eine je Aufruf; Beschluss Reichweite 19.12.)
			$this->hinweise->bereitstellen($this->initialState);
		}
		$this->initialState->provideInitialState('rolle', [
			'verwalter' => $verwalter,
			'admin' => $this->zugriff->istAdmin($uid),
		]);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-main');
		$r = new TemplateResponse(Application::APP_ID, 'main');
		$r->addHeader('Cache-Control', 'no-store');
		return $r;
	}
}
