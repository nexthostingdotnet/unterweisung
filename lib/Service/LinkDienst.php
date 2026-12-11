<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Notification\Hinweise;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Notification\IManager as INotificationManager;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;

/**
 * Teilnahme ohne Konto (Plus „ohne_konto“): geheimer Link je Inhalt, auch als QR-Code.
 *  - Token: 32 Zeichen [A-Za-z0-9] aus ISecureRandom (≈ 190 Bit). In der Datenbank steht zum Suchen nur
 *    sha256("nh-unterweisung-link-v1\n" + token), dazu der Token mit dem Nextcloud-Geheimnis verschlüsselt, damit
 *    Verwaltende Link und QR-Code später erneut anzeigen können.
 *  - Jeder Link hat eine Obergrenze (Pflicht) und eine eigene Drossel. Wer einen Link weitergibt oder verliert, kann
 *    damit höchstens diesen Link füllen; erfundene Einträge lassen sich stornieren.
 *  - Keine IP-Adressen in der App: Drossel je Link über die Zahl der Bestätigungen, Formular-Marke einmal verwendbar.
 */
class LinkDienst {
	public const TOKEN = '/^[A-Za-z0-9]{32}$/D';
	public const MAX_STANDARD = 100;
	public const MAX_GRENZE = 100000;
	/** Vorgaben und Obergrenzen der Drossel je Link (Absendungen in 10 Minuten bzw. je Tag) */
	public const DROSSEL_10_MIN = 30;
	public const DROSSEL_TAG = 200;
	public const DROSSEL_10_MIN_GRENZE = 500;
	public const DROSSEL_TAG_GRENZE = 5000;
	public const MARKE_SEKUNDEN = 4 * 3600;

	public function __construct(
		private IDBConnection $db,
		private ICrypto $crypto,
		private ISecureRandom $zufall,
		private IConfig $config,
		private IURLGenerator $url,
		private ITimeFactory $zeit,
		private INotificationManager $hinweise,
		private LoggerInterface $logger,
		private Zugriff $zugriff,
	) {
	}

	public static function tokenHash(string $token): string {
		return hash('sha256', "nh-unterweisung-link-v1\n" . $token);
	}

	/** @return list<array<string, mixed>> Links eines Inhalts für Verwaltende (mit Adresse) */
	public function liste(int $inhaltId): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_link')->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT)))->orderBy('id');
		return array_map(fn (array $z): array => $this->anzeige($z), Zeile::alle($q->executeQuery()));
	}

	/**
	 * @param array<string, mixed> $z
	 * @return array<string, mixed>
	 */
	private function anzeige(array $z): array {
		try {
			$token = $this->crypto->decrypt(Zeile::str($z, 'token_geheim'));
		} catch (\Throwable) {
			$token = null; // Nextcloud-Geheimnis gewechselt: Link bleibt gültig, ist aber nicht mehr anzeigbar
		}
		return [
			'id' => Zeile::int($z, 'id'),
			'inhalt_id' => Zeile::int($z, 'inhalt_id'),
			'bezeichnung' => Zeile::str($z, 'bezeichnung'),
			'zusatz_frage' => Zeile::strOderNull($z, 'zusatz_frage'),
			'gueltig_bis' => Zeile::intOderNull($z, 'gueltig_bis'),
			'max_teilnahmen' => Zeile::int($z, 'max_teilnahmen'),
			'teilnahmen' => Zeile::int($z, 'teilnahmen'),
			'drossel_10min' => Zeile::int($z, 'drossel_10min'),
			'drossel_tag' => Zeile::int($z, 'drossel_tag'),
			'drossel_gemeldet' => Zeile::strOderNull($z, 'drossel_gemeldet'),
			'aktiv' => Zeile::int($z, 'aktiv') === 1,
			'adresse' => $token !== null && preg_match(self::TOKEN, $token) === 1 ? $this->adresse($token) : null,
			'erstellt' => Zeile::int($z, 'erstellt'),
		];
	}

	public function adresse(string $token): string {
		return $this->url->linkToRouteAbsolute(Application::APP_ID . '.teilnahme.seite', ['token' => $token]);
	}

	/** @param array<array-key, mixed> $e */
	public function anlegen(int $inhaltId, array $e, string $uid): int {
		$w = $this->eingabe($e, null);
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*', 'n'))->from('uw_link')->where($q->expr()->eq('inhalt_id', $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT)));
		if (Zeile::int(Zeile::eine($q->executeQuery()) ?? [], 'n') >= 50) {
			throw Fehler::konflikt('zu_viele_links');
		}
		$token = $this->zufall->generate(32, ISecureRandom::CHAR_ALPHANUMERIC);
		$q = $this->db->getQueryBuilder();
		$q->insert('uw_link')->values([
			'inhalt_id' => $q->createNamedParameter($inhaltId, IQueryBuilder::PARAM_INT),
			'token_hash' => $q->createNamedParameter(self::tokenHash($token)),
			'token_geheim' => $q->createNamedParameter($this->crypto->encrypt($token)),
			'bezeichnung' => $q->createNamedParameter($w['bezeichnung']),
			'zusatz_frage' => $q->createNamedParameter($w['zusatz_frage']),
			'gueltig_bis' => $q->createNamedParameter($w['gueltig_bis'], IQueryBuilder::PARAM_INT),
			'max_teilnahmen' => $q->createNamedParameter($w['max_teilnahmen'], IQueryBuilder::PARAM_INT),
			'teilnahmen' => $q->createNamedParameter(0, IQueryBuilder::PARAM_INT),
			'drossel_10min' => $q->createNamedParameter($w['drossel_10min'], IQueryBuilder::PARAM_INT),
			'drossel_tag' => $q->createNamedParameter($w['drossel_tag'], IQueryBuilder::PARAM_INT),
			'aktiv' => $q->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			'erstellt_von' => $q->createNamedParameter($uid),
			'erstellt' => $q->createNamedParameter($this->zeit->getTime(), IQueryBuilder::PARAM_INT),
		])->executeStatement();
		return $q->getLastInsertId();
	}

	/**
	 * Eingaben prüfen. Fehlende Werte: Obergrenze 100, Drossel 30 je 10 Minuten und 200 je Tag (bei $alt: der alte Wert).
	 * Das Ablaufdatum wird nur geprüft, wenn es sich ändert (ein abgelaufener Link bleibt umbenenn- und abschaltbar).
	 *
	 * @param array<array-key, mixed> $e
	 * @param array<string, mixed>|null $alt
	 * @return array{bezeichnung: string, zusatz_frage: ?string, gueltig_bis: ?int, max_teilnahmen: int, drossel_10min: int, drossel_tag: int}
	 */
	public function eingabe(array $e, ?array $alt): array {
		$bez = Daten::kurz(is_string($e['bezeichnung'] ?? null) ? $e['bezeichnung'] : '', 'bezeichnung', 100);
		$frage = Daten::kurz(is_string($e['zusatz_frage'] ?? null) ? $e['zusatz_frage'] : '', 'zusatz_frage', 60);
		$bis = array_key_exists('gueltig_bis', $e) ? $e['gueltig_bis'] : ($alt === null ? null : Zeile::intOderNull($alt, 'gueltig_bis'));
		$max = $e['max_teilnahmen'] ?? ($alt === null ? self::MAX_STANDARD : Zeile::int($alt, 'max_teilnahmen'));
		$d10 = $e['drossel_10min'] ?? ($alt === null ? self::DROSSEL_10_MIN : Zeile::int($alt, 'drossel_10min'));
		$dTag = $e['drossel_tag'] ?? ($alt === null ? self::DROSSEL_TAG : Zeile::int($alt, 'drossel_tag'));
		$jetzt = $this->zeit->getTime();
		$bisGeaendert = $alt === null || $bis !== Zeile::intOderNull($alt, 'gueltig_bis');
		if ($bez === '' || ($bis !== null && (!is_int($bis) || ($bisGeaendert && ($bis < $jetzt - 86400 || $bis > $jetzt + 3 * 366 * 86400))))
			|| !is_int($max) || $max < 1 || $max > self::MAX_GRENZE
			|| !is_int($d10) || $d10 < 1 || $d10 > self::DROSSEL_10_MIN_GRENZE
			|| !is_int($dTag) || $dTag < $d10 || $dTag > self::DROSSEL_TAG_GRENZE) {
			throw Fehler::ungueltig('link');
		}
		return ['bezeichnung' => $bez, 'zusatz_frage' => $frage === '' ? null : $frage, 'gueltig_bis' => $bis, 'max_teilnahmen' => $max, 'drossel_10min' => $d10, 'drossel_tag' => $dTag];
	}

	/** @param array<array-key, mixed> $e */
	public function aendern(int $linkId, array $e): void {
		$z = $this->zeile($linkId);
		$w = $this->eingabe($e + ['bezeichnung' => Zeile::str($z, 'bezeichnung'), 'zusatz_frage' => Zeile::strOderNull($z, 'zusatz_frage') ?? ''], $z);
		$aktiv = ($e['aktiv'] ?? (Zeile::int($z, 'aktiv') === 1)) === true;
		$q = $this->db->getQueryBuilder();
		$q->update('uw_link')
			->set('bezeichnung', $q->createNamedParameter($w['bezeichnung']))
			->set('zusatz_frage', $q->createNamedParameter($w['zusatz_frage']))
			->set('gueltig_bis', $q->createNamedParameter($w['gueltig_bis'], IQueryBuilder::PARAM_INT))
			->set('max_teilnahmen', $q->createNamedParameter($w['max_teilnahmen'], IQueryBuilder::PARAM_INT))
			->set('drossel_10min', $q->createNamedParameter($w['drossel_10min'], IQueryBuilder::PARAM_INT))
			->set('drossel_tag', $q->createNamedParameter($w['drossel_tag'], IQueryBuilder::PARAM_INT))
			->set('aktiv', $q->createNamedParameter($aktiv ? 1 : 0, IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** Löschen nur, solange keine Bestätigung auf den Link verweist (auch keine stornierte); sonst abschalten. */
	public function loeschen(int $linkId): void {
		$this->zeile($linkId);
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*', 'n'))->from('uw_bestaetigung')->where($q->expr()->eq('link_id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)));
		if (Zeile::int(Zeile::eine($q->executeQuery()) ?? [], 'n') > 0) {
			throw Fehler::konflikt('hat_teilnahmen');
		}
		$q = $this->db->getQueryBuilder();
		$q->delete('uw_link')->where($q->expr()->eq('id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** @return array<string, mixed> */
	public function zeile(int $linkId): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_link')->where($q->expr()->eq('id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)));
		$z = Zeile::eine($q->executeQuery());
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * Link zu einem Token (nur gültige, aktive Links). Der Vergleich läuft über den Hash im eindeutigen Index.
	 *
	 * @return array<string, mixed>
	 */
	public function ausToken(string $token): array {
		if (preg_match(self::TOKEN, $token) !== 1) {
			throw Fehler::nichtGefunden();
		}
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from('uw_link')->where($q->expr()->eq('token_hash', $q->createNamedParameter(self::tokenHash($token))));
		$z = Zeile::eine($q->executeQuery());
		if ($z === null || !hash_equals(Zeile::str($z, 'token_hash'), self::tokenHash($token))) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * Grund, warum über diesen Link gerade niemand teilnehmen kann, sonst null.
	 *
	 * @param array<string, mixed> $link
	 */
	public function sperrgrund(array $link): ?string {
		if (Zeile::int($link, 'aktiv') !== 1) {
			return 'aus';
		}
		$bis = Zeile::intOderNull($link, 'gueltig_bis');
		if ($bis !== null && $this->zeit->getTime() > $bis) {
			return 'abgelaufen';
		}
		$max = Zeile::int($link, 'max_teilnahmen');
		if ($max > 0 && Zeile::int($link, 'teilnahmen') >= $max) {
			return 'voll';
		}
		return null;
	}

	/**
	 * Zähler neu zählen: Teilnahmen über den Link ohne stornierte, in einer einzigen Anweisung (kein Lesen und Schreiben
	 * in zwei Schritten). Nach jeder Teilnahme und jedem Storno; wer zuletzt zählt, sieht alle fertigen Einträge.
	 * Geprüft wird die Obergrenze vorher (sperrgrund); gleichzeitige Absendungen können sie um wenige Einträge
	 * überschreiten, das ist gewollt einfacher als eine Sperre.
	 */
	public function teilnahmenZaehlen(int $linkId): void {
		$q = $this->db->getQueryBuilder();
		$sub = $this->db->getQueryBuilder();
		$sub->select($sub->func()->count('b.id'))->from('uw_bestaetigung', 'b')
			->where($sub->expr()->eq('b.link_id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($sub->expr()->eq('b.art', $q->createNamedParameter('link')))
			->andWhere('NOT EXISTS (' . $this->db->getQueryBuilder()->select('s.id')->from('uw_bestaetigung', 's')->where('s.bezug = b.seq')->getSQL() . ')');
		$q->update('uw_link')->set('teilnahmen', $q->createFunction('(' . $sub->getSQL() . ')'))
			->where($q->expr()->eq('id', $q->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/**
	 * Drossel je Link (ohne IP, ohne Cache) mit den Werten des Links. true = Absendung erlaubt. Greift sie, bekommt die
	 * Person, die den Link angelegt hat, einmal am Tag eine Benachrichtigung; darf sie nicht mehr verwalten (oder gibt
	 * es sie nicht mehr), bekommen sie die Nextcloud-Admins.
	 *
	 * @param array<string, mixed> $link
	 */
	public function drossel(array $link, BestaetigungDienst $b): bool {
		$linkId = Zeile::int($link, 'id');
		$jetzt = $this->zeit->getTime();
		$ok = $b->ueberLinkSeit($linkId, $jetzt - 600) < max(1, Zeile::int($link, 'drossel_10min'))
			&& $b->ueberLinkSeit($linkId, $jetzt - 86400) < max(1, Zeile::int($link, 'drossel_tag'));
		if (!$ok) {
			$this->drosselMelden($link);
		}
		return $ok;
	}

	/** @param array<string, mixed> $link */
	private function drosselMelden(array $link): void {
		$tag = gmdate('Y-m-d', $this->zeit->getTime());
		$q = $this->db->getQueryBuilder();
		$q->update('uw_link')->set('drossel_gemeldet', $q->createNamedParameter($tag))
			->where($q->expr()->eq('id', $q->createNamedParameter(Zeile::int($link, 'id'), IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->orX($q->expr()->isNull('drossel_gemeldet'), $q->expr()->neq('drossel_gemeldet', $q->createNamedParameter($tag))));
		if ($q->executeStatement() !== 1) {
			return;
		}
		$uid = Zeile::str($link, 'erstellt_von');
		$an = $uid !== '' && $this->zugriff->aktiv($uid) && $this->zugriff->istVerwalter($uid) ? [$uid] : $this->zugriff->admins();
		foreach ($an as $empfaenger) {
			try {
				$n = $this->hinweise->createNotification();
				$n->setApp(Application::APP_ID)->setUser($empfaenger)->setDateTime(new \DateTime('@' . $this->zeit->getTime()))
					->setObject(Hinweise::OBJEKT_LINK, (string)Zeile::int($link, 'id'))->setSubject('drossel');
				$this->hinweise->notify($n);
			} catch (\Throwable $e) {
				// Nextcloud hängt an jede Logzeile selbst Adresse und IP der laufenden Anfrage (hier: der öffentliche Link)
				$this->logger->warning('Benachrichtigung zur Link-Drossel fehlgeschlagen: ' . $e::class, ['app' => Application::APP_ID]);
			}
		}
	}

	/**
	 * Formular-Marke, zustandslos: Zeit, Zufall und HMAC über Link, Fassung und Zeit mit einem aus dem Nextcloud-Geheimnis
	 * abgeleiteten Schlüssel. 4 Stunden gültig, zugleich CSRF-Schutz (ohne Sitzung). Einmaligkeit: Der Hash der Marke
	 * steht eindeutig an der Bestätigung (uw_bestaetigung.marke).
	 */
	public function markeNeu(int $linkId, int $version): string {
		$ts = (string)$this->zeit->getTime();
		$zufall = $this->zufall->generate(16, ISecureRandom::CHAR_ALPHANUMERIC);
		return $ts . '.' . $zufall . '.' . $this->mac($linkId, $version, $ts, $zufall);
	}

	/** @return string|null Hash der Marke (für die Bestätigung) oder null, wenn sie nicht passt oder abgelaufen ist */
	public function markePruefen(string $marke, int $linkId, int $version): ?string {
		if (preg_match('/^(\d{10})\.([A-Za-z0-9]{16})\.([0-9a-f]{64})$/D', $marke, $m) !== 1) {
			return null;
		}
		$alter = $this->zeit->getTime() - (int)$m[1];
		if ($alter < -60 || $alter > self::MARKE_SEKUNDEN || !hash_equals($this->mac($linkId, $version, $m[1], $m[2]), $m[3])) {
			return null;
		}
		return hash('sha256', $marke);
	}

	private function mac(int $linkId, int $version, string $ts, string $zufall): string {
		$schluessel = hash_hmac('sha256', 'nh-unterweisung-marke-v1', $this->config->getSystemValueString('secret', ''), true);
		return hash_hmac('sha256', $linkId . "\n" . $version . "\n" . $ts . "\n" . $zufall, $schluessel);
	}
}
