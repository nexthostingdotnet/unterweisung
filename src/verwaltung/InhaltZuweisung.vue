<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Zuweisung an Gruppen und Stand je Person (wer hat welche Version wann bestätigt), CSV-Export.
-->
<template>
	<div>
		<section class="uw-kasten">
			<h3>{{ t('unterweisung', 'Assigned groups') }}</h3>
			<GruppenWahl v-model="gruppen"
				:label="t('unterweisung', 'Groups that have to confirm this content')"
				:anfangsnamen="inhalt.gruppen_namen"
				:disabled="arbeitet" />
			<p class="uw-leise">
				{{ t('unterweisung', 'All members of these groups see the content under “My briefings” once it is published, and are reminded until they confirm.') }}
			</p>
			<NcButton variant="primary" :disabled="arbeitet || !geaendert" @click="speichern">
				{{ t('unterweisung', 'Save assignment') }}
			</NcButton>
		</section>

		<section class="uw-kasten">
			<div class="uw-zeile uw-zeile--zwischen">
				<h3>{{ t('unterweisung', 'Status per person') }}</h3>
				<NcButton :href="csvUrl" download>
					{{ t('unterweisung', 'Export confirmations (CSV)') }}
				</NcButton>
			</div>
			<NcLoadingIcon v-if="laedt && !stand" :size="32" />
			<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
			<template v-else-if="stand">
				<p>
					{{ t('unterweisung', 'Done: {erledigt}, open: {offen}, overdue: {ueberfaellig}', stand.zaehler) }}
				</p>
				<NcNoteCard v-if="stand.gekuerzt" type="warning">
					{{ t('unterweisung', 'The list was shortened because the groups are very large. The CSV export contains all confirmations.') }}
				</NcNoteCard>
				<p v-if="stand.personen.length === 0" class="uw-leise">
					{{ t('unterweisung', 'No one is assigned yet.') }}
				</p>
				<div v-else class="uw-tabelle-rahmen">
					<table class="uw-tabelle">
						<thead>
							<tr>
								<th scope="col">
									{{ t('unterweisung', 'Person') }}
								</th>
								<th scope="col">
									{{ t('unterweisung', 'Status') }}
								</th>
								<th scope="col">
									{{ t('unterweisung', 'Deadline') }}
								</th>
								<th scope="col">
									{{ t('unterweisung', 'Last confirmation') }}
								</th>
								<th scope="col">
									{{ t('unterweisung', 'Next due') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="p in stand.personen" :key="p.uid">
								<td>
									{{ p.name }}
									<span v-if="!p.aktiv" class="uw-leise">({{ t('unterweisung', 'account disabled') }})</span>
								</td>
								<td>
									<StatusMarke :status="p.status" />
								</td>
								<td>{{ datum(p.frist_bis) }}</td>
								<td>
									<template v-if="p.letzte">
										{{ t('unterweisung', '{datum} (version {version})', { datum: datumZeit(p.letzte), version: p.letzte_version ?? '' }) }}
									</template>
									<template v-else>
										–
									</template>
								</td>
								<td>{{ datum(p.naechste) }}</td>
							</tr>
						</tbody>
					</table>
				</div>

				<template v-if="stand.ohne_konto.length">
					<h4>{{ t('unterweisung', 'Confirmations without account') }}</h4>
					<div class="uw-tabelle-rahmen">
						<table class="uw-tabelle">
							<thead>
								<tr>
									<th scope="col">
										{{ t('unterweisung', 'Name') }}
									</th>
									<th scope="col">
										{{ t('unterweisung', 'Extra answer') }}
									</th>
									<th scope="col">
										{{ t('unterweisung', 'Confirmed') }}
									</th>
									<th scope="col">
										{{ t('unterweisung', 'Version') }}
									</th>
									<th scope="col">
										<span class="hidden-visually">{{ t('unterweisung', 'Actions') }}</span>
									</th>
								</tr>
							</thead>
							<tbody>
								<tr v-for="o in stand.ohne_konto" :key="o.seq" :class="{ 'uw-storniert': o.storniert }">
									<td>{{ o.name }}</td>
									<td>{{ o.zusatz ?? '–' }}</td>
									<td>{{ datumZeit(o.zeit) }}</td>
									<td>{{ o.version }}</td>
									<td>
										<span v-if="o.storniert">{{ t('unterweisung', 'Cancelled') }}</span>
										<NcButton v-else-if="stornoSeq !== o.seq"
											variant="tertiary"
											:disabled="arbeitet"
											@click="stornoStart(o.seq)">
											{{ t('unterweisung', 'Cancel entry') }}
										</NcButton>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
					<p v-if="stand.ohne_konto_gekuerzt" class="uw-leise">
						{{ t('unterweisung', 'Only the most recent entries are shown. The export contains all of them.') }}
					</p>
					<div v-if="stornoSeq !== null" class="uw-storno">
						<p>
							{{ t('unterweisung', 'Cancel this entry, for example because the name is made up? The entry stays in the record; a cancellation with your name and the reason is added. Cancelled entries do not count as participants.') }}
						</p>
						<NcTextField v-model="stornoGrund" :label="t('unterweisung', 'Reason (optional)')" :maxlength="100" />
						<div class="uw-zeile">
							<NcButton variant="error" :disabled="arbeitet" @click="stornieren">
								{{ t('unterweisung', 'Cancel entry') }}
							</NcButton>
							<NcButton variant="tertiary" :disabled="arbeitet" @click="stornoSeq = null">
								{{ t('unterweisung', 'Keep entry') }}
							</NcButton>
						</div>
					</div>
				</template>
			</template>
		</section>
	</div>
</template>

<script setup lang="ts">
import type { InhaltVoll, Stand } from '../api.ts'

import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import GruppenWahl from '../components/GruppenWahl.vue'
import StatusMarke from '../components/StatusMarke.vue'
import { api, appUrl } from '../api.ts'
import { datum, datumZeit, fehlerText } from '../texte.ts'
import { waehlenLassen } from '../frage.ts'
import { bewachen } from '../ungespeichert.ts'

const props = defineProps<{ inhalt: InhaltVoll }>()
const emit = defineEmits<{ aktualisiert: [inhalt: InhaltVoll] }>()

const gruppen = ref<string[]>([...props.inhalt.gruppen])
const stand = ref<Stand | null>(null)
const laedt = ref(false)
const fehler = ref('')
const arbeitet = ref(false)
const stornoSeq = ref<number | null>(null)
const stornoGrund = ref('')

function stornoStart(seq: number): void {
	stornoSeq.value = seq
	stornoGrund.value = ''
}

async function stornieren(): Promise<void> {
	if (stornoSeq.value === null) {
		return
	}
	arbeitet.value = true
	try {
		await api('post', 'bestaetigungen/' + stornoSeq.value + '/storno', { grund: stornoGrund.value.trim() })
		stornoSeq.value = null
		showSuccess(t('unterweisung', 'Entry cancelled.'))
		await standLaden()
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

const geaendert = computed(() => [...gruppen.value].sort().join('\n') !== [...props.inhalt.gruppen].sort().join('\n'))
const csvUrl = computed(() => appUrl('/export/bestaetigungen.csv', { inhalt: props.inhalt.id }))

async function standLaden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		stand.value = await api<Stand>('get', 'inhalte/' + props.inhalt.id + '/stand')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laedt.value = false
	}
}

async function speichern(): Promise<boolean> {
	arbeitet.value = true
	try {
		const v = await api<InhaltVoll>('put', 'inhalte/' + props.inhalt.id + '/gruppen', { gruppen: gruppen.value })
		showSuccess(t('unterweisung', 'Assignment saved.'))
		emit('aktualisiert', v)
		await standLaden()
		return true
	} catch (e) {
		showError(fehlerText(e))
		return false
	} finally {
		arbeitet.value = false
	}
}

/** Auswahl ist schnell getroffen und das Speichern vergessen: beim Verlassen nachfragen. */
async function darfWeg(): Promise<boolean> {
	const wahl = await waehlenLassen(
		t('unterweisung', 'Unsaved changes'),
		t('unterweisung', 'The selected groups have not been saved yet. Save them before you leave?'),
		t('unterweisung', 'Save assignment'),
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

watch(() => props.inhalt.gruppen, (g) => {
	gruppen.value = [...g]
})
watch(() => props.inhalt.id, standLaden, { immediate: true })
</script>

<style scoped>
.uw-storniert td:not(:last-child) {
	text-decoration: line-through;
	color: var(--color-text-maxcontrast);
}

.uw-storno {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	max-width: 640px;
	margin-block: calc(var(--default-grid-baseline) * 3);
}
</style>
