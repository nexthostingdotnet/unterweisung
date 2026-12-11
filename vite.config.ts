// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { createAppConfig } from '@nextcloud/vite-config'
import { join, resolve } from 'path'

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
		extractLicenseInformation: true,
		thirdPartyLicense: false,
	},
)
