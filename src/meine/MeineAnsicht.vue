<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eine Unterweisung lesen und bestätigen: Sprache, Text, Dokument, Quiz, „gelesen und verstanden“. Ausgewertet und
  - gespeichert wird auf dem Server; die Bestätigung gilt genau der angezeigten Version (Version und Hash).
-->
<template>
	<section class="uw-seite uw-ansicht">
		<p>
			<a href="#/meine" class="uw-zurueck">{{ t('unterweisung', 'Back to my briefings') }}</a>
		</p>
		<NcLoadingIcon v-if="laedt && !ansicht" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<article v-else-if="ansicht" :lang="ansicht.sprache.replace('_', '-')">
			<header class="uw-ansicht__kopf">
				<h2>{{ ansicht.inhalt.titel }}</h2>
				<p class="uw-leise">
					{{ t('unterweisung', 'Version {version}, published on {datum}', { version: ansicht.version, datum: datum(ansicht.veroeffentlicht) }) }}
				</p>
				<label v-if="ansicht.sprachen.length > 1" class="uw-feld uw-ansicht__sprache">
					<span>{{ t('unterweisung', 'Language') }}</span>
					<select :value="ansicht.sprache" :disabled="laedt" @change="spracheWechseln(($event.target as HTMLSelectElement).value)">
						<option v-for="s in ansicht.sprachen" :key="s" :value="s">{{ sprachName(s) }}</option>
					</select>
				</label>
			</header>

			<NcNoteCard v-if="!ansicht.zugewiesen" type="info">
				{{ t('unterweisung', 'Preview: this content is not assigned to you, so you cannot confirm it.') }}
			</NcNoteCard>
			<NcNoteCard v-else-if="bestaetigtDiese" type="success">
				{{ bestaetigtText }}
			</NcNoteCard>
			<NcNoteCard v-else-if="eintrag && eintrag.status === 'ueberfaellig'" type="warning">
				{{ t('unterweisung', 'The deadline was {datum}. Please read and confirm now.', { datum: datum(eintrag.frist_bis) }) }}
			</NcNoteCard>
			<NcNoteCard v-else-if="eintrag && eintrag.frist_bis" type="info">
				{{ t('unterweisung', 'Please read and confirm by {datum}.', { datum: datum(eintrag.frist_bis) }) }}
			</NcNoteCard>

			<TextBloecke v-if="ansicht.inhalt.einleitung" class="uw-ansicht__einleitung" :text="ansicht.inhalt.einleitung" />

			<section v-for="(a, i) in ansicht.inhalt.abschnitte" :key="i" class="uw-ansicht__abschnitt">
				<h3 v-if="a.titel">
					{{ a.titel }}
				</h3>
				<TextBloecke :text="a.text" />
			</section>

			<p v-if="ansicht.datei" class="uw-ansicht__datei">
				<NcButton :href="dokumentUrl" target="_blank" rel="noopener noreferrer">
					{{ t('unterweisung', 'Open document: {name}', { name: ansicht.datei.name }) }}
				</NcButton>
				<span class="uw-leise">{{ groesse(ansicht.datei.groesse) }}</span>
			</p>

			<aside v-if="ansicht.paket" class="uw-ansicht__paket uw-leise">
				<p>{{ t('unterweisung', 'Content package version {version}, as of {stand}', { version: ansicht.paket.version, stand: tagDatum(ansicht.paket.stand) }) }}</p>
				<p v-if="ansicht.paket.norm.length">
					{{ t('unterweisung', 'References: {liste}', { liste: ansicht.paket.norm.join('; ') }) }}
				</p>
				<TextBloecke v-if="ansicht.paket.hinweis" :text="ansicht.paket.hinweis" />
			</aside>

			<form v-if="ansicht.zugewiesen && !bestaetigtDiese && !quittung" class="uw-ansicht__form" @submit.prevent="absenden">
				<fieldset v-if="ansicht.inhalt.quiz.length" class="uw-quiz">
					<legend>
						<h3>{{ t('unterweisung', 'Questions') }}</h3>
					</legend>
					<p class="uw-leise">
						{{ n('unterweisung', 'Answer the question. At least {prozent} % must be correct.', 'Answer all %n questions. At least {prozent} % must be correct.', ansicht.inhalt.quiz.length, { prozent: ansicht.quiz_mindest }) }}
					</p>
					<fieldset v-for="(q, nr) in ansicht.inhalt.quiz"
						:key="nr"
						:ref="(el) => frageRef(nr, el)"
						tabindex="-1"
						class="uw-quiz__frage"
						:class="{ 'uw-quiz__frage--falsch': falsch.includes(nr) }"
						:aria-describedby="falsch.includes(nr) ? 'uw-falsch-' + nr : undefined">
						<legend>
							<span class="uw-quiz__nr">{{ t('unterweisung', 'Question {nr}', { nr: nr + 1 }) }}</span>
							<span class="uw-quiz__text">{{ q.frage }}</span>
						</legend>
						<p v-if="q.mehrfach" class="uw-leise">
							{{ t('unterweisung', 'Several answers can be correct.') }}
						</p>
						<template v-for="(antwort, i) in q.antworten" :key="i">
							<NcCheckboxRadioSwitch v-if="q.mehrfach"
								:model-value="(auswahl[nr] ?? []).includes(i)"
								:disabled="sendet"
								@update:model-value="(an: boolean) => auswahl = waehlen(auswahl, q, nr, i, an)">
								{{ antwort }}
							</NcCheckboxRadioSwitch>
							<NcCheckboxRadioSwitch v-else
								type="radio"
								:name="'uw-frage-' + nr"
								:value="String(i)"
								:model-value="(auswahl[nr] ?? []).length ? String(auswahl[nr][0]) : ''"
								:disabled="sendet"
								@update:model-value="auswahl = waehlen(auswahl, q, nr, i, true)">
								{{ antwort }}
							</NcCheckboxRadioSwitch>
						</template>
						<p v-if="falsch.includes(nr)" :id="'uw-falsch-' + nr" class="uw-quiz__hinweis">
							{{ t('unterweisung', 'This answer was not correct.') }}
						</p>
					</fieldset>
				</fieldset>

				<NcNoteCard v-if="ergebnis && !ergebnis.bestanden" type="warning">
					<p>{{ t('unterweisung', '{richtig} of {gesamt} answers were correct. At least {prozent} % are needed.', { richtig: ergebnis.richtig, gesamt: ergebnis.gesamt, prozent: ansicht.quiz_mindest }) }}</p>
					<p>{{ t('unterweisung', 'Not correct: {liste}', { liste: falschListe }) }}</p>
					<p>{{ t('unterweisung', 'The answers to these questions were cleared. Please read the content again and try once more.') }}</p>
				</NcNoteCard>

				<NcCheckboxRadioSwitch v-model="gelesen" :disabled="sendet" class="uw-ansicht__gelesen">
					{{ t('unterweisung', 'I have read and understood the content.') }}
				</NcCheckboxRadioSwitch>
				<p v-if="hinweis" class="uw-fehlertext" role="alert">
					{{ hinweis }}
				</p>
				<NcButton variant="primary" type="submit" :disabled="sendet || !gelesen">
					{{ sendet ? t('unterweisung', 'Sending …') : t('unterweisung', 'Confirm') }}
				</NcButton>
			</form>

			<NcNoteCard v-if="quittung" type="success">
				<p>{{ t('unterweisung', 'Confirmation saved on {zeit} (entry no. {seq}).', { zeit: datumZeit(quittung.zeit), seq: quittung.seq }) }}</p>
				<p>{{ t('unterweisung', 'It refers to version {version} of this content.', { version: ansicht.version }) }}</p>
			</NcNoteCard>
		</article>
	</section>
</template>

<script setup lang="ts">
import type { Ansicht, Ergebnis, MeinEintrag } from '../api.ts'
import type { Auswahl } from '../quiz.ts'

import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { computed, nextTick, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import TextBloecke from '../components/TextBloecke.vue'
import { ApiFehler, api, appUrl } from '../api.ts'
import { falscheLeeren, leereAuswahl, offeneFragen, waehlen } from '../quiz.ts'
import { datum, datumZeit, fehlerText, groesse, sprachName, tagDatum } from '../texte.ts'

const props = defineProps<{
	id: number
	eintrag: MeinEintrag | null
}>()

const emit = defineEmits<{ bestaetigt: [] }>()

const ansicht = ref<Ansicht | null>(null)
const laedt = ref(false)
const fehler = ref('')
const auswahl = ref<Auswahl>([])
const gelesen = ref(false)
const sendet = ref(false)
const ergebnis = ref<Ergebnis | null>(null)
const quittung = ref<{ seq: number, zeit: number } | null>(null)
const hinweis = ref('')
const fragen = new Map<number, HTMLElement>()

const dokumentUrl = computed(() => (ansicht.value ? appUrl('/dokument/' + ansicht.value.id + '/' + ansicht.value.version) : ''))
const falsch = computed(() => (ergebnis.value && !ergebnis.value.bestanden ? ergebnis.value.falsch : []))
const falschListe = computed(() => falsch.value.map((nr) => t('unterweisung', 'Question {nr}', { nr: nr + 1 })).join(', '))

/** Schon bestätigt (diese Version), laut Liste oder gerade eben. */
const bestaetigtDiese = computed(() => quittung.value === null && props.eintrag !== null && props.eintrag.status === 'erledigt'
	&& ansicht.value !== null && props.eintrag.letzte_version === ansicht.value.version)

const bestaetigtText = computed(() => {
	const e = props.eintrag
	if (!e) {
		return ''
	}
	return e.naechste
		? t('unterweisung', 'You confirmed version {version} on {datum}. Next confirmation due on {naechste}.', { version: e.letzte_version ?? '', datum: datumZeit(e.letzte), naechste: datum(e.naechste) })
		: t('unterweisung', 'You confirmed version {version} on {datum}.', { version: e.letzte_version ?? '', datum: datumZeit(e.letzte) })
})

function frageRef(nr: number, el: unknown): void {
	if (el instanceof HTMLElement) {
		fragen.set(nr, el)
	} else {
		fragen.delete(nr)
	}
}

async function laden(sprache = ''): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		const a = await api<Ansicht>('get', 'meine/' + props.id, sprache ? { sprache } : undefined)
		ansicht.value = a
		auswahl.value = leereAuswahl(a.inhalt.quiz)
		ergebnis.value = null
		hinweis.value = ''
	} catch (e) {
		fehler.value = fehlerText(e)
		ansicht.value = null
	} finally {
		laedt.value = false
	}
}

function spracheWechseln(s: string): void {
	gelesen.value = false
	laden(s)
}

async function absenden(): Promise<void> {
	const a = ansicht.value
	if (!a || sendet.value) {
		return
	}
	hinweis.value = ''
	if (!gelesen.value) {
		hinweis.value = t('unterweisung', 'Please confirm that you have read and understood the content.')
		return
	}
	const offen = offeneFragen(a.inhalt.quiz, auswahl.value)
	if (offen.length) {
		hinweis.value = t('unterweisung', 'Please answer every question. Missing: {liste}', { liste: offen.map((nr) => nr + 1).join(', ') })
		fragen.get(offen[0])?.focus?.()
		return
	}
	sendet.value = true
	try {
		const r = await api<Ergebnis>('post', 'meine/' + a.id, {
			version: a.version,
			hash: a.hash,
			sprache: a.sprache,
			antworten: auswahl.value,
			gelesen: true,
		})
		ergebnis.value = r
		if (r.bestanden && r.eintrag) {
			quittung.value = { seq: r.eintrag.seq, zeit: r.eintrag.zeit }
			showSuccess(t('unterweisung', 'Thank you. Your confirmation has been saved.'))
			emit('bestaetigt')
		} else {
			auswahl.value = falscheLeeren(auswahl.value, r.falsch)
			await nextTick()
			fragen.get(r.falsch[0])?.scrollIntoView?.({ block: 'center' })
		}
	} catch (e) {
		if (e instanceof ApiFehler && e.code === 'neue_fassung') {
			showError(fehlerText(e))
			gelesen.value = false
			await laden(a.sprache)
		} else {
			hinweis.value = fehlerText(e)
		}
	} finally {
		sendet.value = false
	}
}

watch(() => props.id, () => {
	quittung.value = null
	gelesen.value = false
	laden()
}, { immediate: true })
</script>

<style scoped>
.uw-ansicht article {
	max-width: 800px;
}

.uw-ansicht__kopf {
	margin-block-end: calc(var(--default-grid-baseline) * 4);
}

.uw-ansicht__einleitung,
.uw-ansicht__abschnitt {
	margin-block: calc(var(--default-grid-baseline) * 4);
}

.uw-ansicht__abschnitt h3 {
	margin-block: 0 calc(var(--default-grid-baseline) * 2);
}

.uw-ansicht__datei {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 3);
	margin-block: calc(var(--default-grid-baseline) * 4);
}

.uw-ansicht__paket {
	border-inline-start: 3px solid var(--color-border-dark);
	padding-inline-start: calc(var(--default-grid-baseline) * 3);
	margin-block: calc(var(--default-grid-baseline) * 4);
}

.uw-ansicht__form {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 3);
	margin-block-start: calc(var(--default-grid-baseline) * 6);
	padding-block-start: calc(var(--default-grid-baseline) * 4);
	border-block-start: 1px solid var(--color-border);
}

.uw-quiz {
	width: 100%;
	border: none;
	padding: 0;
	margin: 0;
}

.uw-quiz__frage {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: calc(var(--default-grid-baseline) * 3);
	margin-block: calc(var(--default-grid-baseline) * 3);
}

.uw-quiz__frage--falsch {
	border-color: var(--color-error);
}

.uw-quiz__frage legend {
	display: flex;
	flex-direction: column;
	padding-inline: var(--default-grid-baseline);
}

.uw-quiz__nr {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}

.uw-quiz__text {
	font-weight: bold;
	white-space: pre-line;
}

.uw-quiz__hinweis {
	color: var(--color-error-text);
}
</style>
