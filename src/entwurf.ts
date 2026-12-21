// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Reine Helfer für den Entwurf im Editor (Aufbau wie lib/Service/Daten.php). Der Server prüft alles noch einmal.
import type { EntwurfDaten, EntwurfFrage, EntwurfSprache } from './api.ts'

export const MAX_SPRACHEN = 12
export const MAX_ABSCHNITTE = 40
export const MAX_FRAGEN = 30
export const MAX_ANTWORTEN = 8
export const WIEDERHOLUNG = [0, 3, 6, 12, 24, 36]

/** Dateitypen, die ein Dokument haben darf (Daten::MIME). */
export const MIME = [
	'application/pdf',
	'image/png',
	'image/jpeg',
	'application/vnd.oasis.opendocument.text',
	'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
]

export function klonen<T>(x: T): T {
	return JSON.parse(JSON.stringify(x)) as T
}

export function leereSprache(titel = ''): EntwurfSprache {
	return { titel, einleitung: '', abschnitte: [], quiz: [] }
}

/** Entwurf aus der Antwort des Servers lesen; fehlende Teile werden ergänzt. */
export function entwurfAus(d: Partial<EntwurfDaten> | null | undefined): EntwurfDaten {
	const sprachen: Record<string, EntwurfSprache> = {}
	for (const [code, s] of Object.entries(d?.sprachen ?? {})) {
		sprachen[code] = {
			titel: s?.titel ?? '',
			einleitung: s?.einleitung ?? '',
			abschnitte: (s?.abschnitte ?? []).map((a) => ({ titel: a?.titel ?? '', text: a?.text ?? '' })),
			quiz: (s?.quiz ?? []).map((q) => ({ frage: q?.frage ?? '', antworten: [...(q?.antworten ?? [])], richtig: [...(q?.richtig ?? [])] })),
		}
	}
	const codes = Object.keys(sprachen)
	const standard = d?.standard && sprachen[d.standard] ? d.standard : (codes[0] ?? 'en')
	if (codes.length === 0) {
		sprachen[standard] = leereSprache()
	}
	return { standard, sprachen, datei: d?.datei ?? null, paket: d?.paket ?? null }
}

/** Stellen in eckigen Klammern (Platzhalter der Vorlagen), über alle Sprachen gezählt. */
export function luecken(d: EntwurfDaten): number {
	return Object.values(d.sprachen)
		.flatMap((s) => [s.titel, s.einleitung, ...s.abschnitte.flatMap((a) => [a.titel, a.text])])
		.reduce((summe, text) => summe + (text.match(/\[[^[\]]+\]/g)?.length ?? 0), 0)
}

/** Neue Sprache als Kopie der Standardsprache (zum Übersetzen). */
export function spracheHinzufuegen(d: EntwurfDaten, code: string): EntwurfDaten {
	if (d.sprachen[code] || Object.keys(d.sprachen).length >= MAX_SPRACHEN) {
		return d
	}
	const neu = klonen(d)
	neu.sprachen[code] = klonen(d.sprachen[d.standard] ?? leereSprache())
	return neu
}

/** Sprache entfernen; die letzte bleibt. War sie Standard, wird die erste übrige Standard. */
export function spracheEntfernen(d: EntwurfDaten, code: string): EntwurfDaten {
	const codes = Object.keys(d.sprachen)
	if (!d.sprachen[code] || codes.length <= 1) {
		return d
	}
	const neu = klonen(d)
	delete neu.sprachen[code]
	if (neu.standard === code) {
		neu.standard = Object.keys(neu.sprachen).sort()[0]
	}
	return neu
}

/** Element einer Liste um einen Platz verschieben (richtung -1 hoch, +1 runter). */
export function verschieben<T>(liste: T[], i: number, richtung: -1 | 1): T[] {
	const j = i + richtung
	if (i < 0 || i >= liste.length || j < 0 || j >= liste.length) {
		return liste
	}
	const neu = [...liste]
	const x = neu[i]
	neu[i] = neu[j]
	neu[j] = x
	return neu
}

/** Antwort aus einer Frage entfernen; die richtigen Antworten werden mitgeführt. */
export function antwortEntfernen(q: EntwurfFrage, i: number): EntwurfFrage {
	return {
		frage: q.frage,
		antworten: q.antworten.filter((_, j) => j !== i),
		richtig: q.richtig.filter((r) => r !== i).map((r) => (r > i ? r - 1 : r)),
	}
}

export function richtigSetzen(q: EntwurfFrage, i: number, an: boolean): EntwurfFrage {
	const r = new Set(q.richtig)
	if (an) {
		r.add(i)
	} else {
		r.delete(i)
	}
	return { ...q, richtig: [...r].sort((a, b) => a - b) }
}

export function neueFrage(): EntwurfFrage {
	return { frage: '', antworten: ['', ''], richtig: [] }
}
