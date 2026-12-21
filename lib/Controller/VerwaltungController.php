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
use OCA\Unterweisung\Service\Konfig;
use OCA\Unterweisung\Service\StatusDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;

/**
 * Verwaltung der Inhalte (Admins und Verwaltergruppen). Alles hier ist Gratis; Plus-Teile liegen in
 * PaketController, LinkController und NachweisController::verankern.
 *
 * @psalm-api
 */
class VerwaltungController extends Controller {
	/** Mitgelieferte Vorlagen (Ordner vorlagen/<name>/<sprache>.json) */
	public const VORLAGEN = ['arbeitsschutz'];

	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private InhaltDienst $inhalte,
		private StatusDienst $status,
		private BestaetigungDienst $bestaetigungen,
		private Konfig $konfig,
		private IGroupManager $gruppen,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/inhalte')]
	#[Gratis]
	public function liste(): JSONResponse {
		$this->zugriff->verwalter();
		$liste = [];
		foreach ($this->inhalte->liste() as $i) {
			$i['zaehler'] = $i['status'] === 'aktiv' ? $this->status->stand((int)$i['id'])['zaehler'] : null;
			$i['gruppen'] = $this->inhalte->zuweisungen((int)$i['id']);
			$i['gruppen_namen'] = $this->inhalte->gruppenNamen($i['gruppen']);
			$liste[] = $i;
		}
		return new JSONResponse(['inhalte' => $liste, 'vorlagen' => array_map(static fn (string $v): array => ['name' => $v, 'sprachen' => InhaltDienst::vorlageSprachen($v)], self::VORLAGEN)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/inhalte')]
	#[Gratis]
	public function anlegen(string $titel, string $sprache): JSONResponse {
		$uid = $this->zugriff->verwalter();
		return new JSONResponse(['id' => $this->inhalte->anlegen($titel, $sprache, $uid)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/vorlagen/{name}', requirements: ['name' => '[a-z-]{2,40}'])]
	#[Gratis]
	public function vorlage(string $name, array $sprachen = [], string $standard = 'en'): JSONResponse {
		$uid = $this->zugriff->verwalter();
		if (!in_array($name, self::VORLAGEN, true)) {
			throw Fehler::nichtGefunden();
		}
		$liste = array_values(array_filter($sprachen, static fn (mixed $s): bool => is_string($s) && preg_match(Daten::SPRACHE, $s) === 1));
		return new JSONResponse(['id' => $this->inhalte->vorlageAnlegen($name, $liste, preg_match(Daten::SPRACHE, $standard) === 1 ? $standard : 'en', $uid)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/inhalte/{id}', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function holen(int $id): JSONResponse {
		$this->zugriff->verwalter();
		return new JSONResponse($this->inhalte->voll($id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/inhalte/{id}', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function speichern(int $id, mixed $daten = null, ?int $wiederholung_monate = null, ?int $frist_tage = null, ?int $quiz_mindest = null, bool $datei_behalten = true): JSONResponse {
		$this->zugriff->verwalter();
		$this->inhalte->speichern($id, [
			'daten' => $daten,
			'wiederholung_monate' => $wiederholung_monate,
			'frist_tage' => $frist_tage,
			'quiz_mindest' => $quiz_mindest,
			'datei_behalten' => $datei_behalten,
		]);
		return new JSONResponse($this->inhalte->voll($id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/inhalte/{id}/veroeffentlichen', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function veroeffentlichen(int $id): JSONResponse {
		$uid = $this->zugriff->verwalter();
		$version = $this->inhalte->veroeffentlichen($id, $uid);
		return new JSONResponse(['neue_version' => $version] + $this->inhalte->voll($id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/inhalte/{id}/status', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function status(int $id, string $status): JSONResponse {
		$this->zugriff->verwalter();
		$this->inhalte->statusSetzen($id, $status);
		return new JSONResponse($this->inhalte->voll($id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/inhalte/{id}', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function loeschen(int $id): JSONResponse {
		$this->zugriff->verwalter();
		$this->inhalte->loeschen($id);
		return new JSONResponse(['ok' => true]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/inhalte/{id}/dokument', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function dokument(int $id, int $datei_id): JSONResponse {
		$uid = $this->zugriff->verwalter();
		$this->inhalte->dateiUebernehmen($id, $uid, $datei_id);
		return new JSONResponse($this->inhalte->voll($id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/inhalte/{id}/gruppen', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function gruppen(int $id, array $gruppen = []): JSONResponse {
		$this->zugriff->verwalter();
		$this->inhalte->zuweisungenSetzen($id, array_values($gruppen));
		return new JSONResponse($this->inhalte->voll($id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/inhalte/{id}/stand', requirements: ['id' => '\d{1,18}'])]
	#[Gratis]
	public function stand(int $id): JSONResponse {
		$this->zugriff->verwalter();
		$s = $this->status->stand($id);
		// die neuesten 2000 Teilnahmen ohne Konto (mit Storno-Kennzeichen); alles Weitere im Export
		$grenze = 2000;
		$ohneKonto = [];
		foreach ($this->bestaetigungen->liste($id, null, 0, $grenze + 1, 'link', true) as $z) {
			$ohneKonto[] = [
				'name' => Zeile::str($z, 'name'), 'zusatz' => Zeile::strOderNull($z, 'zusatz'), 'zeit' => Zeile::int($z, 'zeit'),
				'version' => Zeile::int($z, 'version'), 'link_id' => Zeile::intOderNull($z, 'link_id'), 'seq' => Zeile::int($z, 'seq'),
				'storniert' => Zeile::intOderNull($z, 'storno_seq') !== null,
			];
		}
		$ohneGekuerzt = count($ohneKonto) > $grenze;
		return new JSONResponse($s + ['ohne_konto' => array_slice($ohneKonto, 0, $grenze), 'ohne_konto_gekuerzt' => $ohneGekuerzt]);
	}

	/** Gruppen für die Auswahl (Name und ID), höchstens 50 Treffer. */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/gruppen')]
	#[Gratis]
	public function gruppenSuchen(string $suche = ''): JSONResponse {
		$this->zugriff->verwalter();
		$aus = [];
		foreach ($this->gruppen->search(mb_substr($suche, 0, 64), 50) as $g) {
			$aus[] = ['id' => $g->getGID(), 'name' => $g->getDisplayName(), 'anzahl' => $g->count()];
		}
		return new JSONResponse(['gruppen' => $aus]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/einstellungen')]
	#[Gratis]
	public function einstellungen(): JSONResponse {
		$uid = $this->zugriff->verwalter();
		return new JSONResponse([
			'verwalter_gruppen' => $gruppen = $this->konfig->verwalterGruppen(),
			'gruppen_namen' => $this->inhalte->gruppenNamen($gruppen),
			'anker_an' => $this->konfig->ankerAn(),
			'erinnerungen_an' => $this->konfig->erinnerungenAn(),
			'darf_aendern' => $this->zugriff->istAdmin($uid),
		]);
	}

	/** Nur Nextcloud-Admins, mit Passwortbestätigung: wer verwalten darf, ist eine Sicherheitseinstellung. */
	#[PasswordConfirmationRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/einstellungen')]
	#[Gratis]
	public function einstellungenSetzen(array $verwalter_gruppen = [], bool $anker_an = true, bool $erinnerungen_an = true): JSONResponse {
		$gruppen = [];
		$alt = $this->konfig->verwalterGruppen();
		foreach ($verwalter_gruppen as $g) {
			// inzwischen gelöschte Gruppe, die noch eingetragen war: fällt weg, statt das Speichern zu blockieren
			if (is_string($g) && in_array($g, $alt, true) && !$this->gruppen->groupExists($g)) {
				continue;
			}
			if (!is_string($g) || !$this->gruppen->groupExists($g) || count($gruppen) >= 50) {
				throw Fehler::ungueltig('gruppe');
			}
			$gruppen[] = $g;
		}
		$this->konfig->verwalterGruppenSetzen($gruppen);
		$this->konfig->ankerAnSetzen($anker_an);
		$this->konfig->erinnerungenAnSetzen($erinnerungen_an);
		return $this->einstellungen();
	}
}
