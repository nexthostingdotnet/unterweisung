<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Entwurf bearbeiten: Sprachen, Texte, Abschnitte, Quiz, Einstellungen, Dokument aus Dateien. Speichern ändert nur
  - den Entwurf; erst „Veröffentlichen“ macht daraus eine neue Version, auf die sich Bestätigungen beziehen.
-->
<template>
	<div class="uw-editor">
		<NcNoteCard v-if="nurLesen" type="warning">
			{{ t('unterweisung', 'This content is archived and cannot be changed. Activate it again to edit it.') }}
		</NcNoteCard>
		<NcNoteCard type="info">
			<p>{{ t('unterweisung', 'Confirmations always refer to one published version. Saving changes only the draft. Publishing creates version {version}; everyone assigned then has to confirm again.', { version: inhalt.version + 1 }) }}</p>
			<p v-if="inhalt.version > 0 && inhalt.geaendert_seit_fassung">
				{{ t('unterweisung', 'The draft differs from the published version {version}.', { version: inhalt.version }) }}
			</p>
		</NcNoteCard>

		<section v-if="entwurf.paket" class="uw-kasten">
			<h3>{{ t('unterweisung', 'Content package') }}</h3>
			<p>{{ t('unterweisung', 'Created from a content package: version {version}, as of {stand}.', { version: entwurf.paket.version, stand: tagDatum(entwurf.paket.stand) }) }}</p>
			<p v-if="(entwurf.paket.norm ?? []).length" class="uw-leise">
				{{ t('unterweisung', 'References: {liste}', { liste: (entwurf.paket.norm ?? []).join('; ') }, ROH) }}
			</p>
			<TextBloecke v-if="entwurf.paket.hinweis" :text="entwurf.paket.hinweis" />
			<NcButton :disabled="arbeitet || nurLesen" @click="paketHolen">
				{{ t('unterweisung', 'Get current package state') }}
			</NcButton>
			<PlusHinweis v-if="!plus.hat('pakete')" funktion="pakete" />
		</section>

		<div class="uw-sprachen" role="group" :aria-label="t('unterweisung', 'Language to edit')">
			<NcButton v-for="code in sprachCodes"
				:key="code"
				:variant="code === aktiv ? 'primary' : 'secondary'"
				:aria-pressed="code === aktiv ? 'true' : 'false'"
				@click="aktiv = code">
				{{ sprachName(code) }}{{ code === entwurf.standard ? ' (' + t('unterweisung', 'default') + ')' : '' }}
			</NcButton>
		</div>

		<fieldset class="uw-editor__form" :disabled="nurLesen || arbeitet">
			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'Languages') }}</h3>
				<div class="uw-zeile">
					<label class="uw-feld">
						<span>{{ t('unterweisung', 'Default language') }}</span>
						<select v-model="entwurf.standard">
							<option v-for="code in sprachCodes" :key="code" :value="code">{{ sprachName(code) }}</option>
						</select>
					</label>
					<label v-if="sprachCodes.length < MAX_SPRACHEN" class="uw-feld">
						<span>{{ t('unterweisung', 'Add language') }}</span>
						<select v-model="neueSprache">
							<option value="">{{ t('unterweisung', 'Choose …') }}</option>
							<option v-for="code in freieSprachen" :key="code" :value="code">{{ sprachName(code) }}</option>
						</select>
					</label>
					<NcButton v-if="sprachCodes.length < MAX_SPRACHEN" :disabled="!neueSprache" @click="spracheNeu">
						{{ t('unterweisung', 'Add') }}
					</NcButton>
					<NcButton v-if="sprachCodes.length > 1" variant="tertiary" @click="spracheWeg">
						{{ t('unterweisung', 'Remove {sprache}', { sprache: sprachName(aktiv) }) }}
					</NcButton>
				</div>
				<p class="uw-leise">
					{{ t('unterweisung', 'A new language starts as a copy of the default language. Translate it before publishing. Participants see their own language if available, otherwise the default language.') }}
				</p>
			</section>

			<section v-if="s" class="uw-kasten" :lang="aktiv.replace('_', '-')">
				<h3>{{ t('unterweisung', 'Text ({sprache})', { sprache: sprachName(aktiv) }) }}</h3>
				<NcTextField v-model="s.titel" :label="t('unterweisung', 'Title')" :maxlength="200" />
				<NcTextArea v-model="s.einleitung"
					:label="t('unterweisung', 'Introduction')"
					:maxlength="4000"
					rows="4"
					resize="vertical" />
				<p class="uw-leise">
					{{ t('unterweisung', 'Plain text. An empty line starts a new paragraph, lines starting with “- ” become a list.') }}
				</p>

				<div v-for="(a, i) in s.abschnitte" :key="'a' + i" class="uw-editor__abschnitt">
					<h4>{{ t('unterweisung', 'Section {nr}', { nr: i + 1 }) }}</h4>
					<NcTextField v-model="a.titel" :label="t('unterweisung', 'Section title')" :maxlength="200" />
					<NcTextArea v-model="a.text"
						:label="t('unterweisung', 'Section text')"
						:maxlength="20000"
						rows="8"
						resize="vertical" />
					<div class="uw-zeile">
						<NcButton variant="tertiary" :disabled="i === 0" @click="s.abschnitte = verschieben(s.abschnitte, i, -1)">
							{{ t('unterweisung', 'Move up') }}
						</NcButton>
						<NcButton variant="tertiary" :disabled="i === s.abschnitte.length - 1" @click="s.abschnitte = verschieben(s.abschnitte, i, 1)">
							{{ t('unterweisung', 'Move down') }}
						</NcButton>
						<NcButton variant="tertiary" @click="s.abschnitte.splice(i, 1)">
							{{ t('unterweisung', 'Remove section') }}
						</NcButton>
					</div>
				</div>
				<NcButton :disabled="s.abschnitte.length >= MAX_ABSCHNITTE" @click="s.abschnitte.push({ titel: '', text: '' })">
					{{ t('unterweisung', 'Add section') }}
				</NcButton>
			</section>

			<section v-if="s" class="uw-kasten" :lang="aktiv.replace('_', '-')">
				<h3>{{ t('unterweisung', 'Quiz ({sprache})', { sprache: sprachName(aktiv) }) }}</h3>
				<p class="uw-leise">
					{{ t('unterweisung', 'Optional. A question is answered correctly when exactly the correct answers are chosen. With several correct answers participants see checkboxes.') }}
				</p>
				<div v-for="(q, nr) in s.quiz" :key="'q' + nr" class="uw-editor__frage">
					<h4>{{ t('unterweisung', 'Question {nr}', { nr: nr + 1 }) }}</h4>
					<NcTextArea v-model="q.frage"
						:label="t('unterweisung', 'Question')"
						:maxlength="500"
						rows="2" />
					<div v-for="(_, i) in q.antworten" :key="'x' + i" class="uw-editor__antwort">
						<span class="uw-editor__nr" aria-hidden="true">{{ i + 1 }}</span>
						<NcTextField v-model="q.antworten[i]"
							class="uw-editor__text"
							:label="t('unterweisung', 'Answer {nr}', { nr: i + 1 })"
							:maxlength="500" />
						<NcCheckboxRadioSwitch class="uw-editor__richtig"
							:model-value="q.richtig.includes(i)"
							@update:model-value="(an: boolean) => s && (s.quiz[nr] = richtigSetzen(q, i, an))">
							{{ t('unterweisung', 'Correct') }}
							<span class="hidden-visually">{{ t('unterweisung', '(answer {nr})', { nr: i + 1 }) }}</span>
						</NcCheckboxRadioSwitch>
						<NcButton class="uw-editor__weg"
							variant="tertiary"
							:disabled="q.antworten.length <= 2"
							:aria-label="t('unterweisung', 'Remove answer {nr}', { nr: i + 1 })"
							@click="s && (s.quiz[nr] = antwortEntfernen(q, i))">
							{{ t('unterweisung', 'Remove') }}
						</NcButton>
					</div>
					<p v-if="q.richtig.length === 0" class="uw-fehlertext">
						{{ t('unterweisung', 'Mark at least one answer as correct.') }}
					</p>
					<div class="uw-zeile">
						<NcButton :disabled="q.antworten.length >= MAX_ANTWORTEN" @click="q.antworten.push('')">
							{{ t('unterweisung', 'Add answer') }}
						</NcButton>
						<NcButton variant="tertiary" :disabled="nr === 0" @click="s.quiz = verschieben(s.quiz, nr, -1)">
							{{ t('unterweisung', 'Move up') }}
						</NcButton>
						<NcButton variant="tertiary" :disabled="nr === s.quiz.length - 1" @click="s.quiz = verschieben(s.quiz, nr, 1)">
							{{ t('unterweisung', 'Move down') }}
						</NcButton>
						<NcButton variant="tertiary" @click="s.quiz.splice(nr, 1)">
							{{ t('unterweisung', 'Remove question') }}
						</NcButton>
					</div>
				</div>
				<NcButton :disabled="s.quiz.length >= MAX_FRAGEN" @click="s.quiz.push(neueFrage())">
					{{ t('unterweisung', 'Add question') }}
				</NcButton>
			</section>

			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'Settings') }}</h3>
				<div class="uw-zeile">
					<label class="uw-feld">
						<span>{{ t('unterweisung', 'Repeat') }}</span>
						<select v-model.number="einst.wiederholung_monate">
							<option v-for="m in WIEDERHOLUNG" :key="m" :value="m">{{ wiederholungText(m) }}</option>
						</select>
					</label>
					<label class="uw-feld">
						<span>{{ t('unterweisung', 'Deadline in days') }}</span>
						<input v-model.number="einst.frist_tage"
							type="number"
							min="1"
							max="365"
							step="1">
					</label>
					<label class="uw-feld">
						<span>{{ t('unterweisung', 'Quiz pass mark in %') }}</span>
						<input v-model.number="einst.quiz_mindest"
							type="number"
							min="0"
							max="100"
							step="1">
					</label>
				</div>
				<p class="uw-leise">
					{{ t('unterweisung', 'The deadline counts from the assignment, a new version or the repetition date. With a repetition, each person confirms again that many months after their last confirmation.') }}
				</p>
			</section>

			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'Document') }}</h3>
				<p v-if="entwurf.datei">
					{{ entwurf.datei.name }} <span class="uw-leise">({{ groesse(entwurf.datei.groesse) }})</span>
				</p>
				<p v-else class="uw-leise">
					{{ t('unterweisung', 'No document attached.') }}
				</p>
				<div class="uw-zeile">
					<NcButton @click="dokumentWaehlen">
						{{ entwurf.datei ? t('unterweisung', 'Replace document from Files') : t('unterweisung', 'Choose document from Files') }}
					</NcButton>
					<NcButton v-if="entwurf.datei" variant="tertiary" @click="dokumentEntfernen">
						{{ t('unterweisung', 'Remove document') }}
					</NcButton>
				</div>
				<p class="uw-leise">
					{{ t('unterweisung', 'PDF, PNG, JPEG, ODT or DOCX up to 25 MB. A copy is stored with the version, so later changes in Files do not change what was confirmed.') }}
				</p>
			</section>
		</fieldset>

		<div class="uw-editor__leiste">
			<span class="uw-leise" role="status">
				{{ geaendert ? t('unterweisung', 'Unsaved changes') : t('unterweisung', 'All changes saved') }}
			</span>
			<NcButton :disabled="nurLesen || arbeitet || !geaendert" @click="speichern()">
				{{ t('unterweisung', 'Save draft') }}
			</NcButton>
			<NcButton variant="primary" :disabled="nurLesen || arbeitet" @click="veroeffentlichen">
				{{ t('unterweisung', 'Publish as version {version}', { version: inhalt.version + 1 }) }}
			</NcButton>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { EntwurfDaten, InhaltVoll } from '../api.ts'

import { getFilePickerBuilder, showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import TextBloecke from '../components/TextBloecke.vue'
import PlusHinweis from './PlusHinweis.vue'
import { ApiFehler, api } from '../api.ts'
import {
	antwortEntfernen, entwurfAus, luecken, MAX_ABSCHNITTE, MAX_ANTWORTEN, MAX_FRAGEN, MAX_SPRACHEN, MIME, neueFrage, richtigSetzen,
	spracheEntfernen, spracheHinzufuegen, verschieben, WIEDERHOLUNG,
} from '../entwurf.ts'
import { fragen, waehlenLassen } from '../frage.ts'
import { usePlus } from '../lizenz/usePlus.ts'
import { fehlerText, groesse, ROH, SPRACH_AUSWAHL, sprachName, tagDatum, wiederholungText } from '../texte.ts'
import { bewachen } from '../ungespeichert.ts'

const props = defineProps<{ inhalt: InhaltVoll }>()
const emit = defineEmits<{ aktualisiert: [inhalt: InhaltVoll] }>()

const plus = usePlus()
const entwurf = ref<EntwurfDaten>(entwurfAus(props.inhalt.daten))
const einst = reactive({ wiederholung_monate: 0, frist_tage: 30, quiz_mindest: 80 })
const aktiv = ref(entwurf.value.standard)
const neueSprache = ref('')
const arbeitet = ref(false)
const gespeichert = ref('')

const nurLesen = computed(() => props.inhalt.status === 'archiv')
const sprachCodes = computed(() => Object.keys(entwurf.value.sprachen).sort())
const freieSprachen = computed(() => SPRACH_AUSWAHL.filter((c) => !entwurf.value.sprachen[c]))
const s = computed(() => entwurf.value.sprachen[aktiv.value])

function stand(): string {
	return JSON.stringify({ d: entwurf.value, e: einst })
}

const geaendert = computed(() => stand() !== gespeichert.value)

function uebernehmen(v: InhaltVoll): void {
	entwurf.value = entwurfAus(v.daten)
	einst.wiederholung_monate = v.wiederholung_monate
	einst.frist_tage = v.frist_tage
	einst.quiz_mindest = v.quiz_mindest
	if (!entwurf.value.sprachen[aktiv.value]) {
		aktiv.value = entwurf.value.standard
	}
	gespeichert.value = stand()
}

watch(() => props.inhalt, uebernehmen, { immediate: true })

/** Beim Verlassen der Seite mit ungespeicherten Änderungen fragt der Browser nach. */
function warnen(e: BeforeUnloadEvent): void {
	if (geaendert.value) {
		e.preventDefault()
	}
}
onMounted(() => window.addEventListener('beforeunload', warnen))
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnen))

/** Wechsel innerhalb der App (anderer Reiter, Navigation, Zurück): speichern, verwerfen oder bleiben. */
async function darfWeg(): Promise<boolean> {
	const wahl = await waehlenLassen(
		t('unterweisung', 'Unsaved changes'),
		t('unterweisung', 'The draft has unsaved changes. Save them before you leave?'),
		t('unterweisung', 'Save draft'),
		t('unterweisung', 'Discard changes'),
	)
	return wahl === 'nein' || (wahl === 'ja' && await speichern())
}

let wacheAus: (() => void) | null = null
watch(geaendert, (an) => {
	wacheAus?.()
	wacheAus = an ? bewachen(darfWeg) : null
})
onBeforeUnmount(() => wacheAus?.())

function spracheNeu(): void {
	if (!neueSprache.value) {
		return
	}
	entwurf.value = spracheHinzufuegen(entwurf.value, neueSprache.value)
	aktiv.value = neueSprache.value
	neueSprache.value = ''
}

async function spracheWeg(): Promise<void> {
	const code = aktiv.value
	if (!await fragen(
		t('unterweisung', 'Remove language'),
		t('unterweisung', 'Remove {sprache} with its texts and questions from the draft?', { sprache: sprachName(code) }),
		t('unterweisung', 'Remove'),
		true,
	)) {
		return
	}
	entwurf.value = spracheEntfernen(entwurf.value, code)
	aktiv.value = entwurf.value.standard
}

/** Entwurf speichern. Liefert false, wenn es nicht geklappt hat (Fehler wurde gemeldet). */
async function speichern(dateiBehalten = true): Promise<boolean> {
	arbeitet.value = true
	try {
		const v = await api<InhaltVoll>('put', 'inhalte/' + props.inhalt.id, {
			daten: entwurf.value,
			wiederholung_monate: Math.trunc(Number(einst.wiederholung_monate)),
			frist_tage: Math.trunc(Number(einst.frist_tage)),
			quiz_mindest: Math.trunc(Number(einst.quiz_mindest)),
			datei_behalten: dateiBehalten,
		})
		emit('aktualisiert', v)
		return true
	} catch (e) {
		showError(fehlerText(e))
		return false
	} finally {
		arbeitet.value = false
	}
}

async function vorherSpeichern(): Promise<boolean> {
	return !geaendert.value || await speichern()
}

async function veroeffentlichen(): Promise<void> {
	const offen = luecken(entwurf.value)
	if (!await fragen(
		t('unterweisung', 'Publish version {version}', { version: props.inhalt.version + 1 }),
		(offen > 0 ? n('unterweisung', 'The text still contains %n passage in square brackets to fill in.', 'The text still contains %n passages in square brackets to fill in.', offen) + ' ' : '') + t('unterweisung', 'The draft becomes version {version}. Everyone assigned is asked to read and confirm this version; earlier confirmations stay recorded for their version.', { version: props.inhalt.version + 1 }),
		t('unterweisung', 'Publish'),
	)) {
		return
	}
	if (!await vorherSpeichern()) {
		return
	}
	arbeitet.value = true
	try {
		const v = await api<InhaltVoll>('post', 'inhalte/' + props.inhalt.id + '/veroeffentlichen')
		showSuccess(t('unterweisung', 'Version {version} published.', { version: v.neue_version ?? v.version }))
		emit('aktualisiert', v)
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

async function dokumentWaehlen(): Promise<void> {
	let dateiId: number | undefined
	try {
		const knoten = await getFilePickerBuilder(t('unterweisung', 'Choose a document'))
			.setMultiSelect(false)
			.setMimeTypeFilter(MIME)
			.addButton({ label: t('unterweisung', 'Attach'), variant: 'primary', callback: () => undefined })
			.build()
			.pickNodes()
		dateiId = knoten[0]?.fileid
	} catch {
		return // Auswahl abgebrochen
	}
	if (dateiId === undefined || !await vorherSpeichern()) {
		return
	}
	arbeitet.value = true
	try {
		const v = await api<InhaltVoll>('post', 'inhalte/' + props.inhalt.id + '/dokument', { datei_id: dateiId })
		showSuccess(t('unterweisung', 'Document attached to the draft.'))
		emit('aktualisiert', v)
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

async function dokumentEntfernen(): Promise<void> {
	if (await speichern(false)) {
		showSuccess(t('unterweisung', 'Document removed from the draft.'))
	}
}

async function paketHolen(): Promise<void> {
	if (!await fragen(
		t('unterweisung', 'Get current package state'),
		t('unterweisung', 'Texts and questions of the draft are replaced by the current state of the package. Your own changes to the draft are lost. The published version stays until you publish again.'),
		t('unterweisung', 'Replace draft'),
		true,
	)) {
		return
	}
	arbeitet.value = true
	try {
		await api('post', 'inhalte/' + props.inhalt.id + '/paket')
		const v = await api<InhaltVoll>('get', 'inhalte/' + props.inhalt.id)
		showSuccess(t('unterweisung', 'The draft now has the current package state. Check it and publish it.'))
		emit('aktualisiert', v)
	} catch (e) {
		showError(e instanceof ApiFehler && e.code === 'plus_noetig'
			? t('unterweisung', 'Updating from a content package needs Plus. The content itself stays usable.')
			: fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}
</script>

<style scoped>
.uw-editor__form {
	border: none;
	padding: 0;
	margin: 0;
	min-width: 0;
}

.uw-sprachen {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
	margin-block-end: calc(var(--default-grid-baseline) * 3);
}

.uw-editor__abschnitt,
.uw-editor__frage {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	padding-block: calc(var(--default-grid-baseline) * 3);
	border-block-start: 1px solid var(--color-border);
}

.uw-editor__frage {
	container-type: inline-size;
}

.uw-editor__antwort {
	display: grid;
	grid-template-columns: auto minmax(0, 1fr) auto auto;
	align-items: end;
	gap: calc(var(--default-grid-baseline) * 2);
}

.uw-editor__nr {
	align-self: center;
	min-width: 2ch;
	font-weight: bold;
	text-align: end;
}

/* Schmale Fläche: die Antwort bekommt die ganze Zeile, darunter „Richtig“ links und „Entfernen“ rechts */
@container (max-width: 480px) {
	.uw-editor__antwort {
		grid-template-columns: auto minmax(0, 1fr) auto;
		align-items: center;
	}

	.uw-editor__text {
		grid-column: 2 / -1;
	}

	.uw-editor__nr {
		align-self: end;
		padding-block-end: calc(var(--default-grid-baseline) * 3);
	}

	.uw-editor__richtig {
		grid-column: 2;
		grid-row: 2;
	}

	.uw-editor__weg {
		grid-column: 3;
		grid-row: 2;
	}
}

.uw-editor__leiste {
	position: sticky;
	bottom: 0;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: flex-end;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3);
	background-color: var(--color-main-background);
	border-block-start: 1px solid var(--color-border);
}
</style>
