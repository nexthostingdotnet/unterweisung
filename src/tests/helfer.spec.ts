// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Navigation über den Hash, Entwurfs-Helfer (Sprachen, Antworten, Reihenfolge) und Link-Eingaben.
import { describe, expect, it } from 'vitest'
import { antwortEntfernen, entwurfAus, luecken, richtigSetzen, spracheEntfernen, spracheHinzufuegen, verschieben } from '../entwurf.ts'
import { linkDaten, tagZuZeit, zeitZuTag } from '../links.ts'
import { hashVon, routeAus } from '../routen.ts'

describe('routen', () => {
	it('liest die Adressen der App (auch aus der Benachrichtigung)', () => {
		expect(routeAus('#/meine/12')).toEqual({ seite: 'meine-ansicht', id: 12 })
		expect(routeAus('')).toEqual({ seite: 'meine' })
		expect(routeAus('#/meine')).toEqual({ seite: 'meine' })
		expect(routeAus('#/inhalte/7')).toEqual({ seite: 'inhalt', id: 7, tab: 'inhalt' })
		expect(routeAus('#/inhalte/7/links')).toEqual({ seite: 'inhalt', id: 7, tab: 'links' })
		expect(routeAus('#/inhalte/7/quatsch')).toEqual({ seite: 'inhalt', id: 7, tab: 'inhalt' })
		expect(routeAus('#/pakete')).toEqual({ seite: 'pakete' })
		expect(routeAus('#/meine/abc')).toEqual({ seite: 'meine' })
		expect(routeAus('#/meine/0')).toEqual({ seite: 'meine' })
		expect(routeAus('#/irgendwas')).toEqual({ seite: 'meine' })
	})

	it('hashVon ist das Gegenstück', () => {
		for (const h of ['#/meine', '#/meine/3', '#/inhalte', '#/inhalte/4', '#/inhalte/4/zuweisung', '#/nachweis', '#/einstellungen']) {
			expect(hashVon(routeAus(h))).toBe(h)
		}
	})
})

describe('entwurf', () => {
	const basis = entwurfAus({
		standard: 'de',
		sprachen: { de: { titel: 'T', einleitung: 'E', abschnitte: [{ titel: 'A', text: 'x' }], quiz: [{ frage: 'F', antworten: ['a', 'b', 'c'], richtig: [0, 2] }] } },
		datei: null,
		paket: null,
	})

	it('neue Sprache ist eine Kopie der Standardsprache, höchstens 12', () => {
		const d = spracheHinzufuegen(basis, 'en')
		expect(d.sprachen.en).toEqual(basis.sprachen.de)
		d.sprachen.en.titel = 'anders'
		expect(basis.sprachen.de.titel).toBe('T')
		let voll = basis
		for (const s of ['a1', 'b1', 'c1', 'd1', 'e1', 'f1', 'g1', 'h1', 'i1', 'j1', 'k1', 'l1']) {
			voll = spracheHinzufuegen(voll, s)
		}
		expect(Object.keys(voll.sprachen)).toHaveLength(12)
	})

	it('Sprache entfernen: die letzte bleibt, Standard wechselt', () => {
		expect(spracheEntfernen(basis, 'de')).toBe(basis)
		const d = spracheEntfernen(spracheHinzufuegen(basis, 'en'), 'de')
		expect(Object.keys(d.sprachen)).toEqual(['en'])
		expect(d.standard).toBe('en')
	})

	it('Antwort entfernen verschiebt die richtigen Antworten', () => {
		const q = basis.sprachen.de.quiz[0]
		expect(antwortEntfernen(q, 1)).toEqual({ frage: 'F', antworten: ['a', 'c'], richtig: [0, 1] })
		expect(antwortEntfernen(q, 0)).toEqual({ frage: 'F', antworten: ['b', 'c'], richtig: [1] })
		expect(richtigSetzen(q, 1, true).richtig).toEqual([0, 1, 2])
		expect(richtigSetzen(q, 0, false).richtig).toEqual([2])
	})

	it('verschieben bleibt in den Grenzen', () => {
		expect(verschieben([1, 2, 3], 0, -1)).toEqual([1, 2, 3])
		expect(verschieben([1, 2, 3], 0, 1)).toEqual([2, 1, 3])
		expect(verschieben([1, 2, 3], 2, 1)).toEqual([1, 2, 3])
	})

	it('zählt Platzhalter in eckigen Klammern über alle Sprachen', () => {
		expect(luecken(basis)).toBe(0)
		const d = spracheHinzufuegen(entwurfAus({ ...basis, sprachen: { de: { ...basis.sprachen.de, titel: 'T: [Bereich]', abschnitte: [{ titel: '', text: 'Notruf: [Nummer]\nOrt: [Ort]' }] } } }), 'en')
		expect(luecken(d)).toBe(6)
	})

	it('entwurfAus ergänzt Fehlendes', () => {
		expect(entwurfAus(null)).toEqual({ standard: 'en', sprachen: { en: { titel: '', einleitung: '', abschnitte: [], quiz: [] } }, datei: null, paket: null })
	})
})

describe('links', () => {
	it('Ablaufdatum: Ende des Tages, hin und zurück', () => {
		const s = tagZuZeit('2027-03-15')
		expect(s).not.toBeNull()
		expect(zeitZuTag(s)).toBe('2027-03-15')
		expect(new Date((s ?? 0) * 1000).getHours()).toBe(23)
		expect(tagZuZeit('')).toBeNull()
		expect(zeitZuTag(null)).toBe('')
	})

	it('Formular → API', () => {
		expect(linkDaten({ bezeichnung: ' Empfang ', zusatz_frage: ' Firma ', bis: '', max: '', drossel_10min: '', drossel_tag: '' })).toEqual({ bezeichnung: 'Empfang', zusatz_frage: 'Firma', gueltig_bis: null, max_teilnahmen: 100, drossel_10min: 30, drossel_tag: 200 })
		expect(linkDaten({ bezeichnung: 'x', zusatz_frage: '', bis: '', max: '25', drossel_10min: 80, drossel_tag: '900' })).toMatchObject({ max_teilnahmen: 25, drossel_10min: 80, drossel_tag: 900 })
		expect(linkDaten({ bezeichnung: 'x', zusatz_frage: '', bis: '', max: -3, drossel_10min: 0, drossel_tag: 0 }).max_teilnahmen).toBe(100)
		// nur die 10-Minuten-Grenze erhöht: die Tagesgrenze zieht mit
		expect(linkDaten({ bezeichnung: 'x', zusatz_frage: '', bis: '', max: 500, drossel_10min: 300, drossel_tag: 200 })).toMatchObject({ drossel_10min: 300, drossel_tag: 300 })
	})
})
