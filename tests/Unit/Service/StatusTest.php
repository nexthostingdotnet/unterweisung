<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Service;

use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\InhaltDienst;
use OCA\Unterweisung\Service\StatusDienst;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase {
	private const TAG = 86400;

	private function dienst(int $jetzt): StatusDienst {
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn($jetzt);
		return new StatusDienst(
			$this->createMock(IDBConnection::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(InhaltDienst::class),
			$this->createMock(BestaetigungDienst::class),
			$zeit,
			$this->createMock(ICacheFactory::class),
		);
	}

	public function testOffenAbZuweisungUndUeberfaelligNachFrist(): void {
		$start = 1_700_000_000;
		$s = $this->dienst($start + 5 * self::TAG)->berechnen(1, $start, $start, 12, 14, null);
		$this->assertSame('offen', $s['status']);
		$this->assertSame($start + 14 * self::TAG, $s['frist_bis']);
		$s = $this->dienst($start + 15 * self::TAG)->berechnen(1, $start, $start, 12, 14, null);
		$this->assertSame('ueberfaellig', $s['status']);
	}

	public function testFaelligFruehestensMitVeroeffentlichung(): void {
		$zuweisung = 1_700_000_000;
		$veroeffentlicht = $zuweisung + 10 * self::TAG;
		$s = $this->dienst($veroeffentlicht + self::TAG)->berechnen(1, $veroeffentlicht, $zuweisung, 0, 14, null);
		$this->assertSame($veroeffentlicht, $s['faellig_ab']);
	}

	public function testErledigtBisZurWiederholung(): void {
		$start = 1_700_000_000;
		$letzte = ['zeit' => $start + self::TAG, 'version' => 3, 'seq' => 9];
		$s = $this->dienst($start + 100 * self::TAG)->berechnen(3, $start, $start, 12, 14, $letzte);
		$this->assertSame('erledigt', $s['status']);
		$this->assertSame(StatusDienst::monateSpaeter($start + self::TAG, 12), $s['naechste']);
		// nach 12 Monaten wieder offen
		$s = $this->dienst($start + 370 * self::TAG)->berechnen(3, $start, $start, 12, 14, $letzte);
		$this->assertSame('offen', $s['status']);
		// ohne Wiederholung bleibt es erledigt
		$s = $this->dienst($start + 3000 * self::TAG)->berechnen(3, $start, $start, 0, 14, $letzte);
		$this->assertSame('erledigt', $s['status']);
	}

	public function testNeueFassungMachtWiederOffen(): void {
		$start = 1_700_000_000;
		$letzte = ['zeit' => $start + self::TAG, 'version' => 2, 'seq' => 9];
		$neu = $start + 20 * self::TAG;
		$s = $this->dienst($neu + self::TAG)->berechnen(3, $neu, $start, 12, 14, $letzte);
		$this->assertSame('offen', $s['status']);
		$this->assertSame($neu, $s['faellig_ab']);
		$this->assertSame(2, $s['letzte_version']);
	}

	public function testMonateSpaeterAmMonatsende(): void {
		$this->assertSame(gmmktime(0, 0, 0, 3, 3, 2027), StatusDienst::monateSpaeter(gmmktime(0, 0, 0, 1, 31, 2027), 1));
		$this->assertSame(gmmktime(12, 0, 0, 12, 11, 2027), StatusDienst::monateSpaeter(gmmktime(12, 0, 0, 12, 11, 2026), 12));
	}
}
