// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Helfer für Links ohne Konto: Ablaufdatum (Tag im Formular ↔ Unix-Sekunden), Eingaben für die API, Kopieren.

/** Tag „JJJJ-MM-TT“ → Ende dieses Tages (lokale Zeit) in Unix-Sekunden; leer → null. */
export function tagZuZeit(tag: string): number | null {
	const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(tag)
	if (m === null) {
		return null
	}
	const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 23, 59, 59)
	return Number.isNaN(d.getTime()) ? null : Math.floor(d.getTime() / 1000)
}

/** Unix-Sekunden → Tag „JJJJ-MM-TT“ (lokale Zeit) für ein Datumsfeld; null → leer. */
export function zeitZuTag(s: number | null | undefined): string {
	if (!s) {
		return ''
	}
	const d = new Date(s * 1000)
	const zwei = (x: number) => String(x).padStart(2, '0')
	return d.getFullYear() + '-' + zwei(d.getMonth() + 1) + '-' + zwei(d.getDate())
}

/** Vorgaben wie im Server (LinkDienst): Obergrenze ist Pflicht, Drossel je Link. */
export const MAX_STANDARD = 100
export const DROSSEL_10_MIN = 30
export const DROSSEL_TAG = 200

export interface LinkFormular {
	bezeichnung: string
	zusatz_frage: string
	bis: string
	max: number | string
	drossel_10min: number | string
	drossel_tag: number | string
}

function ganz(w: number | string, vorgabe: number): number {
	const n = Math.trunc(Number(w))
	return Number.isFinite(n) && n > 0 ? n : vorgabe
}

/** Formular → Daten für POST /api/inhalte/{id}/links bzw. PUT /api/links/{id}. */
export function linkDaten(f: LinkFormular): { bezeichnung: string, zusatz_frage: string, gueltig_bis: number | null, max_teilnahmen: number, drossel_10min: number, drossel_tag: number } {
	const je10min = ganz(f.drossel_10min, DROSSEL_10_MIN)
	return {
		bezeichnung: f.bezeichnung.trim(),
		zusatz_frage: f.zusatz_frage.trim(),
		gueltig_bis: tagZuZeit(f.bis),
		max_teilnahmen: ganz(f.max, MAX_STANDARD),
		drossel_10min: je10min,
		// Der Server verlangt je Tag mindestens so viel wie je 10 Minuten. Wer für eine Veranstaltung nur die 10 Minuten
		// erhöht (so rät es der Hinweis), soll nicht an der Tagesgrenze scheitern.
		drossel_tag: Math.max(ganz(f.drossel_tag, DROSSEL_TAG), je10min),
	}
}

/** Text in die Zwischenablage; ohne Clipboard-API (z. B. ohne HTTPS) über ein verstecktes Textfeld. */
export async function kopieren(text: string): Promise<boolean> {
	try {
		if (navigator.clipboard?.writeText) {
			await navigator.clipboard.writeText(text)
			return true
		}
	} catch {
		// weiter mit dem Ersatzweg
	}
	const feld = document.createElement('textarea')
	feld.value = text
	feld.setAttribute('readonly', '')
	feld.style.position = 'fixed'
	feld.style.opacity = '0'
	document.body.appendChild(feld)
	feld.select()
	let ok = false
	try {
		ok = document.execCommand('copy')
	} catch {
		ok = false
	}
	feld.remove()
	return ok
}
