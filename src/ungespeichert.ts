// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Schutz vor verlorenen Eingaben: Solange der Editor ungespeicherte Änderungen hat, fragt jeder Wechsel innerhalb der
// App nach (Reiter, Navigation, Zurück). routen.ts wechselt die Ansicht erst, wenn verlassen() „ja“ sagt.

type Waechter = () => Promise<boolean>

let waechter: Waechter | null = null

/** Editor anmelden; liefert die Funktion zum Abmelden. Der Wächter liefert true, wenn gewechselt werden darf. */
export function bewachen(w: Waechter): () => void {
	waechter = w
	return () => {
		if (waechter === w) {
			waechter = null
		}
	}
}

/** Ohne Rückfrage weiter (zum Beispiel nach dem Löschen des Inhalts). */
export function wacheAufheben(): void {
	waechter = null
}

export function bewacht(): boolean {
	return waechter !== null
}

/** Darf die Ansicht gewechselt werden? */
export async function verlassen(): Promise<boolean> {
	return waechter === null || await waechter()
}
