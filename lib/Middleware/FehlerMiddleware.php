<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Middleware;

use OCA\Unterweisung\Controller\TeilnahmeController;
use OCA\Unterweisung\Service\Fehler;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;

/**
 * Fehler in Antworten übersetzen. Öffentliche Seiten (Teilnahme ohne Konto): jeder Fehler wird zu einer neutralen
 * Seite ohne Einzelheiten. API: fachliche Fehler als JSON mit Status; alles andere geht an Nextcloud.
 *
 * @psalm-api
 */
class FehlerMiddleware extends Middleware {
	#[\Override]
	public function afterException($controller, $methodName, \Exception $exception): Response {
		if ($controller instanceof TeilnahmeController) {
			return $controller->fehlerSeite($exception);
		}
		if ($exception instanceof Fehler) {
			/** @psalm-suppress ArgumentTypeCoercion Status kommt aus den festen Fabrikmethoden von Fehler */
			return new JSONResponse(['fehler' => $exception->kuerzel], $exception->status);
		}
		throw $exception;
	}
}
