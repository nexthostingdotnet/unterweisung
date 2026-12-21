<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Gepflegte Inhaltspakete (Plus „pakete“): Zustand, Version, Stand, Bezüge; als Entwurf übernehmen.
-->
<template>
	<section class="uw-seite">
		<h2>{{ t('unterweisung', 'Content packages') }}</h2>
		<p class="uw-leise">
			{{ t('unterweisung', 'Maintained contents with version, date and references. A package is taken over as a draft: check it, add your own details and publish it yourself.') }}
		</p>
		<p v-if="pakete !== null && !ohnePlus && !fehlende" class="uw-leise">
			{{ t('unterweisung', 'The server fetches packages once a day.') }}
			<template v-if="rolle.admin">
				{{ t('unterweisung', 'You can fetch them now on the Plus page in the administration settings.') }}
				<a :href="plusSeiteUrl()" class="uw-link">{{ t('unterweisung', 'Plus settings') }}</a>
			</template>
			<template v-else>
				{{ t('unterweisung', 'An administrator can fetch them now on the Plus page in the administration settings.') }}
			</template>
		</p>

		<NcLoadingIcon v-if="laedt && pakete === null" :size="32" />
		<template v-else-if="plusFehlt">
			<ul class="uw-paketnamen">
				<li v-for="id in PAKETE" :key="id">
					{{ inhaltName(id) }}
				</li>
			</ul>
			<PlusHinweis funktion="pakete" />
		</template>
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="pakete">
			<p v-if="pakete.length === 0" class="uw-leise">
				{{ t('unterweisung', 'No packages are available yet.') }}
			</p>
			<NcNoteCard v-if="fehlende" type="warning">
				<p>{{ t('unterweisung', 'Some packages are not on this server yet. They arrive with the next daily fetch.') }}</p>
				<template v-if="rolle.admin">
					<p>{{ t('unterweisung', 'To get them right away, open the Plus page and choose “Update now” under “Maintained content”.') }}</p>
					<NcButton :href="plusSeiteUrl()" variant="primary" class="uw-paket-knopf">
						{{ t('unterweisung', 'Plus settings') }}
					</NcButton>
				</template>
				<p v-else>
					{{ t('unterweisung', 'An administrator can fetch them now on the Plus page in the administration settings.') }}
				</p>
			</NcNoteCard>
			<section v-for="p in pakete" :key="p.id" class="uw-kasten">
				<div class="uw-zeile uw-zeile--zwischen">
					<h3>{{ titelVon(p) }}</h3>
					<span :class="nutzbar(p) ? 'uw-gut' : 'uw-leise'">{{ paketZustandText(p.zustand) }}</span>
				</div>
				<p v-if="zusammenfassungVon(p)" class="uw-absatz">
					{{ zusammenfassungVon(p) }}
				</p>
				<dl class="uw-angaben">
					<template v-if="p.version !== null">
						<dt>{{ t('unterweisung', 'Version') }}</dt>
						<dd>{{ p.version }}</dd>
					</template>
					<template v-if="p.stand">
						<dt>{{ t('unterweisung', 'As of') }}</dt>
						<dd>{{ tagDatum(p.stand) }}</dd>
					</template>
					<template v-if="p.norm.length">
						<dt>{{ t('unterweisung', 'References') }}</dt>
						<dd>{{ p.norm.join('; ') }}</dd>
					</template>
					<template v-if="p.sprachen.length">
						<dt>{{ t('unterweisung', 'Languages') }}</dt>
						<dd>{{ p.sprachen.map(sprachName).join(', ') }}</dd>
					</template>
					<template v-if="p.letzter_abruf">
						<dt>{{ t('unterweisung', 'Last fetched') }}</dt>
						<dd>{{ tagDatum(p.letzter_abruf) }}</dd>
					</template>
				</dl>
				<p v-if="p.zustand === 'veraltet'" class="uw-leise">
					{{ t('unterweisung', 'A newer state could not be fetched yet. This state stays usable.') }}
				</p>
				<p v-else-if="p.zustand === 'abgelaufen'" class="uw-leise">
					{{ t('unterweisung', 'This state is too old to be used for new contents. It is updated with the next successful fetch.') }}
				</p>
				<p v-else-if="p.zustand === 'ungueltig'" class="uw-leise">
					{{ t('unterweisung', 'The stored package failed the signature check and is not used. It is fetched again automatically.') }}
				</p>
				<PlusHinweis v-else-if="p.zustand === 'ohne_plus'" funktion="pakete" />

				<div v-if="nutzbar(p)" class="uw-zeile">
					<label v-if="p.sprachen.length > 1" class="uw-feld">
						<span>{{ t('unterweisung', 'Default language of the draft') }}</span>
						<select v-model="sprache[p.id]">
							<option v-for="s in p.sprachen" :key="s" :value="s">{{ sprachName(s) }}</option>
						</select>
					</label>
					<NcButton variant="primary" :disabled="arbeitet" @click="uebernehmen(p)">
						{{ t('unterweisung', 'Use as draft') }}
					</NcButton>
				</div>
			</section>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Paket } from '../api.ts'

import { showError, showSuccess } from '@nextcloud/dialogs'
import { getLanguage, t } from '@nextcloud/l10n'
import { computed, onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import PlusHinweis from './PlusHinweis.vue'
import { ApiFehler, api, plusSeiteUrl } from '../api.ts'
import { inhaltName, PAKETE } from '../plusTexteApp.ts'
import { useRolle } from '../rolle.ts'
import { gehe } from '../routen.ts'
import { fehlerText, paketZustandText, sprachName, tagDatum } from '../texte.ts'

const rolle = useRolle()
const pakete = ref<Paket[] | null>(null)
const laedt = ref(false)
const fehler = ref('')
const plusFehlt = ref(false)
const arbeitet = ref(false)
const sprache = reactive<Record<string, string>>({})
// Ohne Plus gibt es nichts abzurufen: dann nur der Plus-Hinweis, nicht zusätzlich „ruft einmal täglich ab“
const ohnePlus = computed(() => plusFehlt.value || (pakete.value !== null && pakete.value.length > 0 && pakete.value.every((p) => p.zustand === 'ohne_plus')))
// Noch nicht abgerufen (frisch nach dem Start von Plus): oben sagen, wie die Pakete kommen
const fehlende = computed(() => (pakete.value ?? []).some((p) => p.zustand === 'keins'))
const eigene = getLanguage().split(/[-_]/)[0]

function nutzbar(p: Paket): boolean {
	return p.zustand === 'aktuell' || p.zustand === 'veraltet'
}

function spracheFuer(p: Paket): string {
	return p.sprachen.includes(eigene) ? eigene : (p.sprachen.includes('en') ? 'en' : (p.sprachen[0] ?? 'en'))
}

function titelVon(p: Paket): string {
	// Vor dem ersten Abruf gibt es keinen Titel: dann der lesbare Standardname statt des Paketschlüssels
	return p.titel[spracheFuer(p)] || inhaltName(p.id)
}

function zusammenfassungVon(p: Paket): string {
	return p.zusammenfassung[spracheFuer(p)] ?? ''
}

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	plusFehlt.value = false
	try {
		const r = await api<{ pakete: Paket[] }>('get', 'pakete')
		pakete.value = r.pakete
		for (const p of r.pakete) {
			sprache[p.id] = sprache[p.id] ?? spracheFuer(p)
		}
	} catch (e) {
		if (e instanceof ApiFehler && e.code === 'plus_noetig') {
			plusFehlt.value = true
		} else {
			fehler.value = fehlerText(e)
		}
	} finally {
		laedt.value = false
	}
}

async function uebernehmen(p: Paket): Promise<void> {
	arbeitet.value = true
	try {
		const r = await api<{ id: number }>('post', 'pakete/' + p.id, { sprache: sprache[p.id] ?? spracheFuer(p) })
		showSuccess(t('unterweisung', 'Draft created. Check it, assign groups and publish it.'))
		gehe({ seite: 'inhalt', id: r.id, tab: 'inhalt' })
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

onMounted(laden)
</script>

<style scoped>
.uw-paketnamen {
	list-style: disc;
	padding-inline-start: calc(var(--default-grid-baseline) * 6);
	margin-block: calc(var(--default-grid-baseline) * 3);
}

.uw-paket-knopf {
	margin-block-start: calc(var(--default-grid-baseline) * 2);
}
</style>
