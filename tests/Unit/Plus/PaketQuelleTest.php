<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Plus;

use OCA\Unterweisung\Plus\PaketQuelle;
use PHPUnit\Framework\TestCase;

/** Schemaprüfung der Inhaltspakete; im Monorepo zusätzlich gegen die echten Paketdateien des Lizenzservers. */
class PaketQuelleTest extends TestCase {
	/** @return array<string, mixed> */
	private static function gut(): array {
		return [
			'norm' => ['DSGVO Art. 5'],
			'hinweis' => ['de' => 'Hinweis'],
			'zusammenfassung' => ['de' => 'Kurz', 'en' => 'Short'],
			'sprachen' => [
				'de' => ['titel' => 'T', 'einleitung' => 'E', 'abschnitte' => [['titel' => 'A', 'text' => 'B']], 'quiz' => [['frage' => 'F?', 'antworten' => ['a', 'b'], 'richtig' => [0]]]],
				'en' => ['titel' => 'T', 'einleitung' => 'E', 'abschnitte' => [], 'quiz' => []],
			],
		];
	}

	public function testGutesPaket(): void {
		$this->assertTrue((new PaketQuelle())->inhaltPruefen('datenschutz', self::gut()));
	}

	public function testSchlechtePakete(): void {
		$q = new PaketQuelle();
		$this->assertFalse($q->inhaltPruefen('fremd', self::gut()), 'unbekanntes Paket');
		$this->assertFalse($q->inhaltPruefen('datenschutz', ['extra' => 1] + self::gut()), 'unbekannter Schlüssel');
		$x = self::gut();
		$x['hinweis'] = ['../x' => 'a'];
		$this->assertFalse($q->inhaltPruefen('datenschutz', $x), 'Sprache');
		$x = self::gut();
		$x['sprachen']['de']['quiz'][0]['richtig'] = [9];
		$this->assertFalse($q->inhaltPruefen('datenschutz', $x), 'Quiz');
		$x = self::gut();
		$x['sprachen']['de']['titel'] = '';
		$this->assertFalse($q->inhaltPruefen('datenschutz', $x), 'Titel');
		$x = self::gut();
		$x['norm'] = 'kein Array';
		$this->assertFalse($q->inhaltPruefen('datenschutz', $x), 'Norm');
	}

	public function testEchtePaketeDesLizenzservers(): void {
		$ordner = __DIR__ . '/../../../../../lizenz-server/src/inhalte/unterweisung';
		if (!is_dir($ordner)) {
			$this->markTestSkipped('nur im Monorepo');
		}
		$q = new PaketQuelle();
		$gesehen = [];
		foreach (glob($ordner . '/*/*.json') ?: [] as $datei) {
			$d = json_decode((string)file_get_contents($datei), true, 32);
			$this->assertIsArray($d, $datei);
			$this->assertIsArray($d['inhalt'] ?? null, $datei);
			$this->assertTrue($q->inhaltPruefen((string)$d['paket'], $d['inhalt']), $datei);
			$this->assertSame(['de', 'en', 'pl', 'fr', 'it', 'es', 'nl', 'da'], array_keys($d['inhalt']['sprachen']), $datei);
			$gesehen[(string)$d['paket']] = true;
		}
		$this->assertSame(array_keys(PaketQuelle::PAKETE), array_keys(array_intersect_key(PaketQuelle::PAKETE, $gesehen)));
	}
}
