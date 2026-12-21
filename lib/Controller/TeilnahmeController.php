<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Controller;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Http\StilleSeite;
use OCA\Unterweisung\Lizenz\Gratis;
use OCA\Unterweisung\Lizenz\Lizenz;
use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\InhaltDienst;
use OCA\Unterweisung\Service\LinkDienst;
use OCA\Unterweisung\Service\TeilnahmeDienst;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http\EmptyFeaturePolicy;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Defaults;
use OCP\IDateTimeFormatter;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use Psr\Log\LoggerInterface;

/**
 * Teilnahme ohne Konto über einen geheimen Link oder QR-Code (Plus „ohne_konto“). Server-gerenderte Seiten ohne
 * JavaScript, ohne Sitzung und ohne Cookies der App, strenge Kopfzeilen. Gespeichert wird nur, was die Person einträgt
 * (Name, ggf. Zusatzangabe), dazu Zeit, Fassung und Quiz-Ergebnis – keine IP-Adresse.
 *
 * Jeder Fehler wird zu einer neutralen Seite (FehlerMiddleware → fehlerSeite), damit nichts über Inhalte, Links oder
 * die Lizenz nach außen dringt.
 *
 * @psalm-api
 */
class TeilnahmeController extends Controller {
	private const TOKEN = '[A-Za-z0-9]{32}';

	public function __construct(
		IRequest $request,
		private LinkDienst $links,
		private TeilnahmeDienst $teilnahme,
		private InhaltDienst $inhalte,
		private BestaetigungDienst $bestaetigungen,
		private Lizenz $lizenz,
		private LoggerInterface $logger,
		private IFactory $l10nFactory,
		private IURLGenerator $url,
		private IAppManager $apps,
		private Defaults $theming,
		private IDateTimeFormatter $datum,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/t/{token}', requirements: ['token' => self::TOKEN])]
	#[Gratis]
	public function seite(string $token): TemplateResponse {
		$link = $this->link($token);
		$sperre = $this->sperre($link);
		if ($sperre !== null) {
			return $this->gesperrt($sperre);
		}
		return $this->formular($token, $link, $this->wunsch(), []);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'POST', url: '/t/{token}', requirements: ['token' => self::TOKEN])]
	// zusätzlich zur Drossel je Link: je Adresse (hält Nextcloud nur flüchtig im Cache, die App speichert keine IP).
	// Großzügig, weil bei Veranstaltungen viele Personen über dasselbe WLAN absenden.
	#[AnonRateLimit(limit: 100, period: 600)]
	#[Gratis]
	public function senden(string $token): TemplateResponse {
		$this->herkunftPruefen();
		$link = $this->link($token);
		$sperre = $this->sperre($link);
		if ($sperre !== null) {
			return $this->gesperrt($sperre);
		}
		$linkId = Zeile::int($link, 'id');
		$inhaltId = Zeile::int($link, 'inhalt_id');
		$version = $this->zahl('version');
		$sprache = $this->text('sprache');
		$eingabe = [
			'name' => $this->text('name'),
			'zusatz' => $this->text('zusatz'),
			'antworten' => $this->request->getParam('antwort'),
			'gelesen' => $this->text('gelesen') === '1',
		];
		$wunsch = preg_match(Daten::SPRACHE, $sprache) === 1 ? $sprache : $this->wunsch();

		// Formular-Marke (CSRF-Ersatz ohne Sitzung, zugleich Schutz gegen doppeltes Absenden) und Drossel je Link
		// Füllt ein Bot das versteckte Feld, wird die Absendung verworfen (Meldung wie bei einer abgelaufenen Marke)
		$marke = $this->links->markePruefen($this->text('marke'), $linkId, $version);
		if ($marke === null || $this->text('kontrolle') !== '') {
			return $this->formular($token, $link, $wunsch, ['fehler' => 'marke'] + $eingabe, Http::STATUS_BAD_REQUEST);
		}
		if ($this->bestaetigungen->markeBenutzt($marke)) {
			return $this->formular($token, $link, $wunsch, ['fehler' => 'doppelt'], Http::STATUS_CONFLICT);
		}
		if (!$this->links->drossel($link, $this->bestaetigungen)) {
			return $this->formular($token, $link, $wunsch, ['fehler' => 'drossel'] + $eingabe, Http::STATUS_TOO_MANY_REQUESTS);
		}

		$name = $this->nameOderNull($eingabe['name']);
		$frage = Zeile::strOderNull($link, 'zusatz_frage');
		$zusatz = $frage === null ? null : $this->kurzOderLeer($eingabe['zusatz'], 100);
		// die Zusatzfrage ist Pflicht, wenn der Link eine hat (so steht es auch am Feld)
		if ($name === null || ($frage !== null && ($zusatz === null || $zusatz === ''))) {
			return $this->formular($token, $link, $wunsch, ['fehler' => 'name'] + $eingabe, Http::STATUS_BAD_REQUEST);
		}
		if (!$eingabe['gelesen']) {
			return $this->formular($token, $link, $wunsch, ['fehler' => 'gelesen'] + $eingabe, Http::STATUS_BAD_REQUEST);
		}

		// Obergrenze des Links prüft sperre() oben; gezählt wird erst nach dem Eintragen (kein Zähler bleibt hängen)
		try {
			$erg = $this->teilnahme->bestaetigen($inhaltId, $version, $this->text('hash'), $sprache, $eingabe['antworten'], true, [
				'art' => 'link', 'uid' => null, 'name' => $name, 'zusatz' => $zusatz, 'link_id' => $linkId,
			], $marke);
		} catch (Fehler $e) {
			if ($e->kuerzel === 'neue_fassung') {
				return $this->formular($token, $link, $wunsch, ['fehler' => 'neue_fassung'], Http::STATUS_CONFLICT);
			}
			if ($e->kuerzel === 'doppelt') {
				return $this->formular($token, $link, $wunsch, ['fehler' => 'doppelt'], Http::STATUS_CONFLICT);
			}
			if ($e->kuerzel === 'gleichzeitig') {
				return $this->formular($token, $link, $wunsch, ['fehler' => 'gleichzeitig'] + $eingabe, Http::STATUS_CONFLICT);
			}
			if ($e->status === Http::STATUS_BAD_REQUEST) {
				return $this->formular($token, $link, $wunsch, ['fehler' => 'eingabe'] + $eingabe, Http::STATUS_BAD_REQUEST);
			}
			throw $e;
		}
		if (!$erg['bestanden'] || $erg['eintrag'] === null) {
			return $this->formular($token, $link, $wunsch, [
				'fehler' => 'quiz', 'falsch' => $erg['falsch'], 'richtig' => $erg['richtig'], 'gesamt' => $erg['gesamt'],
			] + $eingabe, Http::STATUS_OK);
		}
		$this->links->teilnahmenZaehlen($linkId);
		$l = $this->l10n($sprache);
		return $this->seiteAntwort('quittung', $sprache, [
			'titel_seite' => $l->t('Confirmation recorded'),
			'inhalt_titel' => $erg['titel'],
			'version' => $erg['version'],
			'name' => $name,
			'zusatz' => $zusatz,
			'zusatz_frage' => $frage,
			'zeit' => $this->datum->formatDateTime($erg['eintrag']['zeit'], 'long', 'short', new \DateTimeZone('UTC'), $l) . ' UTC',
			// keine laufende Nummer: sie verriete Außenstehenden die Zahl aller Bestätigungen der Firma
			'pruefwert' => substr($erg['eintrag']['kette'], 0, 16),
			'richtig' => $erg['richtig'],
			'gesamt' => $erg['gesamt'],
			'zurueck' => $this->url->linkToRoute(Application::APP_ID . '.teilnahme.seite', ['token' => $token]) . '?sprache=' . rawurlencode($sprache),
		]);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/t/{token}/dokument/{version}', requirements: ['token' => self::TOKEN, 'version' => '\d{1,9}'])]
	#[Gratis]
	public function dokument(string $token, int $version): Response {
		$link = $this->link($token);
		if ($this->sperre($link) !== null) {
			throw Fehler::nichtGefunden();
		}
		['fassung' => $f] = $this->teilnahme->aktuell(Zeile::int($link, 'inhalt_id'));
		// nur die aktuelle Fassung (der Link zeigt immer die gerade gültige)
		$d = $f['version'] === $version ? ($f['daten']['datei'] ?? null) : null;
		if (!is_array($d) || !is_string($d['hash'] ?? null)) {
			throw Fehler::nichtGefunden();
		}
		$r = TeilnehmerController::dateiAntwort($this->inhalte, $d);
		$r->addHeader('Referrer-Policy', 'no-referrer');
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		$csp = new EmptyContentSecurityPolicy();
		$csp->addAllowedFrameAncestorDomain('\'none\'');
		$r->setContentSecurityPolicy($csp);
		return $r;
	}

	/** Neutrale Fehlerseite für jeden Fehler dieser Seiten (von der FehlerMiddleware aufgerufen, keine Route). */
	#[Gratis]
	public function fehlerSeite(\Exception $e): Response {
		$status = $e instanceof Fehler && in_array($e->status, [Http::STATUS_BAD_REQUEST, Http::STATUS_FORBIDDEN, Http::STATUS_NOT_FOUND], true)
			? $e->status : Http::STATUS_NOT_FOUND;
		if ($e instanceof IRateLimitExceededException) {
			$status = Http::STATUS_TOO_MANY_REQUESTS;
		} elseif (!($e instanceof Fehler)) {
			// echte Störung: Art und Meldung ins Log, die Seite bleibt neutral. Die App schreibt die Adresse nicht selbst hinein;
			// Nextcloud hängt aber an jede Logzeile url und remoteAddr der Anfrage an (README „Good to know“).
			$this->logger->error('Teilnahme ohne Konto: ' . $e::class . ': ' . $e->getMessage(), ['app' => Application::APP_ID]);
			$status = Http::STATUS_INTERNAL_SERVER_ERROR;
		}
		$sprache = $this->l10nFactory->findLanguage(Application::APP_ID);
		return $this->seiteAntwort('fehler', $sprache, ['titel_seite' => $this->l10n($sprache)->t('Page not available')], $status);
	}

	/** @return array<string, mixed> */
	private function link(string $token): array {
		return $this->links->ausToken($token);
	}

	/**
	 * Warum gerade niemand teilnehmen kann: Plus aus, Link aus/abgelaufen/voll. Die Plätze der Stufe sperren die
	 * öffentliche Seite bewusst nicht (das könnten Fremde mit einem Link auslösen); über der Grenze lassen sich nur keine
	 * neuen Links und Pakete anlegen, und Admins sehen einen Hinweis.
	 *
	 * @param array<string, mixed> $link
	 */
	private function sperre(array $link): ?string {
		if (!$this->lizenz->hat('ohne_konto')) {
			return 'pause';
		}
		return $this->links->sperrgrund($link);
	}

	private function gesperrt(string $grund): TemplateResponse {
		$sprache = $this->l10nFactory->findLanguage(Application::APP_ID);
		return $this->seiteAntwort('gesperrt', $sprache, ['titel_seite' => $this->l10n($sprache)->t('Participation not possible'), 'grund' => $grund],
			$grund === 'pause' ? Http::STATUS_SERVICE_UNAVAILABLE : Http::STATUS_GONE);
	}

	/**
	 * @param array<string, mixed> $link
	 * @param array<string, mixed> $zusatz
	 */
	private function formular(string $token, array $link, string $wunsch, array $zusatz, int $status = Http::STATUS_OK): TemplateResponse {
		$linkId = Zeile::int($link, 'id');
		$a = $this->teilnahme->ansicht(Zeile::int($link, 'inhalt_id'), $wunsch);
		/** @var string $sprache */
		$sprache = $a['sprache'];
		/** @var int $version */
		$version = $a['version'];
		$basis = $this->url->linkToRoute(Application::APP_ID . '.teilnahme.seite', ['token' => $token]);
		/** @var array{titel: string} $inhalt */
		$inhalt = $a['inhalt'];
		$l = $this->l10n($sprache);
		/** @var int $veroeffentlicht */
		$veroeffentlicht = $a['veroeffentlicht'];
		/** @var array{stand: string}|null $paket */
		$paket = $a['paket'];
		$utc = new \DateTimeZone('UTC');
		return $this->seiteAntwort('formular', $sprache, [
			'titel_seite' => $inhalt['titel'],
			'ansicht' => $a,
			'sprachen' => $a['sprachen'],
			'basis' => $basis,
			// Sprungziel: Nach einer Rückfrage (Quiz, fehlender Name) steht die Meldung sonst weit unter dem Text
			'aktion' => $basis . '#formular',
			'veroeffentlicht' => $this->datum->formatDate($veroeffentlicht, 'long', $utc, $l),
			'paket_stand' => $paket === null ? '' : $this->datum->formatDate((int)strtotime($paket['stand'] . ' UTC'), 'long', $utc, $l),
			'dokument' => $a['datei'] === null ? null : $this->url->linkToRoute(Application::APP_ID . '.teilnahme.dokument', ['token' => $token, 'version' => $version]),
			'marke' => $this->links->markeNeu($linkId, $version),
			'zusatz_frage' => Zeile::strOderNull($link, 'zusatz_frage'),
			'eingabe' => $zusatz,
		], $status);
	}

	/** @param array<string, mixed> $daten */
	private function seiteAntwort(string $vorlage, string $sprache, array $daten, int $status = Http::STATUS_OK): TemplateResponse {
		$version = $this->apps->getAppVersion(Application::APP_ID);
		$r = new StilleSeite(Application::APP_ID, 'oeffentlich/' . $vorlage, $daten + [
			'l' => $this->l10n($sprache),
			'sprache' => $sprache,
			'sprachen' => [],
			'organisation' => $this->theming->getName(),
			'css' => $this->url->linkTo(Application::APP_ID, 'css/unterweisung-teilnahme.css') . '?v=' . $version,
		], TemplateResponse::RENDER_AS_BLANK);
		$r->setStatus($status);
		return self::absichern($r);
	}

	private function l10n(string $sprache): \OCP\IL10N {
		return $this->l10nFactory->get(Application::APP_ID, $sprache);
	}

	/** Gewünschte Sprache: ?sprache=, sonst die erste aus Accept-Language (de-DE → de_DE). */
	private function wunsch(): string {
		$s = $this->request->getParam('sprache');
		if (is_string($s) && preg_match(Daten::SPRACHE, $s) === 1) {
			return $s;
		}
		foreach (explode(',', $this->request->getHeader('Accept-Language')) as $teil) {
			$code = trim(explode(';', $teil)[0]);
			$p = explode('-', $code);
			$code = strtolower($p[0]) . (isset($p[1]) ? '_' . strtoupper($p[1]) : '');
			if (preg_match(Daten::SPRACHE, $code) === 1) {
				return $code;
			}
		}
		return 'en';
	}

	private function text(string $name): string {
		$v = $this->request->getParam($name);
		return is_string($v) && strlen($v) <= 4000 ? $v : '';
	}

	private function zahl(string $name): int {
		$v = $this->text($name);
		return preg_match('/^\d{1,9}$/D', $v) === 1 ? (int)$v : 0;
	}

	private function nameOderNull(string $t): ?string {
		try {
			return Daten::name($t, 'name', 100);
		} catch (Fehler) {
			return null;
		}
	}

	private function kurzOderLeer(string $t, int $max): ?string {
		try {
			return Daten::kurz($t, 'name', $max);
		} catch (Fehler) {
			return null;
		}
	}

	/**
	 * Absenden nur von der eigenen Seite (Sec-Fetch-Site, sonst Origin/Referer). Zusammen mit der Formular-Marke
	 * ersetzt das den Sitzungs-CSRF-Schutz, den es auf öffentlichen Seiten ohne Konto nicht gibt.
	 */
	private function herkunftPruefen(): void {
		$seite = strtolower($this->request->getHeader('Sec-Fetch-Site'));
		if ($seite !== '') {
			if (!in_array($seite, ['same-origin', 'none'], true)) {
				throw Fehler::verboten('herkunft');
			}
			return;
		}
		$eigen = strtolower($this->request->getServerHost());
		foreach (['Origin', 'Referer'] as $kopf) {
			$wert = $this->request->getHeader($kopf);
			if ($wert === '' || $wert === 'null') {
				continue;
			}
			$host = strtolower((string)parse_url($wert, PHP_URL_HOST));
			$port = parse_url($wert, PHP_URL_PORT);
			if ($port !== null && $port !== false) {
				$host .= ':' . $port;
			}
			if ($host !== $eigen) {
				throw Fehler::verboten('herkunft');
			}
			return;
		}
	}

	/**
	 * Strenge Kopfzeilen: eigene CSP ohne Skripte, nichts zwischenspeichern, kein Referrer (der Link ist geheim),
	 * nicht indexieren, nicht einbetten.
	 *
	 * @template T of Response
	 * @param T $r
	 * @return T
	 */
	public static function absichern(Response $r): Response {
		$csp = new EmptyContentSecurityPolicy();
		$csp->addAllowedStyleDomain('\'self\'');
		$csp->addAllowedImageDomain('\'self\'');
		$csp->addAllowedImageDomain('data:');
		$csp->addAllowedFormActionDomain('\'self\'');
		$csp->addAllowedFrameAncestorDomain('\'none\'');
		$r->setContentSecurityPolicy($csp);
		$r->addHeader('Cache-Control', 'no-store, no-cache, must-revalidate, private');
		$r->addHeader('Pragma', 'no-cache');
		$r->addHeader('Referrer-Policy', 'no-referrer');
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		$r->addHeader('X-Frame-Options', 'DENY');
		$r->setFeaturePolicy(new EmptyFeaturePolicy());
		$r->addHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');
		$r->addHeader('Cross-Origin-Opener-Policy', 'same-origin');
		return $r;
	}
}
