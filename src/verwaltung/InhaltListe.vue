<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Verwaltung: alle Inhalte mit Status und Stand, neuer Inhalt, Inhalt aus einer mitgelieferten Vorlage.
-->
<template>
	<section class="uw-seite">
		<h2>{{ t('unterweisung', 'Contents') }}</h2>
		<NcLoadingIcon v-if="laedt && inhalte === null" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="inhalte">
			<NcEmptyContent v-if="inhalte.length === 0"
				:name="t('unterweisung', 'No content yet')"
				:description="t('unterweisung', 'Create a briefing or policy below, start from a template or use a content package.')" />
			<div v-else class="uw-tabelle-rahmen">
				<table class="uw-tabelle">
					<thead>
						<tr>
							<th scope="col">
								{{ t('unterweisung', 'Title') }}
							</th>
							<th scope="col">
								{{ t('unterweisung', 'Status') }}
							</th>
							<th scope="col">
								{{ t('unterweisung', 'Version') }}
							</th>
							<th scope="col">
								{{ t('unterweisung', 'Languages') }}
							</th>
							<th scope="col">
								{{ t('unterweisung', 'Groups') }}
							</th>
							<th scope="col">
								{{ t('unterweisung', 'Done / open / overdue') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="i in inhalte" :key="i.id">
							<td class="uw-tabelle__titel">
								<a :href="'#/inhalte/' + i.id" class="uw-link">{{ i.titel }}</a>
								<span v-if="i.paket" class="uw-leise uw-block">{{ t('unterweisung', 'From content package') }}</span>
							</td>
							<td class="uw-tabelle__status">
								<StatusMarke :status="i.status" />
							</td>
							<td class="uw-tabelle__mehr">
								{{ i.version || '–' }}
							</td>
							<td class="uw-tabelle__mehr">
								{{ i.sprachen.join(', ') }}
							</td>
							<td class="uw-tabelle__mehr">
								{{ (i.gruppen ?? []).map((g) => i.gruppen_namen?.[g] ?? g).join(', ') || '–' }}
							</td>
							<td class="uw-tabelle__zahlen" :data-label="t('unterweisung', 'Done / open / overdue')">
								<template v-if="i.zaehler">
									{{ i.zaehler.erledigt }} / {{ i.zaehler.offen }} / {{ i.zaehler.ueberfaellig }}
								</template>
								<template v-else>
									–
								</template>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'New content') }}</h3>
				<form class="uw-zeile" @submit.prevent="anlegen">
					<NcTextField v-model="neuTitel" :label="t('unterweisung', 'Title')" :maxlength="200" />
					<label class="uw-feld">
						<span>{{ t('unterweisung', 'Language') }}</span>
						<select v-model="neuSprache">
							<option v-for="s in sprachAuswahl" :key="s" :value="s">{{ sprachName(s) }}</option>
						</select>
					</label>
					<NcButton variant="primary" type="submit" :disabled="arbeitet || !neuTitel.trim()">
						{{ t('unterweisung', 'Create') }}
					</NcButton>
				</form>
			</section>

			<section v-for="v in vorlagen" :key="v.name" class="uw-kasten">
				<h3>{{ vorlageName(v.name) }}</h3>
				<p class="uw-leise">
					{{ vorlageText(v.name) }}
				</p>
				<fieldset class="uw-sprachwahl">
					<legend>{{ t('unterweisung', 'Languages') }}</legend>
					<NcCheckboxRadioSwitch v-for="s in v.sprachen"
						:key="s"
						:model-value="vorlageSprachen(v.name).includes(s)"
						@update:model-value="(an: boolean) => vorlageSpracheSetzen(v.name, s, an)">
						{{ sprachName(s) }}
					</NcCheckboxRadioSwitch>
				</fieldset>
				<NcButton :disabled="arbeitet || vorlageSprachen(v.name).length === 0" @click="vorlageAnlegen(v)">
					{{ t('unterweisung', 'Create from template') }}
				</NcButton>
			</section>

			<p>
				<a href="#/pakete" class="uw-link">{{ t('unterweisung', 'Use a content package') }}</a>
			</p>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { InhaltKurz, Vorlage } from '../api.ts'

import { showError } from '@nextcloud/dialogs'
import { getLanguage, t } from '@nextcloud/l10n'
import { onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import StatusMarke from '../components/StatusMarke.vue'
import { api } from '../api.ts'
import { gehe } from '../routen.ts'
import { fehlerText, SPRACH_AUSWAHL, sprachName } from '../texte.ts'

const inhalte = ref<InhaltKurz[] | null>(null)
const vorlagen = ref<Vorlage[]>([])
const laedt = ref(false)
const fehler = ref('')
const arbeitet = ref(false)
const neuTitel = ref('')
const eigeneSprache = getLanguage().split(/[-_]/)[0]
const sprachAuswahl = SPRACH_AUSWAHL
const neuSprache = ref(SPRACH_AUSWAHL.includes(eigeneSprache) ? eigeneSprache : 'en')
const vorlageWahl = reactive<Record<string, string[]>>({})

function vorlageName(name: string): string {
	return name === 'arbeitsschutz' ? t('unterweisung', 'Occupational safety briefing (template)') : name
}

function vorlageText(name: string): string {
	return name === 'arbeitsschutz'
		? t('unterweisung', 'A skeleton to fill in with the results of your own risk assessment. Replace every passage in square brackets before publishing.')
		: ''
}

function vorlageSprachen(name: string): string[] {
	return vorlageWahl[name] ?? []
}

function vorlageSpracheSetzen(name: string, s: string, an: boolean): void {
	const alt = vorlageSprachen(name).filter((x) => x !== s)
	vorlageWahl[name] = an ? [...alt, s] : alt
}

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		const r = await api<{ inhalte: InhaltKurz[], vorlagen: Vorlage[] }>('get', 'inhalte')
		inhalte.value = r.inhalte
		vorlagen.value = r.vorlagen
		for (const v of r.vorlagen) {
			if (vorlageWahl[v.name] === undefined) {
				vorlageWahl[v.name] = v.sprachen.includes(eigeneSprache) ? [eigeneSprache] : (v.sprachen.includes('en') ? ['en'] : v.sprachen.slice(0, 1))
			}
		}
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laedt.value = false
	}
}

async function anlegen(): Promise<void> {
	arbeitet.value = true
	try {
		const r = await api<{ id: number }>('post', 'inhalte', { titel: neuTitel.value.trim(), sprache: neuSprache.value })
		neuTitel.value = ''
		gehe({ seite: 'inhalt', id: r.id, tab: 'inhalt' })
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

async function vorlageAnlegen(v: Vorlage): Promise<void> {
	const sprachen = vorlageSprachen(v.name)
	arbeitet.value = true
	try {
		const standard = sprachen.includes(eigeneSprache) ? eigeneSprache : (sprachen.includes('en') ? 'en' : sprachen[0])
		const r = await api<{ id: number }>('post', 'vorlagen/' + v.name, { sprachen, standard })
		gehe({ seite: 'inhalt', id: r.id, tab: 'inhalt' })
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

onMounted(laden)
</script>
