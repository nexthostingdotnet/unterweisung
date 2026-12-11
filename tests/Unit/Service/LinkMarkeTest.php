<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Service;

use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\LinkDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Notification\IManager as INotificationManager;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** Formular-Marke der Teilnahme ohne Konto (CSRF-Ersatz ohne Sitzung) und Token-Regeln. */
class LinkMarkeTest extends TestCase {
	private int $jetzt = 1_800_000_000;

	private function dienst(string $geheimnis = 'geheim-1'): LinkDienst {
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturnCallback(fn (): int => $this->jetzt);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(static fn (string $k, string $d = ''): string => $k === 'secret' ? $geheimnis : $d);
		$zufall = $this->createMock(ISecureRandom::class);
		$zufall->method('generate')->willReturnCallback(static fn (int $n): string => substr(str_repeat(bin2hex(random_bytes(16)), 4), 0, $n));
		return new LinkDienst($this->createMock(IDBConnection::class), $this->createMock(ICrypto::class), $zufall, $config, $this->createMock(IURLGenerator::class), $zeit,
			$this->createMock(INotificationManager::class), $this->createMock(LoggerInterface::class), $this->createMock(Zugriff::class));
	}

	public function testMarkePasstNurZuLinkUndFassung(): void {
		$d = $this->dienst();
		$m = $d->markeNeu(5, 2);
		$this->assertSame(hash('sha256', $m), $d->markePruefen($m, 5, 2));
		$this->assertNull($d->markePruefen($m, 6, 2));
		$this->assertNull($d->markePruefen($m, 5, 3));
		$this->assertNull($this->dienst('anderes-geheimnis')->markePruefen($m, 5, 2));
	}

	public function testMarkeLaeuftAb(): void {
		$d = $this->dienst();
		$m = $d->markeNeu(5, 2);
		$this->jetzt += LinkDienst::MARKE_SEKUNDEN - 1;
		$this->assertNotNull($d->markePruefen($m, 5, 2));
		$this->jetzt += 2;
		$this->assertNull($d->markePruefen($m, 5, 2));
	}

	public function testVeraenderteMarkeGiltNicht(): void {
		$d = $this->dienst();
		$m = $d->markeNeu(5, 2);
		[$ts, $z, $mac] = explode('.', $m);
		$this->assertNull($d->markePruefen(($ts + 1) . '.' . $z . '.' . $mac, 5, 2));
		$this->assertNull($d->markePruefen($ts . '.' . strrev($z) . '.' . $mac, 5, 2));
		$this->assertNull($d->markePruefen($m . "\n", 5, 2));
		$this->assertNull($d->markePruefen('', 5, 2));
		$this->assertNull($d->markePruefen(str_repeat('a', 5000), 5, 2));
	}

	public function testTokenHashUndFormat(): void {
		$this->assertSame(hash('sha256', "nh-unterweisung-link-v1\nAbc"), LinkDienst::tokenHash('Abc'));
		$this->assertSame(1, preg_match(LinkDienst::TOKEN, str_repeat('aB3', 10) . 'xy'));
		$this->assertSame(0, preg_match(LinkDienst::TOKEN, str_repeat('a', 31)));
		$this->assertSame(0, preg_match(LinkDienst::TOKEN, str_repeat('a', 31) . '-'));
		$this->assertSame(0, preg_match(LinkDienst::TOKEN, str_repeat('a', 32) . "\n"));
		$this->expectException(Fehler::class);
		$this->dienst()->ausToken('../../etc/passwd');
	}

	public function testSperrgrund(): void {
		$d = $this->dienst();
		$this->assertNull($d->sperrgrund(['aktiv' => 1, 'gueltig_bis' => null, 'max_teilnahmen' => 0, 'teilnahmen' => 99]));
		$this->assertSame('aus', $d->sperrgrund(['aktiv' => 0, 'gueltig_bis' => null, 'max_teilnahmen' => 0, 'teilnahmen' => 0]));
		$this->assertSame('abgelaufen', $d->sperrgrund(['aktiv' => 1, 'gueltig_bis' => $this->jetzt - 1, 'max_teilnahmen' => 0, 'teilnahmen' => 0]));
		$this->assertSame('voll', $d->sperrgrund(['aktiv' => '1', 'gueltig_bis' => null, 'max_teilnahmen' => '10', 'teilnahmen' => '10']));
	}

	/** Obergrenze ist Pflicht (Vorgabe 100), Drossel je Link mit Vorgaben und Grenzen (PRUEFUNG-UNTERWEISUNG-1, Befund 1). */
	public function testEingabeVorgabenUndGrenzen(): void {
		$d = $this->dienst();
		$w = $d->eingabe(['bezeichnung' => 'Werkstor'], null);
		$this->assertSame(LinkDienst::MAX_STANDARD, $w['max_teilnahmen']);
		$this->assertSame(LinkDienst::DROSSEL_10_MIN, $w['drossel_10min']);
		$this->assertSame(LinkDienst::DROSSEL_TAG, $w['drossel_tag']);
		foreach ([['max_teilnahmen' => 0], ['max_teilnahmen' => 100001], ['drossel_10min' => 0], ['drossel_10min' => 501],
			['drossel_10min' => 50, 'drossel_tag' => 40], ['drossel_tag' => 5001]] as $falsch) {
			try {
				$d->eingabe(['bezeichnung' => 'Werkstor'] + $falsch, null);
				$this->fail('angenommen: ' . json_encode($falsch));
			} catch (Fehler $e) {
				$this->assertSame('link', $e->kuerzel);
			}
		}
		$w = $d->eingabe(['bezeichnung' => 'Fest', 'max_teilnahmen' => 400, 'drossel_10min' => 200, 'drossel_tag' => 1000], null);
		$this->assertSame([400, 200, 1000], [$w['max_teilnahmen'], $w['drossel_10min'], $w['drossel_tag']]);
	}

	/** Ein längst abgelaufener Link bleibt änderbar (umbenennen, abschalten), solange das Datum gleich bleibt. */
	public function testAbgelaufenerLinkBleibtAenderbar(): void {
		$d = $this->dienst();
		$alt = ['bezeichnung' => 'Alt', 'gueltig_bis' => $this->jetzt - 30 * 86400, 'max_teilnahmen' => 100, 'drossel_10min' => 30, 'drossel_tag' => 200];
		$w = $d->eingabe(['bezeichnung' => 'Neu', 'gueltig_bis' => $this->jetzt - 30 * 86400], $alt);
		$this->assertSame('Neu', $w['bezeichnung']);
		$this->expectException(Fehler::class);
		$d->eingabe(['bezeichnung' => 'Neu', 'gueltig_bis' => $this->jetzt - 20 * 86400], $alt);
	}
}
