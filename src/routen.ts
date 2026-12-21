// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Einfache Navigation über den Teil nach „#“ (ohne vue-router). Die Benachrichtigungen verlinken auf #/meine/<id>.
import { readonly, ref } from 'vue'
import { bewacht, verlassen, wacheAufheben } from './ungespeichert.ts'

export type InhaltTab = 'inhalt' | 'zuweisung' | 'links'

export type Route =
	| { seite: 'meine' }
	| { seite: 'meine-ansicht', id: number }
	| { seite: 'inhalte' }
	| { seite: 'inhalt', id: number, tab: InhaltTab }
	| { seite: 'pakete' }
	| { seite: 'nachweis' }
	| { seite: 'einstellungen' }

const TABS: InhaltTab[] = ['inhalt', 'zuweisung', 'links']

/** Hash wie „#/inhalte/12/links“ in eine Route; Unbekanntes führt zu „Meine Unterweisungen“. */
export function routeAus(hash: string): Route {
	const teile = hash.replace(/^#?\/?/, '').split('/').filter((x) => x !== '')
	const id = (s: string | undefined): number | null => (s !== undefined && /^\d{1,18}$/.test(s) && Number(s) > 0 ? Number(s) : null)
	switch (teile[0]) {
	case 'meine': {
		const i = id(teile[1])
		return i === null ? { seite: 'meine' } : { seite: 'meine-ansicht', id: i }
	}
	case 'inhalte': {
		const i = id(teile[1])
		if (i === null) {
			return { seite: 'inhalte' }
		}
		const tab = TABS.includes(teile[2] as InhaltTab) ? teile[2] as InhaltTab : 'inhalt'
		return { seite: 'inhalt', id: i, tab }
	}
	case 'pakete':
		return { seite: 'pakete' }
	case 'nachweis':
		return { seite: 'nachweis' }
	case 'einstellungen':
		return { seite: 'einstellungen' }
	default:
		return { seite: 'meine' }
	}
}

/** Route als Hash (Gegenstück zu routeAus). */
export function hashVon(r: Route): string {
	switch (r.seite) {
	case 'meine-ansicht': return '#/meine/' + r.id
	case 'inhalt': return '#/inhalte/' + r.id + (r.tab === 'inhalt' ? '' : '/' + r.tab)
	default: return '#/' + r.seite
	}
}

const aktuell = ref<Route>(routeAus(typeof window === 'undefined' ? '' : window.location.hash))

let fragt = false

/**
 * Neue Adresse übernehmen. Hat der Editor ungespeicherte Änderungen, bleibt die Ansicht (und ihre Adresse) stehen, bis
 * die Person entschieden hat; danach geht es zum gewünschten Ziel.
 */
async function hashGeaendert(): Promise<void> {
	const ziel = window.location.hash
	const hier = hashVon(aktuell.value)
	if (!bewacht() || hashVon(routeAus(ziel)) === hier) {
		aktuell.value = routeAus(ziel)
		return
	}
	window.history.replaceState(window.history.state, '', hier)
	if (fragt) {
		return
	}
	fragt = true
	try {
		if (await verlassen()) {
			wacheAufheben()
			window.location.hash = ziel
		}
	} finally {
		fragt = false
	}
}

let gestartet = false

/** Aktuelle Route (reaktiv). Beim ersten Aufruf wird auf Änderungen des Hashs gehört. */
export function useRoute() {
	if (!gestartet && typeof window !== 'undefined') {
		gestartet = true
		window.addEventListener('hashchange', hashGeaendert)
		hashGeaendert()
	}
	return readonly(aktuell)
}

export function gehe(r: Route): void {
	const h = hashVon(r)
	if (window.location.hash !== h) {
		window.location.hash = h
	} else {
		aktuell.value = r
	}
}
