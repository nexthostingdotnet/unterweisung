// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Lesen und Bestätigen: Quiz (Einfach- und Mehrfachauswahl), „gelesen“, nicht bestanden mit falschen Fragen,
// bestanden mit gespeicherter Bestätigung, neue Version in der Zwischenzeit. Texte nie als HTML.
import type { Ansicht, MeinEintrag } from '../api.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { falscheLeeren, leereAuswahl, offeneFragen, waehlen } from '../quiz.ts'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }))
const dialogMock = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('@nextcloud/dialogs', () => dialogMock)

const { default: MeineAnsicht } = await import('../meine/MeineAnsicht.vue')

const QUIZ = [
	{ frage: 'Wohin bei Feuer?', antworten: ['Sammelplatz', 'Keller'], mehrfach: false },
	{ frage: 'Was gehört dazu?', antworten: ['Helm', 'Handschuhe', 'Sandalen'], mehrfach: true },
]

function ansicht(v: Partial<Ansicht> = {}): Ansicht {
	return {
		id: 5,
		version: 2,
		hash: 'a'.repeat(64),
		veroeffentlicht: 1796774400,
		sprache: 'de',
		sprachen: ['de', 'en'],
		inhalt: {
			titel: 'Brandschutz',
			einleitung: '<script>alert(1)</script>\n- Punkt eins',
			abschnitte: [{ titel: 'Fluchtwege', text: 'Zeile 1\nZeile 2' }],
			quiz: QUIZ,
		},
		datei: { name: 'plan.pdf', mime: 'application/pdf', groesse: 2048 },
		paket: null,
		quiz_mindest: 100,
		zugewiesen: true,
		...v,
	}
}

function axiosFehler(status: number, data: unknown) {
	return { isAxiosError: true, response: { status, data } }
}

async function oeffnen(eintrag: MeinEintrag | null = null, a: Ansicht = ansicht()) {
	axiosMock.get.mockResolvedValue({ data: a })
	const w = mount(MeineAnsicht, { props: { id: 5, eintrag }, attachTo: document.body })
	await flushPromises()
	return w
}

async function antworten(w: Awaited<ReturnType<typeof oeffnen>>, radio: number, haken: number[]) {
	const fragen = w.findAll('.uw-quiz__frage')
	await fragen[0].findAll('input[type="radio"]')[radio].setValue(true)
	for (const i of haken) {
		await fragen[1].findAll('input[type="checkbox"]')[i].setValue(true)
	}
	await w.find('.uw-ansicht__gelesen input[type="checkbox"]').setValue(true)
}

beforeEach(() => {
	vi.clearAllMocks()
})
afterEach(() => {
	document.body.innerHTML = ''
})

describe('quiz.ts', () => {
	it('Einfachauswahl ersetzt, Mehrfachauswahl schaltet um', () => {
		let a = leereAuswahl(QUIZ)
		a = waehlen(a, QUIZ[0], 0, 1, true)
		a = waehlen(a, QUIZ[0], 0, 0, true)
		a = waehlen(a, QUIZ[1], 1, 2, true)
		a = waehlen(a, QUIZ[1], 1, 0, true)
		expect(a).toEqual([[0], [0, 2]])
		a = waehlen(a, QUIZ[1], 1, 2, false)
		expect(a).toEqual([[0], [0]])
	})

	it('offene Fragen und Leeren der falschen', () => {
		expect(offeneFragen(QUIZ, [[0], []])).toEqual([1])
		expect(falscheLeeren([[1], [0, 1]], [0])).toEqual([[], [0, 1]])
	})
})

describe('MeineAnsicht', () => {
	it('zeigt Text als Text (kein HTML), Liste, Dokument-Link und Sprachwahl', async () => {
		const w = await oeffnen()
		expect(axiosMock.get.mock.calls[0][0]).toBe('/index.php/apps/unterweisung/api/meine/5')
		expect(w.find('h2').text()).toBe('Brandschutz')
		expect(w.html()).not.toContain('<script>')
		expect(w.text()).toContain('<script>alert(1)</script>')
		expect(w.find('.uw-ansicht__einleitung li').text()).toBe('Punkt eins')
		expect(w.find('a[href="/index.php/apps/unterweisung/dokument/5/2"]').attributes('target')).toBe('_blank')
		expect(w.findAll('select option')).toHaveLength(2)
		expect(w.findAll('.uw-quiz__frage input[type="radio"]')).toHaveLength(2)
		expect(w.findAll('.uw-quiz__frage input[type="checkbox"]')).toHaveLength(3)
	})

	it('Bestätigen geht erst nach „gelesen“ und mit allen Antworten', async () => {
		const w = await oeffnen()
		expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined()
		await w.find('.uw-ansicht__gelesen input[type="checkbox"]').setValue(true)
		await w.find('form').trigger('submit')
		await flushPromises()
		expect(axiosMock.post).not.toHaveBeenCalled()
		expect(w.find('[role="alert"]').text()).toContain('Please answer every question. Missing: 1, 2')
	})

	it('nicht bestanden: falsche Fragen markiert und geleert, erneut versuchen, dann bestanden', async () => {
		const w = await oeffnen()
		await antworten(w, 1, [0])
		axiosMock.post.mockResolvedValueOnce({ data: { bestanden: false, falsch: [0, 1], richtig: 0, gesamt: 2, eintrag: null } })
		await w.find('form').trigger('submit')
		await flushPromises()

		const [url, daten] = axiosMock.post.mock.calls[0]
		expect(url).toBe('/index.php/apps/unterweisung/api/meine/5')
		expect(daten).toEqual({ version: 2, hash: 'a'.repeat(64), sprache: 'de', antworten: [[1], [0]], gelesen: true })
		expect(w.text()).toContain('0 of 2 answers were correct. At least 100 % are needed.')
		expect(w.text()).toContain('Not correct: Question 1, Question 2')
		expect(w.findAll('.uw-quiz__frage--falsch')).toHaveLength(2)
		expect(w.findAll('.uw-quiz__frage input:checked')).toHaveLength(0)
		expect(w.emitted('bestaetigt')).toBeUndefined()

		await antworten(w, 0, [0, 1])
		axiosMock.post.mockResolvedValueOnce({ data: { bestanden: true, falsch: [], richtig: 2, gesamt: 2, eintrag: { seq: 41, zeit: 1796774400, kette: 'b'.repeat(64) } } })
		await w.find('form').trigger('submit')
		await flushPromises()
		expect(axiosMock.post.mock.calls[1][1].antworten).toEqual([[0], [0, 1]])
		expect(w.text()).toContain('(entry no. 41)')
		expect(w.text()).toContain('It refers to version 2 of this content.')
		expect(w.find('form').exists()).toBe(false)
		expect(w.emitted('bestaetigt')).toHaveLength(1)
		expect(dialogMock.showSuccess).toHaveBeenCalledOnce()
	})

	it('neue Version in der Zwischenzeit: Meldung und neu laden', async () => {
		const w = await oeffnen()
		await antworten(w, 0, [0, 1])
		axiosMock.post.mockRejectedValueOnce(axiosFehler(409, { fehler: 'neue_fassung' }))
		axiosMock.get.mockResolvedValueOnce({ data: ansicht({ version: 3, hash: 'c'.repeat(64) }) })
		await w.find('form').trigger('submit')
		await flushPromises()
		expect(dialogMock.showError).toHaveBeenCalledWith('A new version was published in the meantime. Please read it again.')
		expect(axiosMock.get).toHaveBeenCalledTimes(2)
		expect(axiosMock.get.mock.calls[1][1]).toEqual({ params: { sprache: 'de' } })
		expect(w.text()).toContain('Version 3')
	})

	it('schon bestätigt: Hinweis statt Formular', async () => {
		const eintrag: MeinEintrag = {
			id: 5,
			titel: 'Brandschutz',
			version: 2,
			wiederholung_monate: 12,
			status: 'erledigt',
			faellig_ab: null,
			frist_bis: null,
			naechste: 1828310400,
			letzte: 1796774400,
			letzte_version: 2,
		}
		const w = await oeffnen(eintrag)
		expect(w.find('form').exists()).toBe(false)
		expect(w.text()).toContain('You confirmed version 2 on')
	})

	it('nicht zugewiesen (Vorschau für Verwaltende): kein Formular', async () => {
		const w = await oeffnen(null, ansicht({ zugewiesen: false }))
		expect(w.find('form').exists()).toBe(false)
		expect(w.text()).toContain('Preview')
	})

	it('Sprache wechseln lädt die andere Sprache', async () => {
		const w = await oeffnen()
		axiosMock.get.mockResolvedValueOnce({ data: ansicht({ sprache: 'en', inhalt: { ...ansicht().inhalt, titel: 'Fire safety' } }) })
		await w.find('select').setValue('en')
		await flushPromises()
		expect(axiosMock.get.mock.calls[1][1]).toEqual({ params: { sprache: 'en' } })
		expect(w.find('h2').text()).toBe('Fire safety')
	})
})
