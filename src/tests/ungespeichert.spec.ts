// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Ungespeicherte Änderungen: Ein Wechsel innerhalb der App wartet auf die Entscheidung der Person.
import { beforeEach, describe, expect, it } from 'vitest'
import { beantworten, fragen, rueckfrage, waehlenLassen } from '../frage.ts'
import { useRoute } from '../routen.ts'
import { bewachen, bewacht, wacheAufheben } from '../ungespeichert.ts'

const warten = () => new Promise((resolve) => setTimeout(resolve, 20))

describe('Wechsel mit ungespeicherten Änderungen', () => {
	beforeEach(async () => {
		wacheAufheben()
		useRoute()
		window.location.hash = '#/inhalte/3'
		await warten()
	})

	it('ohne Änderungen: sofort', async () => {
		window.location.hash = '#/inhalte/3/links'
		await warten()
		expect(useRoute().value).toEqual({ seite: 'inhalt', id: 3, tab: 'links' })
	})

	it('bleibt stehen, bis entschieden ist, und geht dann zum Ziel', async () => {
		let antwort: (ja: boolean) => void = () => undefined
		bewachen(() => new Promise((resolve) => {
			antwort = resolve
		}))
		window.location.hash = '#/inhalte/3/zuweisung'
		await warten()
		expect(useRoute().value).toEqual({ seite: 'inhalt', id: 3, tab: 'inhalt' })
		expect(window.location.hash).toBe('#/inhalte/3')
		antwort(true)
		await warten()
		expect(useRoute().value).toEqual({ seite: 'inhalt', id: 3, tab: 'zuweisung' })
		expect(bewacht()).toBe(false)
	})

	it('Abbrechen: Ansicht, Adresse und Wächter bleiben', async () => {
		bewachen(async () => false)
		window.location.hash = '#/meine'
		await warten()
		expect(useRoute().value).toEqual({ seite: 'inhalt', id: 3, tab: 'inhalt' })
		expect(window.location.hash).toBe('#/inhalte/3')
		expect(bewacht()).toBe(true)
	})
})

describe('Rückfrage', () => {
	it('dritter Knopf und Abbruch sind unterscheidbar', async () => {
		const a = waehlenLassen('T', 'x', 'Speichern', 'Verwerfen')
		expect(rueckfrage.nein).toBe('Verwerfen')
		beantworten('nein')
		expect(await a).toBe('nein')
		const b = fragen('T', 'x', 'Ja')
		expect(rueckfrage.nein).toBe('')
		beantworten('abbruch')
		expect(await b).toBe(false)
	})
})
