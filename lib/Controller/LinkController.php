<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Controller;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Lizenz\Gratis;
use OCA\Unterweisung\Lizenz\Lizenz;
use OCA\Unterweisung\Lizenz\Plus;
use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\InhaltDienst;
use OCA\Unterweisung\Service\LinkDienst;
use OCA\Unterweisung\Service\StatusDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Links für die Teilnahme ohne Konto. Anlegen ist Plus („ohne_konto“); ansehen, ändern, abschalten, löschen und
 * Einträge stornieren bleibt immer möglich, auch nach dem Ende von Plus.
 *
 * @psalm-api
 */
class LinkController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private LinkDienst $links,
		private InhaltDienst $inhalte,
		private BestaetigungDienst $bestaetigungen,
		private StatusDienst $status,
		private Lizenz $lizenz,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/inhalte/{id}/links', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function liste(int $id): JSONResponse {
		$this->zugriff->verwalter();
		$this->inhalte->zeile($id);
		return new JSONResponse(['links' => $this->links->liste($id)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/inhalte/{id}/links', requirements: ['id' => '\d{1,18}'])]
	#[Plus('ohne_konto')]
	public function anlegen(int $id, string $bezeichnung, string $zusatz_frage = '', ?int $gueltig_bis = null, ?int $max_teilnahmen = null,
		?int $drossel_10min = null, ?int $drossel_tag = null): JSONResponse {
		$uid = $this->zugriff->verwalter();
		$this->inhalte->zeile($id);
		// über der Plätze-Grenze der Stufe keine neuen Links (bestehende laufen weiter)
		$max = $this->lizenz->plaetze();
		if ($max !== null && $max > 0 && $this->status->aktiveTeilnehmer() > $max) {
			throw Fehler::konflikt('plaetze');
		}
		$neu = $this->links->anlegen($id, self::ohneNull([
			'bezeichnung' => $bezeichnung, 'zusatz_frage' => $zusatz_frage, 'gueltig_bis' => $gueltig_bis, 'max_teilnahmen' => $max_teilnahmen,
			'drossel_10min' => $drossel_10min, 'drossel_tag' => $drossel_tag,
		]), $uid);
		return new JSONResponse(['neu' => $neu, 'links' => $this->links->liste($id)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/links/{linkId}', requirements: ['linkId' => '\d{1,18}'])]
	#[Gratis]
	public function aendern(int $linkId, ?string $bezeichnung = null, ?string $zusatz_frage = null, ?int $gueltig_bis = null, ?int $max_teilnahmen = null,
		?int $drossel_10min = null, ?int $drossel_tag = null, ?bool $aktiv = null): JSONResponse {
		$this->zugriff->verwalter();
		$z = $this->links->zeile($linkId);
		// Felder, die in der Anfrage fehlen, bleiben wie sie sind (ein Ablaufdatum entfernt nur gueltig_bis = null)
		$ablauf = array_key_exists('gueltig_bis', $this->request->getParams()) ? ['gueltig_bis' => $gueltig_bis] : [];
		$this->links->aendern($linkId, self::ohneNull([
			'bezeichnung' => $bezeichnung, 'zusatz_frage' => $zusatz_frage, 'max_teilnahmen' => $max_teilnahmen,
			'drossel_10min' => $drossel_10min, 'drossel_tag' => $drossel_tag, 'aktiv' => $aktiv,
		]) + $ablauf);
		return new JSONResponse(['links' => $this->links->liste(Zeile::int($z, 'inhalt_id'))]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/links/{linkId}', requirements: ['linkId' => '\d{1,18}'])]
	#[Gratis]
	public function loeschen(int $linkId): JSONResponse {
		$this->zugriff->verwalter();
		$z = $this->links->zeile($linkId);
		$this->links->loeschen($linkId);
		return new JSONResponse(['links' => $this->links->liste(Zeile::int($z, 'inhalt_id'))]);
	}

	/**
	 * Teilnahme ohne Konto stornieren (zum Beispiel erfundene Namen über einen weitergegebenen Link). Der Eintrag bleibt
	 * in der Kette, ein Storno-Eintrag mit Name der verwaltenden Person und Grund kommt dazu.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/bestaetigungen/{seq}/storno', requirements: ['seq' => '\d{1,18}'])]
	#[UserRateLimit(limit: 300, period: 600)]
	#[Gratis]
	public function stornieren(int $seq, string $grund = ''): JSONResponse {
		$uid = $this->zugriff->verwalter();
		$grund = Daten::kurz($grund, 'grund', 100);
		$name = Daten::kurz(mb_substr($this->zugriff->anzeigename() ?: $uid, 0, 128), 'name', 128);
		try {
			$e = $this->bestaetigungen->stornieren($seq, $uid, $name, $grund);
		} finally {
			// Zähler aus der Tabelle neu setzen statt −1: stimmt auch nach einem abgebrochenen oder doppelten Storno
			$linkId = $this->bestaetigungen->linkVon($seq);
			if ($linkId !== null) {
				$this->links->teilnahmenZaehlen($linkId);
			}
		}
		return new JSONResponse(['seq' => $e['seq'], 'zeit' => $e['zeit']]);
	}

	/**
	 * @param array<string, mixed> $e
	 * @return array<string, mixed>
	 */
	private static function ohneNull(array $e): array {
		return array_filter($e, static fn (mixed $w): bool => $w !== null);
	}
}
