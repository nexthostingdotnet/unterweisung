<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Controller;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Http\StromAntwort;
use OCA\Unterweisung\Lizenz\Gratis;
use OCA\Unterweisung\Lizenz\Plus;
use OCA\Unterweisung\Plus\AnkerDienst;
use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\ExportDienst;
use OCA\Unterweisung\Service\InhaltDienst;
use OCA\Unterweisung\Service\Konfig;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

/**
 * Nachweis: Prüfung der Kette, Zeitstempel-Anker (Plus „anker“) und Export. Export und Prüfung sind immer frei,
 * auch nach dem Ende von Plus.
 *
 * @psalm-api
 */
class NachweisController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private BestaetigungDienst $bestaetigungen,
		private AnkerDienst $anker,
		private ExportDienst $export,
		private InhaltDienst $inhalte,
		private Konfig $konfig,
		private ITimeFactory $zeit,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/nachweis')]
	// rechnet die ganze Kette nach: gegen Dauerschleifen begrenzt
	#[UserRateLimit(limit: 30, period: 600)]
	#[Gratis]
	public function status(): JSONResponse {
		$this->zugriff->verwalter();
		$pruefung = $this->bestaetigungen->pruefen();
		$belege = $this->anker->belegePruefen();
		return new JSONResponse([
			'kette' => $pruefung,
			'anker' => [
				'moeglich' => $this->anker->moeglich(),
				'an' => $this->konfig->ankerAn(),
				'letzter' => $this->anker->letzter(),
				'belege' => $belege,
			],
		]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/nachweis/anker')]
	#[Plus('anker')]
	public function verankern(): JSONResponse {
		$this->zugriff->verwalter();
		$ergebnis = $this->anker->verankern(true);
		return new JSONResponse(['ergebnis' => $ergebnis, 'letzter' => $this->anker->letzter()], $ergebnis === 'fehler' ? 502 : 200);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/export/bestaetigungen.csv')]
	#[Gratis]
	public function csv(?int $inhalt = null): StromAntwort {
		$this->zugriff->verwalter();
		if ($inhalt !== null) {
			$this->inhalte->zeile($inhalt);
		}
		$name = 'bestaetigungen-' . gmdate('Y-m-d', $this->zeit->getTime()) . ($inhalt !== null ? '-' . $inhalt : '') . '.csv';
		return new StromAntwort(fn (callable $aus) => $this->export->csv($aus, $inhalt), $name, 'text/csv; charset=utf-8');
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/export/nachweis.zip')]
	#[Gratis]
	public function zip(): StromAntwort {
		$this->zugriff->verwalter();
		$name = 'unterweisung-nachweis-' . gmdate('Y-m-d', $this->zeit->getTime()) . '.zip';
		return new StromAntwort(function (callable $aus): void {
			$this->export->nachweis($aus);
		}, $name, 'application/zip');
	}
}
