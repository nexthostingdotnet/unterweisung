<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Service;

use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\InhaltDienst;
use PHPUnit\Framework\TestCase;

/** Vergleich Entwurf gegen veröffentlichte Fassung: dieselbe Form wie beim Veröffentlichen. */
class InhaltFassungTest extends TestCase {
	/** @return array<string, mixed> */
	private static function entwurf(): array {
		return [
			'standard' => 'de',
			'sprachen' => [
				'de' => [
					'titel' => 'Passwörter',
					'einleitung' => 'Warum.',
					'abschnitte' => [['titel' => 'Regeln', 'text' => 'Mindestens 12 Zeichen.']],
					'quiz' => [['frage' => 'Wie lang?', 'antworten' => ['6', '12'], 'richtig' => [1]]],
				],
			],
		];
	}

	public function testFrischVeroeffentlichterEntwurfWeichtNichtAb(): void {
		$entwurf = self::entwurf();
		// So landet der Entwurf beim Veröffentlichen in der Fassung (streng) ...
		$fassung = InhaltDienst::fassungsInhalt($entwurf, 80, true);
		// ... und so wird er danach für den Vergleich normalisiert.
		$this->assertSame(Daten::kanonisch($fassung), Daten::kanonisch(InhaltDienst::fassungsInhalt($entwurf, 80)));
		// Der rohe Entwurf hat kein quiz_mindest und wich deshalb fälschlich ab.
		$this->assertNotSame(Daten::kanonisch($fassung), Daten::kanonisch($entwurf));
	}

	public function testAenderungAnTextOderBestehensgrenzeWirdErkannt(): void {
		$fassung = Daten::kanonisch(InhaltDienst::fassungsInhalt(self::entwurf(), 80, true));
		$anders = self::entwurf();
		$anders['sprachen']['de']['einleitung'] = 'Etwas anderes.';
		$this->assertNotSame($fassung, Daten::kanonisch(InhaltDienst::fassungsInhalt($anders, 80)));
		$this->assertNotSame($fassung, Daten::kanonisch(InhaltDienst::fassungsInhalt(self::entwurf(), 60)));
	}
}
