<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Service;

use OCA\Unterweisung\Service\ExportDienst;
use PHPUnit\Framework\TestCase;

/** CSV-Zellen dürfen in Tabellenprogrammen nichts ausführen (Namen kommen auch von Personen ohne Konto). */
class ExportTest extends TestCase {
	public function testFormelnWerdenEntschaerft(): void {
		$this->assertSame('"\'=HYPERLINK(""http://x"")"', ExportDienst::zelle('=HYPERLINK("http://x")'));
		$this->assertSame('"\'+1"', ExportDienst::zelle('+1'));
		$this->assertSame('"\'-1+2"', ExportDienst::zelle('-1+2'));
		$this->assertSame('"\'@SUM(A1)"', ExportDienst::zelle('@SUM(A1)'));
		$this->assertSame('"\'|cmd"', ExportDienst::zelle('|cmd'));
		$this->assertSame('"Zeile 1 Zeile 2"', ExportDienst::zelle("Zeile 1\nZeile 2"));
		$this->assertSame('"-5"', ExportDienst::zelle(-5));
		$this->assertSame('""', ExportDienst::zelle(null));
		$this->assertSame('"Anna ""A"" B"', ExportDienst::zelle('Anna "A" B'));
	}
}
