<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Controller;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Lizenz\Lizenz;
use OCA\Unterweisung\Lizenz\Plus;
use OCA\Unterweisung\Plus\PaketDienst;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\StatusDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Gepflegte Inhaltspakete (Plus „pakete“): Katalog der gespeicherten Lieferungen, Paket als Entwurf übernehmen, neuen Stand holen.
 * Bereits übernommene Inhalte bleiben nach dem Ende von Plus vollständig nutzbar.
 *
 * @psalm-api
 */
class PaketController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private PaketDienst $pakete,
		private StatusDienst $status,
		private Lizenz $lizenz,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/pakete')]
	#[Plus('pakete')]
	public function katalog(): JSONResponse {
		$this->zugriff->verwalter();
		return new JSONResponse($this->pakete->katalog());
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/pakete/{paket}', requirements: ['paket' => '[a-z][a-z0-9_]{1,30}'])]
	#[Plus('pakete')]
	public function uebernehmen(string $paket, string $sprache = 'en'): JSONResponse {
		$uid = $this->zugriff->verwalter();
		$this->platzPruefen();
		return new JSONResponse(['id' => $this->pakete->uebernehmen($paket, preg_match(Daten::SPRACHE, $sprache) === 1 ? $sprache : 'en', $uid)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/inhalte/{id}/paket', requirements: ['id' => '\d{1,18}'])]
	#[Plus('pakete')]
	public function aktualisieren(int $id): JSONResponse {
		$this->zugriff->verwalter();
		$this->platzPruefen();
		$this->pakete->aktualisieren($id);
		return new JSONResponse(['ok' => true]);
	}

	/** Über der Plätze-Grenze der Stufe keine neuen Pakete (bestehende Inhalte und Bestätigungen laufen weiter). */
	private function platzPruefen(): void {
		$max = $this->lizenz->plaetze();
		if ($max !== null && $max > 0 && $this->status->aktiveTeilnehmer() > $max) {
			throw Fehler::konflikt('plaetze');
		}
	}
}
