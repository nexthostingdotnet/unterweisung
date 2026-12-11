<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Service;

use OCA\Unterweisung\Lizenz\AnkerSchluessel;
use OCA\Unterweisung\Lizenz\Paket;
use OCA\Unterweisung\Service\BestaetigungDienst;
use OCA\Unterweisung\Service\Daten;
use OCA\Unterweisung\Service\ExportDienst;
use OCA\Unterweisung\Service\InhaltDienst;
use PHPUnit\Framework\TestCase;

/**
 * Hash-Kette der Bestätigungen und das mitgelieferte Prüfskript (vorlagen/nachweis/pruefen.php): Beide müssen genau
 * dieselben Werte rechnen, und das Skript darf ein umgeschriebenes oder unvollständiges Paket nie als belegt melden.
 */
class KetteTest extends TestCase {
	private const SKRIPT = __DIR__ . '/../../../vorlagen/nachweis/pruefen.php';
	/** 2026-12-11 09:00 UTC: Zeit der Einträge; die Test-Anker stammen von 10:00 desselben Tages. */
	private const BASIS = 1796979600;
	/** 2023-11-14 09:00 UTC (für rückdatierte Ketten) */
	private const ALT = 1699952400;

	private string $ordner = '';
	private string $fassungHash = '';
	/** @var array<string, mixed> */
	private array $daten = [];
	private string $dokument = '%PDF-1.4 Testdokument';
	/** @var array{0: string, 1: string}|null öffentlicher/geheimer Testschlüssel */
	private ?array $paar = null;

	protected function tearDown(): void {
		if ($this->ordner !== '' && is_dir($this->ordner)) {
			foreach (['fassungen', 'dokumente'] as $u) {
				foreach (glob($this->ordner . '/' . $u . '/*') ?: [] as $f) {
					unlink($f);
				}
				@rmdir($this->ordner . '/' . $u);
			}
			foreach (glob($this->ordner . '/*') ?: [] as $f) {
				unlink($f);
			}
			rmdir($this->ordner);
		}
	}

	/** @return array{inhalt_id: int, version: int, fassung_hash: string, sprache: string, art: string, uid: ?string, name: string, zusatz: ?string, link_id: ?int, quiz_richtig: ?int, quiz_gesamt: ?int, bezug: ?int} */
	private static function eintrag(string $name, ?string $uid, ?int $link, string $fassung, string $art = '', ?int $bezug = null): array {
		$art = $art !== '' ? $art : ($uid === null ? 'link' : 'konto');
		return [
			'inhalt_id' => 7, 'version' => 2, 'fassung_hash' => $fassung, 'sprache' => 'de', 'art' => $art,
			'uid' => $uid, 'name' => $name, 'zusatz' => $art === 'link' ? 'Lager' : null, 'link_id' => $link,
			'quiz_richtig' => $art === 'link' ? 3 : null, 'quiz_gesamt' => $art === 'link' ? 4 : null, 'bezug' => $bezug,
		];
	}

	public function testKetteHaengtVomVorgaengerAb(): void {
		$e = self::eintrag('Anna', 'anna', null, str_repeat('f', 64));
		$a = BestaetigungDienst::ketteRechnen(BestaetigungDienst::NULL_HASH, 1, $e, 1700000000);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a);
		$this->assertSame($a, BestaetigungDienst::ketteRechnen(BestaetigungDienst::NULL_HASH, 1, $e, 1700000000));
		$this->assertNotSame($a, BestaetigungDienst::ketteRechnen(str_repeat('1', 64), 1, $e, 1700000000));
		$this->assertNotSame($a, BestaetigungDienst::ketteRechnen(BestaetigungDienst::NULL_HASH, 1, ['name' => 'Anne'] + $e, 1700000000));
		$this->assertNotSame($a, BestaetigungDienst::ketteRechnen(BestaetigungDienst::NULL_HASH, 1, $e, 1700000001));
		$this->assertNotSame($a, BestaetigungDienst::ketteRechnen(BestaetigungDienst::NULL_HASH, 1, ['bezug' => 5] + $e, 1700000000));
		// Der Titel steht nicht in der Kette (er ist Teil der Fassung, deren Hash in der Kette steht)
		$this->assertSame($a, BestaetigungDienst::ketteRechnen(BestaetigungDienst::NULL_HASH, 1, ['titel' => 'egal'] + $e, 1700000000));
	}

	/** Die Schlüssel im Prüfskript sind genau die eingebauten Anker-Schlüssel der App. */
	public function testSkriptKenntDieEingebautenSchluessel(): void {
		$text = (string)file_get_contents(self::SKRIPT);
		$this->assertSame(1, preg_match('/const ANKER_SCHLUESSEL = \[(.*?)\];/s', $text, $m));
		preg_match_all("/'(anker-[a-z0-9-]+)' => '([A-Za-z0-9+\\/=]+)'/", $m[1], $paare, PREG_SET_ORDER);
		$im = [];
		foreach ($paare as $p) {
			$im[$p[1]] = $p[2];
		}
		$this->assertSame(AnkerSchluessel::EINGEBAUT, $im);
	}

	public function testStimmigOhneAnkerIstNichtBelegt(): void {
		$this->vorbereiten();
		$this->schreiben($this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), self::eintrag('Bernd "B" <x>', null, 3, $this->fassungHash)]));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(2, $code, $aus);
		$this->assertStringContainsString('In sich stimmig', $aus);
		$this->assertStringContainsString('NICHT verankert', $aus);
	}

	public function testTestschluesselBelegtNichts(): void {
		$this->vorbereiten();
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), self::eintrag('Bernd', null, 3, $this->fassungHash)]);
		$this->schreiben($k, [2]);
		file_put_contents($this->ordner . '/testschluessel.json', (string)json_encode(['anker-test' => $this->paar()[0]]));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(2, $code, $aus);
		$this->assertStringContainsString('Testschlüssel', $aus);
		// eigener Schlüssel in einer alten schluessel.json zählt gar nicht
		unlink($this->ordner . '/testschluessel.json');
		file_put_contents($this->ordner . '/schluessel.json', (string)json_encode(['anker-test' => $this->paar()[0]]));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('ungültig', $aus);
	}

	/** Mit einem (im Test eingesetzten) echten Schlüssel: verankert, und Einträge nach dem Anker werden genannt. */
	public function testVerankertUndNichtGedeckt(): void {
		$this->vorbereiten();
		$k = $this->kette([
			self::eintrag('Anna Ö', 'anna', null, $this->fassungHash),
			self::eintrag('Bernd', null, 3, $this->fassungHash),
			self::eintrag('Carla', 'carla', null, $this->fassungHash),
		]);
		$this->schreiben($k, [2]);
		$this->skriptMitTestschluessel();
		[$code, $aus] = $this->pruefen();
		$this->assertSame(3, $code, $aus);
		$this->assertStringContainsString('nur teilweise verankert. Verankert bis Eintrag 2', $aus);
		$this->assertStringContainsString('Einträge 3 bis 3 sind nicht durch einen Zeitstempel gedeckt', $aus);

		// Anker auf dem letzten Eintrag: alles zeitnah gedeckt (Anker wenige Sekunden nach den Einträgen, wie in echt)
		$this->schreiben($k, [2, 3], '2026-12-11T09:00:05Z');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(0, $code, $aus);
		$this->assertStringContainsString('jeder Eintrag zeitnah', $aus);
		$this->schreiben($k, [2]);

		// alte Einträge umschreiben und die Kette neu rechnen: der Anker passt nicht mehr
		$neu = $this->kette([
			self::eintrag('Anna X', 'anna', null, $this->fassungHash),
			self::eintrag('Bernd', null, 3, $this->fassungHash),
			self::eintrag('Carla', 'carla', null, $this->fassungHash),
		]);
		file_put_contents($this->ordner . '/kette.jsonl', $neu['jsonl']);
		file_put_contents($this->ordner . '/bestaetigungen.csv', $neu['csv']);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('Anker', $aus);
	}

	public function testManipulationenFallenAuf(): void {
		$this->vorbereiten();
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), self::eintrag('Bernd', null, 3, $this->fassungHash)]);
		$this->schreiben($k);

		// Eintrag ändern ohne neu zu rechnen: Kette bricht
		file_put_contents($this->ordner . '/kette.jsonl', str_replace('Anna Ö', 'Anna X', $k['jsonl']));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('Kette bricht', $aus);
		file_put_contents($this->ordner . '/kette.jsonl', $k['jsonl']);

		// Tabelle ändern: weicht von der Kette ab
		file_put_contents($this->ordner . '/bestaetigungen.csv', str_replace('Bernd', 'Berta', $k['csv']));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('weicht von der Kette ab', $aus);
		file_put_contents($this->ordner . '/bestaetigungen.csv', $k['csv']);

		// Dokument austauschen
		file_put_contents($this->ordner . '/dokumente/' . hash('sha256', $this->dokument) . '.pdf', '%PDF-1.4 anderes');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('passt nicht zu seinem Hash', $aus);
		file_put_contents($this->ordner . '/dokumente/' . hash('sha256', $this->dokument) . '.pdf', $this->dokument);

		// Fassung ändern: Hash passt nicht
		file_put_contents($this->ordner . '/fassungen/7-v2.json', str_replace('Zeile 2', 'Zeile 3', (string)file_get_contents($this->ordner . '/fassungen/7-v2.json')));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('Hash passt nicht', $aus);
	}

	/**
	 * Das erfundene Paket aus PRUEFUNG-UNTERWEISUNG-1 (Befund 3): neu gerechnete Kette, Eintrag 2 mit fehlender Fassung,
	 * vertauschtes Dokument, widersprechende Tabelle, leere Anker. Darf nie „stimmig“ ergeben.
	 */
	public function testErfundenesPaketAusDerPruefung(): void {
		$this->vorbereiten();
		$e2 = ['version' => 9] + self::eintrag('Erfunden', null, 3, str_repeat('a', 64));
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), $e2]);
		$this->schreiben($k);
		file_put_contents($this->ordner . '/dokumente/' . hash('sha256', $this->dokument) . '.pdf', '%PDF-1.4 vertauscht');
		file_put_contents($this->ordner . '/bestaetigungen.csv', str_replace('Erfunden', 'Jemand anders', $k['csv']));
		file_put_contents($this->ordner . '/anker.json', '[]');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringNotContainsString('In sich stimmig', $aus);
		$this->assertStringContainsString('fehlt im Paket', $aus);
		$this->assertStringContainsString('passt nicht zu seinem Hash', $aus);
		$this->assertStringContainsString('weicht von der Kette ab', $aus);
	}

	public function testStorno(): void {
		$this->vorbereiten();
		$ok = $this->kette([
			self::eintrag('Anna Ö', 'anna', null, $this->fassungHash),
			self::eintrag('Erfunden', null, 3, $this->fassungHash),
			self::eintrag('Verwalterin', 'chef', 3, $this->fassungHash, 'storno', 2),
		]);
		$this->schreiben($ok);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(2, $code, $aus);
		$this->assertStringContainsString('davon 1 storniert', $aus);

		// Storno auf eine Konto-Bestätigung ist nicht erlaubt
		$falsch = $this->kette([
			self::eintrag('Anna Ö', 'anna', null, $this->fassungHash),
			self::eintrag('Verwalterin', 'chef', null, $this->fassungHash, 'storno', 1),
		]);
		$this->schreiben($falsch);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('Storno ohne gültigen Bezug', $aus);
	}

	/** E5 aus PRUEFUNG-UNTERWEISUNG-2: neu geschriebene, rückdatierte Kette mit heutigem Anker ist nicht „zeitnah verankert“. */
	public function testRueckdatierteKetteMitHeutigemAnker(): void {
		$this->vorbereiten();
		$k = $this->kette([
			self::eintrag('Anna Ö', 'anna', null, $this->fassungHash),
			self::eintrag('Bernd', null, 3, $this->fassungHash),
			self::eintrag('Carla', 'carla', null, $this->fassungHash),
		], self::ALT);
		$this->schreiben($k, [3]);
		$this->skriptMitTestschluessel();
		[$code, $aus] = $this->pruefen();
		$this->assertSame(3, $code, $aus);
		$this->assertStringContainsString('3 Einträge wurden erst mehr als 3 Tage nach ihrer angegebenen Zeit verankert', $aus);
	}

	/** E6: Anker nur auf Eintrag 1, danach frei geschriebene Einträge: nie Rückgabe 0; mit Zeit vor dem Anker: Warnung. */
	public function testAnkerNurAmAnfang(): void {
		$this->vorbereiten();
		$liste = [];
		for ($i = 0; $i < 20; $i++) {
			$liste[] = self::eintrag('Person ' . $i, null, 3, $this->fassungHash);
		}
		$k = $this->kette($liste);
		$this->schreiben($k, [1]);
		$this->skriptMitTestschluessel();
		[$code, $aus] = $this->pruefen();
		$this->assertSame(3, $code, $aus);
		$this->assertStringContainsString('Einträge 2 bis 20 sind nicht durch einen Zeitstempel gedeckt', $aus);
		// Anker aus der Zukunft der Einträge: die ungedeckten Einträge tragen eine Zeit vor dem letzten Anker
		$this->schreiben($k, [1], '2026-12-13T10:00:00Z');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(3, $code, $aus);
		$this->assertStringContainsString('19 Einträge tragen eine Zeit vor einem Anker, der sie noch nicht enthielt (zuerst Eintrag 2)', $aus);
	}

	/** P1: Einträge mit einer Zeit vor einem Anker, der sie noch nicht enthielt, sind rückdatiert: keine Rückgabe 0. */
	public function testRueckdatiertUeberEinenAnkerHinweg(): void {
		$this->vorbereiten();
		$liste = [];
		for ($i = 0; $i < 4; $i++) {
			$liste[] = self::eintrag('Person ' . $i, null, 3, $this->fassungHash);
		}
		$k = $this->kette($liste);
		$this->skriptMitTestschluessel();
		// nur ein Anker am Ende, 2 Tage nach den Einträgen: zeitnah, Rückgabe 0
		$this->schreiben($k, [4], '2026-12-13T09:00:00Z');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(0, $code, $aus);
		$this->assertStringContainsString('Das Paket endet bei Eintrag 4', $aus);
		// Anker 1 deckt Eintrag 2; Einträge 3 und 4 tragen eine Zeit davor, fehlten zu seiner Zeit also noch
		$this->schreiben($k, [2, 4], '2026-12-13T09:00:00Z');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(3, $code, $aus);
		$this->assertStringContainsString('2 Einträge tragen eine Zeit vor einem Anker, der sie noch nicht enthielt (zuerst Eintrag 3)', $aus);
	}

	/** P3: Jede Datei in dokumente/ wird nachgerechnet; eine zweite Datei mit demselben Hash im Namen ist ein Fehler. */
	public function testZweitesDokumentMitGleichemHash(): void {
		$this->vorbereiten();
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash)]);
		file_put_contents($this->ordner . '/dokumente/' . hash('sha256', $this->dokument) . '.zzz', 'anderer Inhalt');
		$this->schreiben($k);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('passt nicht zu seinem Hash', $aus);
		$this->assertStringContainsString('Mehr als eine Datei für Dokument', $aus);
	}

	/** E9: ein Anker, der älter ist als die Einträge, die er deckt, ist unmöglich. Anker in falscher Reihenfolge ebenso. */
	public function testAnkerVorDemEintragIstFehler(): void {
		$this->vorbereiten();
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), self::eintrag('Bernd', null, 3, $this->fassungHash)]);
		$this->schreiben($k, [2], '2020-01-01T10:00:00Z');
		$this->skriptMitTestschluessel();
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('jünger als der Anker', $aus);
	}

	/** E8: ausgetauschte Fassungsdatei (eigener, stimmiger Hash), die echte daneben unter anderem Namen. */
	public function testAusgetauschteFassung(): void {
		$this->vorbereiten();
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash)]);
		$echt = (string)file_get_contents($this->ordner . '/fassungen/7-v2.json');
		$daten = $this->daten;
		$daten['sprachen']['de']['einleitung'] = 'Ganz anderer Text';
		file_put_contents($this->ordner . '/fassungen/7-v2.json', (string)json_encode(['inhalt_id' => 7, 'version' => 2, 'hash' => InhaltDienst::fassungHash(7, 2, $daten), 'veroeffentlicht' => 1, 'veroeffentlicht_von' => 'chef', 'daten' => $daten]));
		file_put_contents($this->ordner . '/fassungen/7-v2x.json', $echt);
		$this->schreiben($k, [1]);
		$this->skriptMitTestschluessel();
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('Dateiname passt nicht', $aus);
		$this->assertStringContainsString('steht mehrfach im Paket', $aus);

		// Fassung, auf die kein Eintrag verweist, und eine fremde Datei
		unlink($this->ordner . '/fassungen/7-v2x.json');
		file_put_contents($this->ordner . '/fassungen/7-v2.json', $echt);
		file_put_contents($this->ordner . '/fassungen/7-v1.json', (string)json_encode(['inhalt_id' => 7, 'version' => 1, 'hash' => InhaltDienst::fassungHash(7, 1, $daten), 'veroeffentlicht' => 1, 'veroeffentlicht_von' => 'chef', 'daten' => $daten]));
		file_put_contents($this->ordner . '/notiz.txt', 'x');
		$this->schreiben($k, [1]);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('kein Eintrag verweist darauf', $aus);
		$this->assertStringContainsString('Unbekannte Datei im Paket: notiz.txt', $aus);
	}

	/** N6/N7/N12: Art und Quiz in der Tabelle, Beleg einer anderen App, Storno mit anderem Link, abgebrochener Export. */
	public function testTabelleBelegStornoVollstaendig(): void {
		$this->vorbereiten();
		$k = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), self::eintrag('Bernd', null, 3, $this->fassungHash)]);
		$this->schreiben($k, [2]);
		$this->skriptMitTestschluessel();
		[$code, $aus] = $this->pruefen();
		$this->assertSame(0, $code, $aus);
		foreach ([['3/4', '4/4'], [';"link"', ';"konto"']] as [$alt, $neu]) {
			file_put_contents($this->ordner . '/bestaetigungen.csv', str_replace($alt, $neu, $k['csv']));
			[$code, $aus] = $this->pruefen();
			$this->assertSame(1, $code, $alt . ': ' . $aus);
			$this->assertStringContainsString('weicht von der Kette ab', $aus);
		}
		// zusätzliche Spalte
		file_put_contents($this->ordner . '/bestaetigungen.csv', str_replace("\r\n", ";\"x\"\r\n", $k['csv']));
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);

		// Beleg einer anderen App
		$this->schreiben($k, [2], '2026-12-11T10:00:00Z', ['app' => 'mailarchiv']);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('ungültig', $aus);

		// Storno mit anderem Link als der stornierte Eintrag
		$s = $this->kette([self::eintrag('Anna Ö', 'anna', null, $this->fassungHash), self::eintrag('Erfunden', null, 3, $this->fassungHash),
			self::eintrag('Verwalterin', 'chef', 4, $this->fassungHash, 'storno', 2)]);
		$this->schreiben($s);
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('Storno passt nicht', $aus);

		// abgebrochener Export
		$this->schreiben($k, [2]);
		unlink($this->ordner . '/VOLLSTAENDIG.txt');
		[$code, $aus] = $this->pruefen();
		$this->assertSame(1, $code, $aus);
		$this->assertStringContainsString('VOLLSTAENDIG.txt fehlt', $aus);
	}

	private function vorbereiten(): void {
		if (!function_exists('sodium_crypto_sign_keypair')) {
			$this->markTestSkipped('sodium fehlt');
		}
		$this->ordner = sys_get_temp_dir() . '/uw-kette-' . bin2hex(random_bytes(6));
		mkdir($this->ordner . '/fassungen', 0700, true);
		mkdir($this->ordner . '/dokumente', 0700, true);
		$dhash = hash('sha256', $this->dokument);
		$this->daten = Daten::pruefen([
			'standard' => 'de',
			'quiz_mindest' => 80,
			'sprachen' => ['de' => ['titel' => '=Ä Titel', 'einleitung' => "Zeile 1\nZeile 2", 'abschnitte' => [['titel' => 'b', 'text' => 'a/b']],
				'quiz' => [['frage' => 'F?', 'antworten' => ['x', 'y'], 'richtig' => [1]]]]],
			'datei' => ['name' => 'a.pdf', 'mime' => 'application/pdf', 'hash' => $dhash, 'groesse' => strlen($this->dokument)],
		]);
		$this->fassungHash = InhaltDienst::fassungHash(7, 2, $this->daten);
		file_put_contents($this->ordner . '/fassungen/7-v2.json', (string)json_encode(['inhalt_id' => 7, 'version' => 2, 'hash' => $this->fassungHash, 'veroeffentlicht' => 1, 'veroeffentlicht_von' => 'chef', 'daten' => $this->daten], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
		file_put_contents($this->ordner . '/dokumente/' . $dhash . '.pdf', $this->dokument);
		copy(self::SKRIPT, $this->ordner . '/pruefen.php');
	}

	/**
	 * Kette und Tabelle so, wie ExportDienst sie schreibt.
	 *
	 * @param list<array<string, mixed>> $eintraege
	 * @return array{jsonl: string, csv: string, kette: array<int, string>}
	 */
	private function kette(array $eintraege, int $basis = self::BASIS): array {
		$vorher = BestaetigungDienst::NULL_HASH;
		$jsonl = '';
		$werte = [];
		$stornoDurch = [];
		foreach ($eintraege as $i => $e) {
			if (($e['bezug'] ?? null) !== null) {
				$stornoDurch[$e['bezug']] = $i + 1;
			}
		}
		$csv = "\xEF\xBB\xBF" . implode(';', array_map(ExportDienst::zelle(...), ['Zeit', 'Name', 'Konto', 'Zusatz', 'Teilnahme', 'Inhalt', 'Version', 'Sprache', 'Quiz', 'Eintrag', 'Bezug', 'Storniert durch', 'Kettenwert', 'Art'])) . "\r\n";
		foreach ($eintraege as $i => $e) {
			$seq = $i + 1;
			/** @psalm-suppress ArgumentTypeCoercion */
			$kette = BestaetigungDienst::ketteRechnen($vorher, $seq, $e, $basis + $seq);
			$jsonl .= json_encode(['seq' => $seq] + $e + ['zeit' => $basis + $seq, 'vorher' => $vorher, 'kette' => $kette], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
			$titel = $this->daten['sprachen'][$e['sprache']]['titel'] ?? 'x';
			$csv .= implode(';', array_map(ExportDienst::zelle(...), [
				gmdate('Y-m-d H:i:s', $basis + $seq), $e['name'], $e['uid'], $e['zusatz'], $e['art'], $titel, $e['version'], $e['sprache'],
				$e['quiz_gesamt'] === null ? '' : $e['quiz_richtig'] . '/' . $e['quiz_gesamt'], $seq, $e['bezug'] ?? null, $stornoDurch[$seq] ?? null, $kette, $e['art'],
			])) . "\r\n";
			$werte[$seq] = $kette;
			$vorher = $kette;
		}
		return ['jsonl' => $jsonl, 'csv' => $csv, 'kette' => $werte];
	}

	/**
	 * @param array{jsonl: string, csv: string, kette: array<int, string>} $k
	 * @param list<int> $ankerBei
	 * @param array<string, mixed> $belegFelder überschreibt Felder im signierten Beleg
	 */
	private function schreiben(array $k, array $ankerBei = [], string $ankerZeit = '2026-12-11T10:00:00Z', array $belegFelder = []): void {
		file_put_contents($this->ordner . '/kette.jsonl', $k['jsonl']);
		file_put_contents($this->ordner . '/bestaetigungen.csv', $k['csv']);
		file_put_contents($this->ordner . '/VOLLSTAENDIG.txt', "Export vollständig geschrieben.\neintraege=" . count($k['kette'])
			. "\nfassungen=" . count(glob($this->ordner . '/fassungen/*') ?: []) . "\ndokumente=" . count(glob($this->ordner . '/dokumente/*') ?: []) . "\n");
		$belege = [];
		foreach ($ankerBei as $seq) {
			[, $geheim] = $this->paar();
			$d = rtrim(strtr(base64_encode((string)json_encode($belegFelder + ['v' => 1, 'app' => 'unterweisung', 'kette' => 'nachweis', 'instanz' => 'oc1234', 'schluessel_fp' => 'fp1', 'tag' => substr($ankerZeit, 0, 10), 'seq' => $seq, 'kopf_hash' => $k['kette'][$seq], 'zeit' => $ankerZeit])), '+/', '-_'), '=');
			$sig = rtrim(strtr(base64_encode(sodium_crypto_sign_detached(Paket::ZWECK_ANKER . "\nanker-test\n" . $d, $geheim)), '+/', '-_'), '=');
			$belege[] = ['tag' => substr($ankerZeit, 0, 10), 'seq' => $seq, 'kopf_hash' => $k['kette'][$seq], 'beleg' => ['kid' => 'anker-test', 'daten' => $d, 'signatur' => $sig]];
		}
		file_put_contents($this->ordner . '/anker.json', (string)json_encode($belege));
	}

	/** @return array{0: string, 1: string} base64 öffentlich, roher geheimer Schlüssel */
	private function paar(): array {
		if ($this->paar === null) {
			$p = sodium_crypto_sign_keypair();
			$this->paar = [base64_encode(sodium_crypto_sign_publickey($p)), sodium_crypto_sign_secretkey($p)];
		}
		return $this->paar;
	}

	/** Kopie des Skripts, in der der Testschlüssel wie ein eingebauter Schlüssel steht (nur für den Test). */
	private function skriptMitTestschluessel(): void {
		$text = (string)file_get_contents(self::SKRIPT);
		$text = str_replace('const ANKER_SCHLUESSEL = [', "const ANKER_SCHLUESSEL = [\n\t'anker-test' => '" . $this->paar()[0] . "',", $text);
		file_put_contents($this->ordner . '/pruefen.php', $text);
	}

	/** @return array{0: int, 1: string} */
	private function pruefen(): array {
		$aus = [];
		$code = 0;
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->ordner . '/pruefen.php') . ' 2>&1', $aus, $code);
		return [$code, implode("\n", $aus)];
	}
}
