<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Controller;

use OCA\Unterweisung\Controller\TeilnahmeController;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use PHPUnit\Framework\TestCase;

/**
 * Öffentlich (ohne Anmeldung) sind ausschließlich die Seiten der Teilnahme ohne Konto. Alles andere verlangt eine
 * Anmeldung; schreibende API-Aufrufe ohne CSRF-Schutz gibt es nicht.
 */
class OeffentlichTest extends TestCase {
	/** @return list<\ReflectionMethod> */
	private static function routen(): array {
		$aus = [];
		foreach (glob(__DIR__ . '/../../../lib/Controller/*.php') ?: [] as $datei) {
			$klasse = 'OCA\\Unterweisung\\Controller\\' . basename($datei, '.php');
			if (!class_exists($klasse) || !is_subclass_of($klasse, Controller::class)) {
				continue;
			}
			foreach ((new \ReflectionClass($klasse))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
				if ($m->getAttributes(FrontpageRoute::class) !== []) {
					$aus[] = $m;
				}
			}
		}
		return $aus;
	}

	public function testNurTeilnahmeIstOeffentlich(): void {
		$oeffentlich = [];
		foreach (self::routen() as $m) {
			if ($m->getAttributes(PublicPage::class) !== []) {
				$oeffentlich[] = $m->getDeclaringClass()->getShortName() . '::' . $m->getName();
			}
		}
		$this->assertSame(['TeilnahmeController::seite', 'TeilnahmeController::senden', 'TeilnahmeController::dokument'], $oeffentlich);
	}

	public function testOhneCsrfNurLesend(): void {
		foreach (self::routen() as $m) {
			if ($m->getAttributes(NoCSRFRequired::class) === [] || $m->getDeclaringClass()->getName() === TeilnahmeController::class) {
				continue;
			}
			$verb = $m->getAttributes(FrontpageRoute::class)[0]->newInstance()->getVerb();
			$this->assertSame('GET', $verb, $m->getName() . ' ist ohne CSRF-Schutz und nicht lesend');
		}
	}

	public function testOeffentlicheSeitenSindAbgesichert(): void {
		$r = TeilnahmeController::absichern(new JSONResponse([]));
		// getHeaders() braucht den Nextcloud-Kern; die gesetzten Kopfzeilen stehen in der Eigenschaft headers
		$p = new \ReflectionProperty(Response::class, 'headers');
		/** @var array<string, string> $k */
		$k = $p->getValue($r);
		$this->assertSame('no-referrer', $k['Referrer-Policy']);
		$this->assertSame('DENY', $k['X-Frame-Options']);
		$this->assertStringContainsString('noindex', $k['X-Robots-Tag']);
		$this->assertStringContainsString('no-store', $k['Cache-Control']);
		$csp = $r->getContentSecurityPolicy()?->buildPolicy() ?? '';
		$this->assertStringNotContainsString('script-src \'self\'', $csp);
		$this->assertStringContainsString('frame-ancestors \'none\'', $csp);
		$this->assertStringContainsString('form-action \'self\'', $csp);
	}

	public function testVerwaltungBrauchtAnmeldung(): void {
		foreach (self::routen() as $m) {
			if ($m->getDeclaringClass()->getName() === TeilnahmeController::class) {
				continue;
			}
			$this->assertSame([], $m->getAttributes(PublicPage::class), $m->getName());
			// NoAdminRequired ist erlaubt; die Rechte prüft Zugriff::verwalter()/uid() in jeder Aktion
			$m->getAttributes(NoAdminRequired::class);
		}
		$this->addToAssertionCount(1);
	}
}
