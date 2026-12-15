// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
// Eigene, schlichte Symbole (24 × 24, currentColor) für die Navigation.

function svg(pfad: string): string {
	return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" fill-rule="evenodd" d="${pfad}"/></svg>`
}

const BLATT = 'M6 2h9l5 5v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM7 4v16h10V9h-4V4z'

export const ICONS = {
	meine: svg(BLATT + 'M9.2 14.3l1.3-1.3 1.5 1.5 3-3 1.3 1.3-4.3 4.3z'),
	inhalte: svg(BLATT + 'M9 11h6v1.6H9zm0 3.2h6v1.6H9zm0 3.2h4v1.6H9z'),
	pakete: svg('M12 2l9 4.5v11L12 22l-9-4.5v-11zm0 2.2L6 7.2l6 3 6-3zM5 8.9v7.4l6 3v-7.4zm14 0l-6 3v7.4l6-3z'),
	nachweis: svg('M12 2 3 6v5c0 5.2 3.8 10 9 11 5.2-1 9-5.8 9-11V6l-9-4zm-1.2 14.6-3.9-3.9 1.4-1.4 2.5 2.5 5.3-5.3 1.4 1.4-6.7 6.7z'),
	einstellungen: svg('M4 6h9v2H4zm11-1.5h2V6h3v2h-3v1.5h-2zM4 11h3v2H4zm5-1.5h2V11h9v2h-9v1.5H9zM4 16h11v2H4zm13-1.5h2V16h1v2h-1v1.5h-2z'),
}
