// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// API-Helfer: Adressen, JSON-Antworten, Fehlerkürzel ({fehler} mit 400/403/404/409), Passwortbestätigung.
import { beforeEach, describe, expect, it, vi } from 'vitest'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }))
const passwortMock = vi.hoisted(() => vi.fn())

vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/password-confirmation', () => ({ confirmPassword: passwortMock }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))

const { api, ApiFehler, appUrl, plusSeiteUrl } = await import('../api.ts')
const { fehlerText } = await import('../texte.ts')

function axiosFehler(status: number, data: unknown) {
	return { isAxiosError: true, response: { status, data } }
}

describe('api', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('GET liefert den JSON-Körper und schickt Parameter als Query', async () => {
		axiosMock.get.mockResolvedValue({ data: { eintraege: [] } })
		await expect(api('get', 'meine/5', { sprache: 'de' })).resolves.toEqual({ eintraege: [] })
		expect(axiosMock.get.mock.calls[0][0]).toBe('/index.php/apps/unterweisung/api/meine/5')
		expect(axiosMock.get.mock.calls[0][1]).toEqual({ params: { sprache: 'de' } })
	})

	it('POST und PUT schicken die Daten als Körper', async () => {
		axiosMock.post.mockResolvedValue({ data: { id: 7 } })
		await expect(api('post', 'inhalte', { titel: 'X', sprache: 'en' })).resolves.toEqual({ id: 7 })
		expect(axiosMock.post.mock.calls[0]).toEqual(['/index.php/apps/unterweisung/api/inhalte', { titel: 'X', sprache: 'en' }])
		axiosMock.put.mockResolvedValue({ data: { ok: true } })
		await api('put', 'inhalte/7/gruppen', { gruppen: ['a'] })
		expect(axiosMock.put.mock.calls[0][1]).toEqual({ gruppen: ['a'] })
	})

	it('403 plus_noetig wird ApiFehler mit Funktion und neutralem Text', async () => {
		axiosMock.post.mockRejectedValue(axiosFehler(403, { fehler: 'plus_noetig', funktion: 'ohne_konto' }))
		const e = await api('post', 'inhalte/3/links', {}).catch((x: unknown) => x)
		expect(e).toBeInstanceOf(ApiFehler)
		expect(e).toMatchObject({ code: 'plus_noetig', status: 403, funktion: 'ohne_konto' })
		expect(fehlerText(e)).toBe('This needs Plus (participation without an account).')
	})

	it('400 und 409 tragen das Kürzel des Servers', async () => {
		axiosMock.put.mockRejectedValueOnce(axiosFehler(400, { fehler: 'quiz' }))
		await expect(api('put', 'inhalte/3', {})).rejects.toMatchObject({ code: 'quiz', status: 400 })
		axiosMock.post.mockRejectedValueOnce(axiosFehler(409, { fehler: 'neue_fassung' }))
		await expect(api('post', 'meine/3', {})).rejects.toMatchObject({ code: 'neue_fassung', status: 409 })
	})

	it('ohne Kürzel: 404 nicht_gefunden, 403 verboten, 5xx server, Netzfehler netz', async () => {
		axiosMock.get.mockRejectedValueOnce(axiosFehler(404, ''))
		await expect(api('get', 'meine/9')).rejects.toMatchObject({ code: 'nicht_gefunden', status: 404 })
		axiosMock.get.mockRejectedValueOnce(axiosFehler(403, {}))
		await expect(api('get', 'inhalte')).rejects.toMatchObject({ code: 'verboten', status: 403 })
		axiosMock.post.mockRejectedValueOnce(axiosFehler(502, { ergebnis: 'fehler' }))
		await expect(api('post', 'nachweis/anker')).rejects.toMatchObject({ code: 'server', status: 502 })
		axiosMock.get.mockRejectedValueOnce(new Error('offline'))
		await expect(api('get', 'meine')).rejects.toMatchObject({ code: 'netz', status: 0 })
	})

	it('fragt nur bei geschützten Aktionen nach dem Passwort', async () => {
		axiosMock.put.mockResolvedValue({ data: {} })
		await api('put', 'einstellungen', { anker_an: true }, true)
		expect(passwortMock).toHaveBeenCalledOnce()
		await api('put', 'inhalte/1', {})
		expect(passwortMock).toHaveBeenCalledOnce()
	})

	it('bricht ab, wenn die Passwortbestätigung abgebrochen wird', async () => {
		const abbruch = new Error('abgebrochen')
		abbruch.name = 'PasswordConfirmationCancelledError'
		passwortMock.mockRejectedValueOnce(abbruch)
		const e = await api('put', 'einstellungen', {}, true).catch((x: unknown) => x)
		expect(axiosMock.put).not.toHaveBeenCalled()
		expect(fehlerText(e)).toBe('Password confirmation was cancelled.')
	})
})

describe('Adressen', () => {
	it('appUrl kodiert Parameter und lässt leere weg', () => {
		expect(appUrl('/export/bestaetigungen.csv', { inhalt: 12, leer: '', nichts: null })).toBe('/index.php/apps/unterweisung/export/bestaetigungen.csv?inhalt=12')
		expect(appUrl('/dokument/3/2')).toBe('/index.php/apps/unterweisung/dokument/3/2')
	})

	it('Plus-Seite liegt in den Verwaltungseinstellungen der App', () => {
		expect(plusSeiteUrl()).toBe('/index.php/settings/admin/unterweisung')
	})
})
