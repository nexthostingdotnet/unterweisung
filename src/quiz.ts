// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Auswahl im Quiz: je Frage die gewählten Antworten (Nummern). Ausgewertet wird nur auf dem Server
// (Daten::auswerten); die Oberfläche kennt die richtigen Antworten nicht.
import type { QuizFrage } from './api.ts'

export type Auswahl = number[][]

export function leereAuswahl(quiz: QuizFrage[]): Auswahl {
	return quiz.map(() => [])
}

/** Antwort wählen: bei Einfachauswahl ersetzt sie die bisherige, bei Mehrfachauswahl wird sie umgeschaltet. */
export function waehlen(auswahl: Auswahl, frage: QuizFrage, nr: number, i: number, an: boolean): Auswahl {
	const neu = auswahl.map((a) => [...a])
	if (!frage.mehrfach) {
		neu[nr] = an ? [i] : []
		return neu
	}
	const set = new Set(neu[nr] ?? [])
	if (an) {
		set.add(i)
	} else {
		set.delete(i)
	}
	neu[nr] = [...set].sort((x, y) => x - y)
	return neu
}

/** Nummern (0-basiert) der Fragen ohne Antwort. */
export function offeneFragen(quiz: QuizFrage[], auswahl: Auswahl): number[] {
	return quiz.map((_, nr) => nr).filter((nr) => (auswahl[nr] ?? []).length === 0)
}

/** Antworten falsch beantworteter Fragen leeren (für „Erneut versuchen“). */
export function falscheLeeren(auswahl: Auswahl, falsch: number[]): Auswahl {
	return auswahl.map((a, nr) => (falsch.includes(nr) ? [] : [...a]))
}
