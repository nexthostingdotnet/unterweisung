<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;

/**
 * Öffentliche Seite. Nextcloud rendert Vorlagen erst NACH den Middlewares; ein Fehler dort landete sonst mit der
 * Adresse (geheimer Link) im nextcloud.log. Hier wird er still zu einer neutralen Seite.
 *
 * @psalm-api
 * @template-extends TemplateResponse<Http::STATUS_*, array<string, mixed>>
 */
class StilleSeite extends TemplateResponse {
	public const NEUTRAL = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex">'
		. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>…</title></head>'
		. '<body><p>The page could not be shown. Please try again later.</p></body></html>';

	#[\Override]
	public function render(): string {
		try {
			return parent::render();
		} catch (\Throwable) {
			$this->setStatus(Http::STATUS_INTERNAL_SERVER_ERROR);
			return self::NEUTRAL;
		}
	}
}
