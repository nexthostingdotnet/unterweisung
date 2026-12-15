// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { createAppConfig } from '@nextcloud/vite-config'
import { join, resolve } from 'path'

// Die Plus-Seite (Kopie des Lizenzpakets, nicht änderbar) bekommt die Paketnamen dieser App: siehe src/plusTexteApp.ts
const paketNamen = {
	name: 'unterweisung-paketnamen',
	enforce: 'pre' as const,
	resolveId(quelle: string, importer?: string) {
		if (quelle === './plusTexte.ts' && importer !== undefined && /src[\/]lizenz[\/]PlusSeite.vue$/.test(importer.split('?')[0])) {
			return resolve(join('src', 'plusTexteApp.ts'))
		}
		return null
	},
}

export default createAppConfig(
	{
		main: resolve(join('src', 'main.ts')),
		einstellungen: resolve(join('src', 'einstellungen.ts')),
		teilnahme: resolve(join('src', 'teilnahme', 'teilnahme.ts')),
	},
	{
		createEmptyCSSEntryPoints: true,
		// CSS als Datei: die öffentliche Teilnahmeseite erlaubt keine Inline-Styles und kein JavaScript (CSP)
		inlineCSS: false,
		config: { plugins: [paketNamen] },
		extractLicenseInformation: true,
		thirdPartyLicense: false,
	},
)
