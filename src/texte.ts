// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Anzeige-Helfer: Datumsangaben, Größen, Sprachnamen, Status und Fehlerkürzel der API als Text.
import { getCanonicalLocale, getLanguage, n, t } from '@nextcloud/l10n'
import { ApiFehler } from './api.ts'

/**
 * Für t() mit fremdem Text (Namen, Fragen, Dateinamen): Vue maskiert die Ausgabe selbst. Ohne diese Angabe maskiert t()
 * zusätzlich, und aus „Müller & Söhne“ wird „Müller &amp; Söhne“. Nie zusammen mit v-html verwenden.
 */
export const ROH = { escape: false, sanitize: false }

/** Unix-Sekunden als Datum (ohne Uhrzeit). */
export function datum(s: number | null | undefined): string {
	if (!s) {
		return '–'
	}
	return new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'medium' }).format(new Date(s * 1000))
}

/** Unix-Sekunden als Datum mit Uhrzeit. */
export function datumZeit(s: number | null | undefined): string {
	if (!s) {
		return '–'
	}
	return new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(s * 1000))
}

/** Tag „JJJJ-MM-TT“ als Datum in der Sprache des Nutzers; Unlesbares bleibt, wie es ist. */
export function tagDatum(tag: string | null | undefined): string {
	if (!tag) {
		return '–'
	}
	const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(tag)
	if (m === null) {
		return tag
	}
	const d = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])))
	if (d.getUTCMonth() !== Number(m[2]) - 1) {
		return tag
	}
	return new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'medium', timeZone: 'UTC' }).format(d)
}

export function groesse(bytes: number): string {
	const e = ['B', 'KB', 'MB', 'GB']
	let w = bytes
	let i = 0
	while (w >= 1024 && i < e.length - 1) {
		w /= 1024
		i++
	}
	return new Intl.NumberFormat(getCanonicalLocale(), { maximumFractionDigits: i === 0 ? 0 : 1 }).format(w) + ' ' + e[i]
}

/** Name einer Sprache (Kürzel wie „de“ oder „pt_BR“) in der Sprache des Nutzers. */
export function sprachName(code: string): string {
	try {
		const name = new Intl.DisplayNames([getLanguage().replace('_', '-')], { type: 'language' }).of(code.replace('_', '-'))
		return name && name !== code ? name : code
	} catch {
		return code
	}
}

/** Sprachen, die beim Hinzufügen zur Auswahl stehen (die Pakete gibt es in 8 davon). */
export const SPRACH_AUSWAHL = ['bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'hr', 'hu', 'it', 'lt', 'lv', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sv', 'tr', 'uk']

export function statusText(status: string): string {
	switch (status) {
	case 'offen': return t('unterweisung', 'Open')
	case 'ueberfaellig': return t('unterweisung', 'Overdue')
	case 'erledigt': return t('unterweisung', 'Done')
	case 'inaktiv': return t('unterweisung', 'Not active')
	case 'entwurf': return t('unterweisung', 'Draft')
	case 'aktiv': return t('unterweisung', 'Active')
	case 'archiv': return t('unterweisung', 'Archived')
	default: return status
	}
}

/** Wiederholung in Monaten als Text (0 = keine). */
export function wiederholungText(monate: number): string {
	if (monate === 0) {
		return t('unterweisung', 'No repetition')
	}
	if (monate % 12 === 0) {
		return n('unterweisung', 'Every year', 'Every %n years', monate / 12)
	}
	return n('unterweisung', 'Every month', 'Every %n months', monate)
}

export function paketZustandText(zustand: string): string {
	switch (zustand) {
	case 'aktuell': return t('unterweisung', 'Current')
	case 'veraltet': return t('unterweisung', 'Usable, update pending')
	case 'abgelaufen': return t('unterweisung', 'Expired')
	case 'ohne_plus': return t('unterweisung', 'Needs Plus')
	case 'keins': return t('unterweisung', 'Not fetched yet')
	case 'ungueltig': return t('unterweisung', 'Failed the check')
	default: return zustand
	}
}

const PLUS_NAMEN: Record<string, () => string> = {
	pakete: () => t('unterweisung', 'content packages'),
	anker: () => t('unterweisung', 'timestamp anchor'),
	ohne_konto: () => t('unterweisung', 'participation without an account'),
}

export function plusName(funktion: string | null): string {
	return funktion && PLUS_NAMEN[funktion] ? PLUS_NAMEN[funktion]() : t('unterweisung', 'this function')
}

/** Text zu einem Fehler der API (Kürzel aus ApiFehler). */
export function fehlerText(e: unknown): string {
	if (!(e instanceof ApiFehler)) {
		if (e instanceof Error && e.name === 'PasswordConfirmationCancelledError') {
			return t('unterweisung', 'Password confirmation was cancelled.')
		}
		return t('unterweisung', 'Something went wrong. Please try again.')
	}
	const texte: Record<string, () => string> = {
		plus_noetig: () => t('unterweisung', 'This needs Plus ({funktion}).', { funktion: plusName(e.funktion) }),
		nicht_gefunden: () => t('unterweisung', 'Not found or no access.'),
		verboten: () => t('unterweisung', 'You are not allowed to do this.'),
		netz: () => t('unterweisung', 'The server could not be reached.'),
		server: () => t('unterweisung', 'The server could not complete the request. Please try again later.'),
		zu_viele: () => t('unterweisung', 'Too many requests. Please wait a moment.'),
		neue_fassung: () => t('unterweisung', 'A new version was published in the meantime. Please read it again.'),
		gelesen: () => t('unterweisung', 'Please confirm that you have read and understood the content.'),
		doppelt: () => t('unterweisung', 'This confirmation has already been recorded.'),
		gleichzeitig: () => t('unterweisung', 'Someone else changed this at the same time. Please reload and try again.'),
		sprache: () => t('unterweisung', 'This language is not available.'),
		sprachen: () => t('unterweisung', 'Please keep between 1 and 12 languages.'),
		titel: () => t('unterweisung', 'Please enter a title (up to 200 characters) in every language.'),
		einleitung: () => t('unterweisung', 'The introduction is too long (up to 4000 characters).'),
		abschnitte: () => t('unterweisung', 'Please check the sections: up to 40, titles up to 200 and texts up to 20000 characters.'),
		quiz: () => t('unterweisung', 'Please check the quiz: every question needs text, 2 to 8 answers without empty ones and at least one correct answer.'),
		leer: () => t('unterweisung', 'Every language needs an introduction, a section or a document before publishing.'),
		datei: () => t('unterweisung', 'The document could not be used.'),
		datei_typ: () => t('unterweisung', 'Only PDF, PNG, JPEG, ODT and DOCX files can be attached.'),
		datei_gross: () => t('unterweisung', 'The document is too large (up to 25 MB).'),
		einstellungen: () => t('unterweisung', 'Please check the settings: deadline 1 to 365 days, pass mark 0 to 100 %.'),
		status: () => t('unterweisung', 'This status change is not possible. Publish the content first.'),
		archiviert: () => t('unterweisung', 'Archived content cannot be changed. Activate it again first.'),
		unveraendert: () => t('unterweisung', 'Nothing has changed since the last version.'),
		hat_bestaetigungen: () => t('unterweisung', 'This content already has confirmations and cannot be deleted. Archive it instead.'),
		gruppe: () => t('unterweisung', 'This group does not exist.'),
		paket: () => t('unterweisung', 'The package data is invalid.'),
		kein_paket: () => t('unterweisung', 'This content was not created from a package.'),
		paket_fehlt: () => t('unterweisung', 'This package is not available on this server at the moment.'),
		plaetze: () => t('unterweisung', 'There are more active participants than your Plus plan includes. Existing content and links keep working; new packages and links need a larger plan.'),
		schon_storniert: () => t('unterweisung', 'This entry has already been cancelled.'),
		datei_download: () => t('unterweisung', 'This file was shared with you without download permission and cannot be used here.'),
		grund: () => t('unterweisung', 'The reason can be at most 100 characters long.'),
		link: () => t('unterweisung', 'Please check the link: a name is required, the end date must lie in the future (up to 3 years), the limit up to 100000.'),
		bezeichnung: () => t('unterweisung', 'The name is too long (up to 100 characters).'),
		zusatz_frage: () => t('unterweisung', 'The extra question is too long (up to 60 characters).'),
		zu_viele_links: () => t('unterweisung', 'A content can have up to 50 links.'),
		hat_teilnahmen: () => t('unterweisung', 'This link has already been used and cannot be deleted. Switch it off instead.'),
		name: () => t('unterweisung', 'The name is too long.'),
	}
	const f = texte[e.code]
	return f ? f() : t('unterweisung', 'Error: {code}', { code: e.code })
}

/** Block eines Textes: Absatz oder Aufzählung (Zeilen, die mit „- “ beginnen). Wie Daten::bloecke in PHP. */
export type Block = { art: 'absatz', text: string } | { art: 'liste', punkte: string[] }

/**
 * Reinen Text in Absätze und Aufzählungen zerlegen. Leerzeilen trennen Absätze; Zeilen mit „- “, „– “ oder „• “ am Anfang
 * werden zu einer Liste. Ergebnis wird nur als Text ausgegeben (nie als HTML).
 */
export function bloecke(text: string): Block[] {
	const aus: Block[] = []
	let absatz: string[] = []
	let liste: string[] = []
	const absatzEnde = () => {
		if (absatz.length) {
			aus.push({ art: 'absatz', text: absatz.join('\n') })
			absatz = []
		}
	}
	const listeEnde = () => {
		if (liste.length) {
			aus.push({ art: 'liste', punkte: liste })
			liste = []
		}
	}
	for (const zeile of text.replace(/\r\n?/g, '\n').split('\n')) {
		const punkt = /^\s*[-–•]\s+(.*)$/.exec(zeile)
		if (punkt) {
			absatzEnde()
			liste.push(punkt[1])
		} else if (zeile.trim() === '') {
			absatzEnde()
			listeEnde()
		} else {
			listeEnde()
			absatz.push(zeile)
		}
	}
	absatzEnde()
	listeEnde()
	return aus
}
