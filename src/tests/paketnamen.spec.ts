// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Plus-Seite, „Gepflegte Inhalte“: Namen statt Rohschlüssel der Inhaltspakete dieser App.
import { describe, expect, it } from 'vitest'
import { inhaltName } from '../plusTexteApp.ts'

describe('inhaltName', () => {
	it('kennt die Pakete dieser App', () => {
		expect(inhaltName('it_sicherheit')).toBe('IT security')
		expect(inhaltName('phishing')).toBe('Phishing')
		expect(inhaltName('datenschutz')).toBe('Data protection')
		expect(inhaltName('nis2_leitung')).toBe('NIS2 training for management')
	})

	it('übernimmt die Namen aus dem Lizenzpaket und zeigt Unbekanntes roh', () => {
		expect(inhaltName('codelisten')).toBe('Code lists')
		expect(inhaltName('gibt_es_nicht')).toBe('gibt_es_nicht')
	})
})
