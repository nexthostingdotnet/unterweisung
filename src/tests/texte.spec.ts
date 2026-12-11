// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Fehlerkürzel des Servers als Text, Status, Wiederholung, Absätze und Aufzählungen aus reinem Text.
import { describe, expect, it } from 'vitest'
import { ApiFehler } from '../api.ts'
import { bloecke, fehlerText, paketZustandText, statusText, tagDatum, wiederholungText } from '../texte.ts'

describe('fehlerText', () => {
	it('jedes Kürzel aus lib/ hat einen eigenen Text', () => {
		const kuerzel = [
			'plus_noetig', 'nicht_gefunden', 'verboten', 'netz', 'server', 'zu_viele', 'neue_fassung', 'gelesen', 'doppelt',
			'gleichzeitig', 'sprache', 'sprachen', 'titel', 'einleitung', 'abschnitte', 'quiz', 'leer', 'datei', 'datei_typ',
			'datei_gross', 'einstellungen', 'status', 'archiviert', 'unveraendert', 'hat_bestaetigungen', 'gruppe', 'paket',
			'kein_paket', 'paket_fehlt', 'plaetze', 'link', 'bezeichnung', 'zusatz_frage', 'zu_viele_links', 'hat_teilnahmen', 'name',
		]
		for (const k of kuerzel) {
			const text = fehlerText(new ApiFehler(k, 400))
			expect(text, k).not.toContain('Error:')
			expect(text.length, k).toBeGreaterThan(10)
		}
	})

	it('einzelne Texte', () => {
		expect(fehlerText(new ApiFehler('neue_fassung', 409))).toBe('A new version was published in the meantime. Please read it again.')
		expect(fehlerText(new ApiFehler('hat_bestaetigungen', 409))).toContain('Archive it instead')
		expect(fehlerText(new ApiFehler('plus_noetig', 403, 'pakete'))).toBe('This needs Plus (content packages).')
		expect(fehlerText(new ApiFehler('plus_noetig', 403, 'anker'))).toBe('This needs Plus (timestamp anchor).')
		expect(fehlerText(new ApiFehler('plus_noetig', 403))).toBe('This needs Plus (this function).')
	})

	it('Unbekanntes zeigt das Kürzel, andere Fehler einen allgemeinen Text', () => {
		expect(fehlerText(new ApiFehler('etwas_neues', 400))).toBe('Error: etwas_neues')
		expect(fehlerText(new Error('x'))).toBe('Something went wrong. Please try again.')
		expect(fehlerText('kaputt')).toBe('Something went wrong. Please try again.')
	})
})

describe('Status und Zeiten', () => {
	it('Statuswerte aus StatusDienst und InhaltDienst', () => {
		expect(statusText('offen')).toBe('Open')
		expect(statusText('ueberfaellig')).toBe('Overdue')
		expect(statusText('erledigt')).toBe('Done')
		expect(statusText('inaktiv')).toBe('Not active')
		expect(statusText('entwurf')).toBe('Draft')
		expect(statusText('archiv')).toBe('Archived')
	})

	it('Wiederholung', () => {
		expect(wiederholungText(0)).toBe('No repetition')
		expect(wiederholungText(3)).toBe('Every 3 months')
		expect(wiederholungText(12)).toBe('Every year')
		expect(wiederholungText(24)).toBe('Every 2 years')
	})

	it('Paketzustände', () => {
		for (const z of ['aktuell', 'veraltet', 'abgelaufen', 'ohne_plus', 'keins', 'ungueltig']) {
			expect(paketZustandText(z)).not.toBe(z)
		}
	})

	it('tagDatum lässt Unlesbares stehen', () => {
		expect(tagDatum('2026-02-31')).toBe('2026-02-31')
		expect(tagDatum('gestern')).toBe('gestern')
		expect(tagDatum(null)).toBe('–')
	})
})

describe('bloecke', () => {
	it('Leerzeilen trennen Absätze, Zeilenumbrüche bleiben im Absatz', () => {
		expect(bloecke('Eins\nzwei\n\nDrei')).toEqual([
			{ art: 'absatz', text: 'Eins\nzwei' },
			{ art: 'absatz', text: 'Drei' },
		])
	})

	it('Zeilen mit „- “ werden eine Liste', () => {
		expect(bloecke('Vorher:\n- a\n- b\nNachher')).toEqual([
			{ art: 'absatz', text: 'Vorher:' },
			{ art: 'liste', punkte: ['a', 'b'] },
			{ art: 'absatz', text: 'Nachher' },
		])
	})

	it('HTML bleibt Text', () => {
		expect(bloecke('<b>x</b>')).toEqual([{ art: 'absatz', text: '<b>x</b>' }])
		expect(bloecke('')).toEqual([])
	})
})
