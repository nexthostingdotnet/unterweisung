// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Anzeigenamen der Inhaltspakete dieser App für den Abschnitt „Gepflegte Inhalte“ der Plus-Seite. Die Plus-Seite selbst
// (src/lizenz, Kopie des Lizenzpakets) kennt nur die Namen anderer Apps und zeigt sonst den Rohschlüssel. vite.config.ts
// leitet ihren Import von plusTexte.ts hierher um; alles andere (genau die Namen, die PlusSeite.vue braucht) kommt unverändert aus dem Lizenzpaket.
import { t } from '@nextcloud/l10n'
import { inhaltName as paketName } from './lizenz/plusTexte.ts'

// Alles Übrige unverändert aus dem Lizenzpaket (bei neuen Exporten von plusTexte.ts hier ergänzen).
export {
	ablehnungText, appAnzeigename, datum, datumZeit, fehlerText, GITHUB_ISSUES, hinweisText, imTestText, imTestTextFuer,
	INHALTE_AENDERUNGEN, inhaltZustand, STORE_BEWERTUNG, tageBis,
} from './lizenz/plusTexte.ts'

/** Pakete dieser App (wie PaketQuelle::PAKETE), damit die Paketseite auch ohne Plus zeigt, was es gibt. */
export const PAKETE = ['it_sicherheit', 'phishing', 'datenschutz', 'nis2_leitung']

/** Anzeigename eines Inhaltspakets; unbekannte Schlüssel bleiben roh. */
export function inhaltName(paket: string): string {
	switch (paket) {
	case 'it_sicherheit': return t('unterweisung', 'IT security')
	case 'phishing': return t('unterweisung', 'Phishing')
	case 'datenschutz': return t('unterweisung', 'Data protection')
	case 'nis2_leitung': return t('unterweisung', 'NIS2 training for management')
	default: return paketName(paket)
	}
}
