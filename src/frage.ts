// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Rückfrage vor Aktionen mit Folgen (veröffentlichen, löschen, Paketstand holen). Ein Dialog für die ganze Seite
// (App.vue); hier liegt nur sein Zustand.
import { reactive } from 'vue'

export interface Rueckfrage {
	offen: boolean
	titel: string
	text: string
	ja: string
	gefaehrlich: boolean
	antwort: ((ja: boolean) => void) | null
}

export const rueckfrage = reactive<Rueckfrage>({ offen: false, titel: '', text: '', ja: '', gefaehrlich: false, antwort: null })

/** Fragt nach; true, wenn bestätigt. */
export function fragen(titel: string, text: string, ja: string, gefaehrlich = false): Promise<boolean> {
	rueckfrage.antwort?.(false)
	return new Promise((resolve) => {
		Object.assign(rueckfrage, { offen: true, titel, text, ja, gefaehrlich, antwort: resolve })
	})
}

export function beantworten(ja: boolean): void {
	const a = rueckfrage.antwort
	rueckfrage.antwort = null
	rueckfrage.offen = false
	a?.(ja)
}
