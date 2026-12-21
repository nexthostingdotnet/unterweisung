<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Controller;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Lizenz\Gratis;
use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\InhaltDienst;
use OCA\Unterweisung\Service\StatusDienst;
use OCA\Unterweisung\Service\TeilnahmeDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\L10N\IFactory;

/**
 * „Meine Unterweisungen“: Liste, Inhalt lesen, bestätigen. Jede Person sieht nur, was einer ihrer Gruppen zugewiesen
 * ist (Verwaltende zusätzlich alles zur Vorschau, aber bestätigen können auch sie nur Zugewiesenes).
 *
 * @psalm-api
 */
class TeilnehmerController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private StatusDienst $status,
		private TeilnahmeDienst $teilnahme,
		private InhaltDienst $inhalte,
		private IFactory $l10nFactory,
		private IUserSession $session,
		private BestaetigungDienst $bestaetigungen,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/meine')]
	#[Gratis]
	public function liste(): JSONResponse {
		$uid = $this->zugriff->uid();
		return new JSONResponse(['eintraege' => $this->status->meine($uid, $this->zugriff->gruppenVon($uid))]);
	}

	private function darfSehen(string $uid, int $id): bool {
		return $this->status->istZugewiesen($id, $this->zugriff->gruppenVon($uid)) || $this->zugriff->istVerwalter($uid);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/meine/{id}', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function ansicht(int $id, string $sprache = ''): JSONResponse {
		$uid = $this->zugriff->uid();
		if (!$this->darfSehen($uid, $id)) {
			throw Fehler::nichtGefunden();
		}
		$wunsch = $sprache !== '' && preg_match(Daten::SPRACHE, $sprache) === 1 ? $sprache : $this->l10nFactory->getUserLanguage($this->session->getUser());
		$a = $this->teilnahme->ansicht($id, $wunsch);
		$a['zugewiesen'] = $this->status->istZugewiesen($id, $this->zugriff->gruppenVon($uid));
		return new JSONResponse($a);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/meine/{id}', requirements: ['id' => '\d{1,18}'])]
	#[UserRateLimit(limit: 30, period: 600)]
	#[Gratis]
	public function bestaetigen(int $id, int $version, string $hash, string $sprache, mixed $antworten = [], bool $gelesen = false): JSONResponse {
		$uid = $this->zugriff->uid();
		$gruppen = $this->zugriff->gruppenVon($uid);
		if (!$this->status->istZugewiesen($id, $gruppen)) {
			throw Fehler::nichtGefunden();
		}
		// schon erledigt für diese Fassung: den vorhandenen Eintrag zurückgeben statt die Kette zu verlängern
		$s = $this->status->von($id, $uid, $gruppen);
		$letzte = $s !== null && $s['status'] === 'erledigt' && $s['letzte_version'] === $version ? $this->bestaetigungen->letzteVon($id, $uid) : null;
		if ($letzte !== null) {
			return new JSONResponse([
				'bestanden' => true,
				'falsch' => [],
				'richtig' => $letzte['quiz_richtig'] ?? 0,
				'gesamt' => $letzte['quiz_gesamt'] ?? 0,
				'eintrag' => ['seq' => $letzte['seq'], 'zeit' => $letzte['zeit'], 'kette' => $letzte['kette']],
				'schon' => true,
			]);
		}
		$erg = $this->teilnahme->bestaetigen($id, $version, $hash, $sprache, $antworten, $gelesen, [
			'art' => 'konto', 'uid' => $uid, 'name' => Daten::kurz(mb_substr($this->zugriff->anzeigename() ?: $uid, 0, 128), 'name', 128), 'zusatz' => null, 'link_id' => null,
		]);
		return new JSONResponse([
			'bestanden' => $erg['bestanden'],
			'falsch' => $erg['falsch'],
			'richtig' => $erg['richtig'],
			'gesamt' => $erg['gesamt'],
			'eintrag' => $erg['eintrag'] === null ? null : ['seq' => $erg['eintrag']['seq'], 'zeit' => $erg['eintrag']['zeit'], 'kette' => $erg['eintrag']['kette']],
		]);
	}

	/** Dokument einer veröffentlichten Fassung (nur für Zugewiesene und Verwaltende). */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/dokument/{id}/{version}', requirements: ['id' => '\d{1,18}', 'version' => '\d{1,9}'])]
	#[Gratis]
	public function dokument(int $id, int $version): Response {
		$uid = $this->zugriff->uid();
		if (!$this->darfSehen($uid, $id)) {
			throw Fehler::nichtGefunden();
		}
		// Teilnehmende: nur die aktuelle Fassung und Fassungen, die sie selbst bestätigt haben (ein ersetztes Dokument
		// kann Fehler oder Vertrauliches enthalten haben). Verwaltende: alle.
		if (!$this->zugriff->istVerwalter($uid) && $version !== Zeile::int($this->inhalte->zeile($id), 'version')
			&& !$this->bestaetigungen->hatBestaetigt($id, $version, $uid)) {
			throw Fehler::nichtGefunden();
		}
		$f = $this->inhalte->fassung($id, $version);
		$d = $f === null ? null : $f['daten']['datei'] ?? null;
		if (!is_array($d) || !is_string($d['hash'] ?? null)) {
			throw Fehler::nichtGefunden();
		}
		return self::dateiAntwort($this->inhalte, $d);
	}

	/** @param array<array-key, mixed> $d */
	public static function dateiAntwort(InhaltDienst $inhalte, array $d): Response {
		$datei = $inhalte->datei((string)$d['hash']);
		$mime = is_string($d['mime'] ?? null) && isset(Daten::MIME[$d['mime']]) ? $d['mime'] : 'application/octet-stream';
		$name = is_string($d['name'] ?? null) ? $d['name'] : 'dokument';
		$strom = $datei->read();
		if ($strom === false) {
			throw Fehler::nichtGefunden();
		}
		$r = new StreamResponse($strom);
		$r->addHeader('Content-Type', $mime);
		// PDF und Bilder im Browser öffnen, Office-Dateien herunterladen. Nur Formate ohne aktive Inhalte (Typ und erste
		// Bytes beim Übernehmen geprüft), nosniff verhindert, dass der Browser etwas anderes daraus macht.
		$art = in_array($mime, ['application/pdf', 'image/png', 'image/jpeg'], true) ? 'inline' : 'attachment';
		$r->addHeader('Content-Disposition', $art . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
		$r->addHeader('X-Content-Type-Options', 'nosniff');
		$r->addHeader('Cache-Control', 'private, no-store');
		return $r;
	}
}
