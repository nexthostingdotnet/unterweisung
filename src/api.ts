// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Aufrufe der App-API (lib/Controller/*: normale Routen unter /apps/unterweisung/api, JSON). Fachliche Fehler kommen
// als {fehler: "<kürzel>"} mit 400/403/404/409; 403 {fehler: "plus_noetig", funktion} heißt: Plus nötig.
// @nextcloud/axios schickt das CSRF-Token selbst mit. Was der Server mit PasswordConfirmationRequired schützt,
// fragt vorher nach dem Passwort (Nextcloud-Dialog).
import axios, { isAxiosError } from '@nextcloud/axios'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateUrl } from '@nextcloud/router'

export const APP = 'unterweisung'

/** Fehler der API mit festem Kürzel (z. B. plus_noetig, neue_fassung, nicht_gefunden). */
export class ApiFehler extends Error {

	code: string
	status: number
	funktion: string | null

	constructor(code: string, status: number, funktion: string | null = null) {
		super(code)
		this.code = code
		this.status = status
		this.funktion = funktion
	}

}

export function fehlerAus(e: unknown): ApiFehler {
	if (e instanceof ApiFehler) {
		return e
	}
	if (isAxiosError(e)) {
		const status = e.response?.status ?? 0
		const d = e.response?.data ?? {}
		let code = 'netz'
		if (typeof d?.fehler === 'string') {
			code = d.fehler
		} else if (status === 404) {
			code = 'nicht_gefunden'
		} else if (status === 403) {
			code = 'verboten'
		} else if (status === 429) {
			code = 'zu_viele'
		} else if (status >= 500) {
			code = 'server'
		}
		return new ApiFehler(code, status, typeof d?.funktion === 'string' ? d.funktion : null)
	}
	return new ApiFehler('netz', 0)
}

type Methode = 'get' | 'post' | 'put' | 'delete'

/** Adresse einer Route der App, z. B. appUrl('/export/nachweis.zip'). Leere Parameter fallen weg. */
export function appUrl(pfad: string, parameter: Record<string, string | number | null | undefined> = {}): string {
	const q = Object.entries(parameter).filter(([, v]) => v !== null && v !== undefined && v !== '')
		.map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(String(v))).join('&')
	return generateUrl('/apps/' + APP + pfad) + (q ? '?' + q : '')
}

/** Aufruf von /api/<pfad>; liefert den JSON-Körper. passwort: vorher Passwort bestätigen lassen. */
export async function api<T = unknown>(methode: Methode, pfad: string, daten?: Record<string, unknown>, passwort = false): Promise<T> {
	if (passwort) {
		await confirmPassword()
	}
	try {
		const url = appUrl('/api/' + pfad)
		const r = methode === 'get' || methode === 'delete'
			? await axios[methode](url, { params: daten })
			: await axios[methode](url, daten ?? {})
		return r.data as T
	} catch (e) {
		throw fehlerAus(e)
	}
}

/** Adresse der Einstellungen der App (Plus-Seite) in der Verwaltung von Nextcloud. */
export function plusSeiteUrl(): string {
	return generateUrl('/settings/admin/' + APP)
}

// ----- Typen der API -----

export type Status = 'offen' | 'ueberfaellig' | 'erledigt' | 'inaktiv'

export interface Rolle {
	verwalter: boolean
	admin: boolean
}

/** Eintrag aus GET /api/meine (StatusDienst::meine) */
export interface MeinEintrag {
	id: number
	titel: string
	version: number
	wiederholung_monate: number
	status: Status
	faellig_ab: number | null
	frist_bis: number | null
	naechste: number | null
	letzte: number | null
	letzte_version: number | null
}

export interface QuizFrage {
	frage: string
	antworten: string[]
	mehrfach: boolean
}

export interface Abschnitt {
	titel: string
	text: string
}

/** GET /api/meine/{id} (TeilnahmeDienst::ansicht) */
export interface Ansicht {
	id: number
	version: number
	hash: string
	veroeffentlicht: number
	sprache: string
	sprachen: string[]
	inhalt: {
		titel: string
		einleitung: string
		abschnitte: Abschnitt[]
		quiz: QuizFrage[]
	}
	datei: { name: string, mime: string, groesse: number } | null
	paket: { version: string, stand: string, norm: string[] } | null
	quiz_mindest: number
	zugewiesen: boolean
}

/** POST /api/meine/{id} */
export interface Ergebnis {
	bestanden: boolean
	falsch: number[]
	richtig: number
	gesamt: number
	eintrag: { seq: number, zeit: number, kette: string } | null
}

/** Frage im Entwurf (mit Lösung) */
export interface EntwurfFrage {
	frage: string
	antworten: string[]
	richtig: number[]
}

export interface EntwurfSprache {
	titel: string
	einleitung: string
	abschnitte: Abschnitt[]
	quiz: EntwurfFrage[]
}

export interface Datei {
	name: string
	mime: string
	hash: string
	groesse: number
}

export interface PaketAngabe {
	id: string
	version: string
	stand: string
	norm?: string[]
	hinweis?: string
}

export interface EntwurfDaten {
	standard: string
	sprachen: Record<string, EntwurfSprache>
	datei: Datei | null
	paket: PaketAngabe | null
}

export type InhaltStatus = 'entwurf' | 'aktiv' | 'archiv'

/** Eintrag aus GET /api/inhalte (InhaltDienst::kurz + Zähler und Gruppen) */
export interface InhaltKurz {
	id: number
	titel: string
	art: string
	status: InhaltStatus
	version: number
	wiederholung_monate: number
	frist_tage: number
	quiz_mindest: number
	sprachen: string[]
	paket: { id: string, version: string, stand: string } | null
	geaendert: number
	zaehler?: { erledigt: number, offen: number, ueberfaellig: number } | null
	gruppen?: string[]
	/** Anzeigename je Gruppen-ID */
	gruppen_namen?: Record<string, string>
}

/** GET/PUT /api/inhalte/{id} (InhaltDienst::voll) */
export interface InhaltVoll extends InhaltKurz {
	daten: EntwurfDaten
	gruppen: string[]
	geaendert_seit_fassung: boolean
	veroeffentlicht: number | null
	neue_version?: number
}

export interface Vorlage {
	name: string
	sprachen: string[]
}

export interface Person {
	uid: string
	name: string
	aktiv: boolean
	status: Status
	faellig_ab: number | null
	frist_bis: number | null
	naechste: number | null
	letzte: number | null
	letzte_version: number | null
}

/** GET /api/inhalte/{id}/stand */
export interface Stand {
	personen: Person[]
	zaehler: { erledigt: number, offen: number, ueberfaellig: number }
	gekuerzt: boolean
	ohne_konto: { name: string, zusatz: string | null, zeit: number, version: number, link_id: number | null, seq: number, storniert: boolean }[]
	ohne_konto_gekuerzt: boolean
}

export interface Gruppe {
	id: string
	name: string
	anzahl?: number
}

/** Link für die Teilnahme ohne Konto (LinkDienst::anzeige) */
export interface Link {
	id: number
	inhalt_id: number
	bezeichnung: string
	zusatz_frage: string | null
	gueltig_bis: number | null
	max_teilnahmen: number
	teilnahmen: number
	drossel_10min: number
	drossel_tag: number
	drossel_gemeldet: string | null
	aktiv: boolean
	adresse: string | null
	erstellt: number
}

export type PaketZustand = 'aktuell' | 'veraltet' | 'abgelaufen' | 'ohne_plus' | 'keins' | 'ungueltig'

/** Eintrag aus GET /api/pakete (PaketDienst::katalog) */
export interface Paket {
	id: string
	zustand: PaketZustand
	version: number | null
	stand: string | null
	pruefen_bis: string | null
	letzter_abruf: string | null
	norm: string[]
	titel: Record<string, string>
	zusammenfassung: Record<string, string>
	sprachen: string[]
}

/** GET /api/nachweis */
export interface Nachweis {
	kette: { ok: boolean, eintraege: number, fehler_seq: number | null, kopf: string | null }
	anker: {
		moeglich: boolean
		an: boolean
		letzter: { tag: string, seq: number, zeit: number } | null
		belege: { gesamt: number, gueltig: number }
	}
}

/** GET/PUT /api/einstellungen */
export interface AppEinstellungen {
	verwalter_gruppen: string[]
	gruppen_namen?: Record<string, string>
	anker_an: boolean
	erinnerungen_an: boolean
	darf_aendern: boolean
}
