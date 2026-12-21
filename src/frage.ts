// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Rückfrage vor Aktionen mit Folgen (veröffentlichen, löschen, Paketstand holen). Ein Dialog für die ganze Seite
// (App.vue); hier liegt nur sein Zustand.
import { reactive } from 'vue'

export type Wahl = 'ja' | 'nein' | 'abbruch'

export interface Rueckfrage {
	offen: boolean
	titel: string
	text: string
	ja: string
	gefaehrlich: boolean
	/** dritter Knopf („Verwerfen“); leer = keiner */
	nein: string
	antwort: ((wahl: Wahl) => void) | null
}

export const rueckfrage = reactive<Rueckfrage>({ offen: false, titel: '', text: '', ja: '', gefaehrlich: false, nein: '', antwort: null })

/** Fragt nach; true, wenn bestätigt. */
export function fragen(titel: string, text: string, ja: string, gefaehrlich = false): Promise<boolean> {
	return waehlenLassen(titel, text, ja, '', gefaehrlich).then((w) => w === 'ja')
}

/** Fragt nach, mit einem dritten Knopf neben „Abbrechen“ und $ja. Schließen des Dialogs zählt als Abbruch. */
export function waehlenLassen(titel: string, text: string, ja: string, nein: string, gefaehrlich = false): Promise<Wahl> {
	rueckfrage.antwort?.('abbruch')
	return new Promise((resolve) => {
		Object.assign(rueckfrage, { offen: true, titel, text, ja, nein, gefaehrlich, antwort: resolve })
	})
}

export function beantworten(wahl: Wahl): void {
	const a = rueckfrage.antwort
	rueckfrage.antwort = null
	rueckfrage.offen = false
	a?.(wahl)
}
