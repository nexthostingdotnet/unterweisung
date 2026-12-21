<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Service;

use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\Fehler;
use PHPUnit\Framework\TestCase;

class DatenTest extends TestCase {
	/** Dieselbe Zerlegung wie bloecke() in src/texte.ts: Die öffentliche Seite zeigt Listen wie die App. */
	public function testBloecke(): void {
		$this->assertSame([], Daten::bloecke(''));
		$this->assertSame([
			['art' => 'absatz', 'text' => "Zeile 1\nZeile 2"],
			['art' => 'liste', 'punkte' => ['eins', 'zwei', 'drei']],
			['art' => 'absatz', 'text' => 'Ende - kein Punkt'],
		], Daten::bloecke("Zeile 1\nZeile 2\n- eins\n– zwei\n• drei\nEnde - kein Punkt"));
	}

	/** @return array<string, mixed> */
	private static function beispiel(): array {
		return [
			'standard' => 'de',
			'sprachen' => [
				'de' => [
					'titel' => 'Passwörter',
					'einleitung' => "Warum gute Passwörter wichtig sind.\nZweite Zeile.",
					'abschnitte' => [['titel' => 'Regeln', 'text' => 'Mindestens 12 Zeichen.']],
					'quiz' => [
						['frage' => 'Wie lang?', 'antworten' => ['6', '12'], 'richtig' => [1]],
						['frage' => 'Was gilt?', 'antworten' => ['A', 'B', 'C'], 'richtig' => [2, 0]],
					],
				],
				'en' => ['titel' => 'Passwords', 'einleitung' => 'Why.', 'abschnitte' => [], 'quiz' => []],
			],
		];
	}

	public function testPruefenNormalisiert(): void {
		$d = Daten::pruefen(self::beispiel(), true);
		$this->assertSame('de', $d['standard']);
		$this->assertSame(['de', 'en'], array_keys($d['sprachen']));
		$this->assertSame([0, 2], $d['sprachen']['de']['quiz'][1]['richtig']);
		$this->assertNull($d['datei']);
		$this->assertNull($d['paket']);
	}

	public function testUnbekannteSpracheWirdAbgelehnt(): void {
		$x = self::beispiel();
		$x['sprachen']['../de'] = $x['sprachen']['de'];
		$this->expectException(Fehler::class);
		Daten::pruefen($x);
	}

	public function testRichtigeAntwortMussEsGeben(): void {
		$x = self::beispiel();
		$x['sprachen']['de']['quiz'][0]['richtig'] = [5];
		$this->expectException(Fehler::class);
		Daten::pruefen($x);
	}

	public function testDateiNurMitErlaubtemTyp(): void {
		$x = self::beispiel();
		$x['datei'] = ['name' => 'a.html', 'mime' => 'text/html', 'hash' => str_repeat('a', 64), 'groesse' => 3];
		$this->expectException(Fehler::class);
		Daten::pruefen($x);
	}

	public function testKurzEntferntSteuerzeichen(): void {
		$this->assertSame('Max Muster', Daten::kurz("  Max\u{202E}\u{0007} \n Muster ", 'name'));
		$this->expectException(Fehler::class);
		Daten::kurz(str_repeat('x', 101), 'name', 100);
	}

	public function testKanonischIstUnabhaengigVonDerReihenfolge(): void {
		$this->assertSame(Daten::kanonisch(['b' => 1, 'a' => ['y' => 2, 'x' => [3, 1]]]), Daten::kanonisch(['a' => ['x' => [3, 1], 'y' => 2], 'b' => 1]));
		$this->assertSame('{"a":{"x":[3,1],"y":2},"b":1}', Daten::kanonisch(['b' => 1, 'a' => ['y' => 2, 'x' => [3, 1]]]));
	}

	public function testOhneLoesungVerraetNichts(): void {
		$d = Daten::pruefen(self::beispiel());
		$o = Daten::ohneLoesung($d['sprachen']['de']);
		$this->assertStringNotContainsString('richtig', (string)json_encode($o));
		$this->assertFalse($o['quiz'][0]['mehrfach']);
		$this->assertTrue($o['quiz'][1]['mehrfach']);
	}

	public function testAuswerten(): void {
		$quiz = Daten::pruefen(self::beispiel())['sprachen']['de']['quiz'];
		$this->assertSame(['richtig' => 2, 'gesamt' => 2, 'falsch' => []], Daten::auswerten($quiz, [['1'], ['2', '0']]));
		// Teilmenge der richtigen Antworten zählt nicht, zusätzliche falsche auch nicht
		$this->assertSame(['richtig' => 0, 'gesamt' => 2, 'falsch' => [0, 1]], Daten::auswerten($quiz, [['0'], ['0']]));
		$this->assertSame(1, Daten::auswerten($quiz, ['0' => '1', '1' => ['0', '1', '2']])['richtig']);
		// Unsinn wird ignoriert, keine Warnungen
		$this->assertSame(0, Daten::auswerten($quiz, 'kaputt')['richtig']);
		$this->assertSame(0, Daten::auswerten($quiz, [['99', '-1', 'x']])['richtig']);
	}

	public function testBestanden(): void {
		$this->assertTrue(Daten::bestanden(0, 0, 80));
		$this->assertTrue(Daten::bestanden(4, 5, 80));
		$this->assertFalse(Daten::bestanden(3, 5, 80));
		$this->assertTrue(Daten::bestanden(5, 5, 100));
	}

	public function testSpracheWaehlen(): void {
		$this->assertSame('de', Daten::spracheWaehlen(['de', 'en'], 'de_DE', 'en'));
		$this->assertSame('de_DE', Daten::spracheWaehlen(['de_DE', 'en'], 'de', 'en'));
		$this->assertSame('en', Daten::spracheWaehlen(['de', 'en'], 'pl', 'en'));
		$this->assertSame('de', Daten::spracheWaehlen(['de', 'fr'], 'pl', 'en'));
	}

	/** Namen ohne Konto: keine unsichtbaren Füllzeichen, mindestens zwei Buchstaben, NFC (PRUEFUNG-UNTERWEISUNG-1, Befund 6). */
	public function testNameOhneKonto(): void {
		$this->assertSame('Anna Müller', Daten::name('  Anna   Müller ', 'name'));
		$this->assertSame('李明', Daten::name('李明', 'name'));
		foreach (["\u{3164}\u{3164}", "\u{2800}\u{2800}", "\u{115F}\u{1160}", "\u{FFA0}\u{FFA0}", "A\u{E000}", '12', 'A.', "\u{200B}\u{200B}"] as $falsch) {
			try {
				Daten::name($falsch, 'name');
				$this->fail('angenommen: ' . bin2hex($falsch));
			} catch (Fehler $e) {
				$this->assertSame('name', $e->kuerzel);
			}
		}
		if (class_exists(\Normalizer::class)) {
			// „É“ zerlegt (E + Akzent) und zusammengesetzt ergeben denselben Namen
			$this->assertSame(Daten::name("\u{00C9}mile", 'name'), Daten::name("E\u{0301}mile", 'name'));
		}
	}

	/** Die Bestehensgrenze steht in der veröffentlichten Fassung und damit im Hash (Befund 5). */
	public function testQuizGrenzeInDerFassung(): void {
		$basis = ['sprachen' => ['de' => ['titel' => 'T', 'einleitung' => 'x']]];
		$this->assertArrayNotHasKey('quiz_mindest', Daten::pruefen($basis));
		$this->assertSame(80, Daten::pruefen($basis + ['quiz_mindest' => 80])['quiz_mindest']);
		$this->expectException(Fehler::class);
		Daten::pruefen($basis + ['quiz_mindest' => 101]);
	}
}
