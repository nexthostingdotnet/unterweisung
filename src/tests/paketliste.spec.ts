// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Inhaltspakete: ohne Plus nur der Plus-Hinweis, nicht zusätzlich „Der Server ruft Pakete einmal täglich ab“.
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

const { default: PaketListe } = await import('../verwaltung/PaketListe.vue')

const TAEGLICH = 'The server fetches packages once a day.'

function paket(zustand: string) {
	return { id: 'phishing', titel: { en: 'Phishing' }, zusammenfassung: { en: '' }, sprachen: ['en'], norm: [], version: null, stand: null, letzter_abruf: null, zustand }
}

async function oeffnen() {
	const w = mount(PaketListe, { global: { stubs: { NcLoadingIcon: true, NcNoteCard: true, NcButton: true } } })
	await flushPromises()
	return w
}

beforeEach(() => {
	vi.clearAllMocks()
})

describe('PaketListe ohne Plus', () => {
	it('Plus nötig (403): nur der Plus-Hinweis', async () => {
		axiosMock.get.mockRejectedValue({ isAxiosError: true, response: { status: 403, data: { fehler: 'plus_noetig', funktion: 'pakete' } } })
		const w = await oeffnen()
		expect(w.text()).toContain('Needs Plus')
		expect(w.text()).not.toContain(TAEGLICH)
		// was es gibt, steht auch ohne Plus da
		expect(w.text()).toContain('NIS2 training for management')
	})

	it('alle Pakete „ohne_plus“: nur der Plus-Hinweis', async () => {
		axiosMock.get.mockResolvedValue({ data: { pakete: [paket('ohne_plus')] } })
		const w = await oeffnen()
		expect(w.text()).toContain('Needs Plus')
		expect(w.text()).not.toContain(TAEGLICH)
	})

	it('mit Plus: der Abruf-Hinweis steht da', async () => {
		axiosMock.get.mockResolvedValue({ data: { pakete: [paket('aktuell')] } })
		const w = await oeffnen()
		expect(w.text()).toContain(TAEGLICH)
		expect(w.text()).not.toContain('Needs Plus')
	})
})

describe('PaketListe vor dem ersten Abruf', () => {
	it('zeigt lesbare Standardnamen statt der Paketschlüssel', async () => {
		axiosMock.get.mockResolvedValue({
			data: {
				pakete: [
					{ ...paket('keins'), id: 'it_sicherheit', titel: {}, sprachen: [] },
					{ ...paket('keins'), id: 'nis2_leitung', titel: {}, sprachen: [] },
				],
			},
		})
		const w = await oeffnen()
		expect(w.text()).toContain('IT security')
		expect(w.text()).toContain('NIS2 training for management')
		expect(w.text()).not.toContain('it_sicherheit')
		expect(w.text()).not.toContain('nis2_leitung')
	})
})
