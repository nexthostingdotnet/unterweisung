// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Rolle der angemeldeten Person (SeiteController::index, Initialzustand „rolle“). Nur für die Anzeige; jede
// Verwaltungsroute prüft auf dem Server selbst (Zugriff::verwalter, 403 sonst).
import type { Rolle } from './api.ts'

import { loadState } from '@nextcloud/initial-state'
import { APP } from './api.ts'

let rolle: Rolle | null = null

export function useRolle(): Rolle {
	if (rolle === null) {
		const r = loadState<Partial<Rolle>>(APP, 'rolle', {})
		rolle = { verwalter: r.verwalter === true, admin: r.admin === true }
	}
	return rolle
}

/** Nur für Tests. */
export function rolleSetzen(r: Rolle | null): void {
	rolle = r
}
