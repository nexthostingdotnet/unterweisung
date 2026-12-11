// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Einstieg für die Hauptseite der App (templates/main.php, Element #unterweisung).
import { createApp } from 'vue'
import App from './App.vue'

const ziel = document.getElementById('unterweisung')
if (ziel) {
	createApp(App).mount(ziel)
}
