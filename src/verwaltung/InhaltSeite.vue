<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Ein Inhalt in der Verwaltung: Kopf mit Status und Aktionen, darunter drei Bereiche (Inhalt bearbeiten,
  - Zuweisung und Stand, Links ohne Konto).
-->
<template>
	<section class="uw-seite">
		<p>
			<a href="#/inhalte" class="uw-zurueck">{{ t('unterweisung', 'Back to contents') }}</a>
		</p>
		<NcLoadingIcon v-if="laedt && !inhalt" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="inhalt">
			<header class="uw-inhalt__kopf">
				<div>
					<h2>{{ inhalt.titel }}</h2>
					<p class="uw-leise">
						<StatusMarke :status="inhalt.status" />
						<template v-if="inhalt.version > 0">
							{{ t('unterweisung', 'Version {version}, published on {datum}', { version: inhalt.version, datum: datum(inhalt.veroeffentlicht) }) }}
						</template>
						<template v-else>
							{{ t('unterweisung', 'Not published yet') }}
						</template>
					</p>
				</div>
				<div class="uw-zeile">
					<NcButton v-if="inhalt.status === 'aktiv'" :href="'#/meine/' + inhalt.id">
						{{ t('unterweisung', 'Preview') }}
					</NcButton>
					<NcButton v-if="inhalt.status === 'aktiv'" :disabled="arbeitet" @click="statusSetzen('archiv')">
						{{ t('unterweisung', 'Archive') }}
					</NcButton>
					<NcButton v-if="inhalt.status === 'archiv' && inhalt.version > 0" :disabled="arbeitet" @click="statusSetzen('aktiv')">
						{{ t('unterweisung', 'Activate again') }}
					</NcButton>
					<NcButton variant="error" :disabled="arbeitet" @click="loeschen">
						{{ t('unterweisung', 'Delete') }}
					</NcButton>
				</div>
			</header>

			<nav class="uw-tabs" :aria-label="t('unterweisung', 'Areas of this content')">
				<a v-for="b in bereiche"
					:key="b.tab"
					:href="hashVon({ seite: 'inhalt', id: inhalt.id, tab: b.tab })"
					class="uw-tabs__tab"
					:aria-current="tab === b.tab ? 'page' : undefined">
					{{ b.name }}
				</a>
			</nav>

			<NcNoteCard v-if="inhalt.status === 'aktiv' && inhalt.gruppen.length === 0" type="info">
				<p>{{ t('unterweisung', 'This content is published but not assigned to any group yet. It does not appear under “My briefings” for anyone.') }}</p>
				<p v-if="tab !== 'zuweisung'">
					<a :href="hashVon({ seite: 'inhalt', id: inhalt.id, tab: 'zuweisung' })" class="uw-link">{{ t('unterweisung', 'Assign groups') }}</a>
				</p>
			</NcNoteCard>

			<InhaltEditor v-if="tab === 'inhalt'" :inhalt="inhalt" @aktualisiert="(v) => inhalt = v" />
			<InhaltZuweisung v-else-if="tab === 'zuweisung'" :inhalt="inhalt" @aktualisiert="(v) => inhalt = v" />
			<InhaltLinks v-else :inhalt="inhalt" />
		</template>
	</section>
</template>

<script setup lang="ts">
import type { InhaltStatus, InhaltVoll } from '../api.ts'
import type { InhaltTab } from '../routen.ts'

import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import StatusMarke from '../components/StatusMarke.vue'
import InhaltEditor from './InhaltEditor.vue'
import InhaltLinks from './InhaltLinks.vue'
import InhaltZuweisung from './InhaltZuweisung.vue'
import { api } from '../api.ts'
import { fragen } from '../frage.ts'
import { gehe, hashVon } from '../routen.ts'
import { datum, fehlerText } from '../texte.ts'
import { wacheAufheben } from '../ungespeichert.ts'

const props = defineProps<{ id: number, tab: InhaltTab }>()

const inhalt = ref<InhaltVoll | null>(null)
const laedt = ref(false)
const fehler = ref('')
const arbeitet = ref(false)

const bereiche: { tab: InhaltTab, name: string }[] = [
	{ tab: 'inhalt', name: t('unterweisung', 'Content') },
	{ tab: 'zuweisung', name: t('unterweisung', 'Assignment and status') },
	{ tab: 'links', name: t('unterweisung', 'Links without account') },
]

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		inhalt.value = await api<InhaltVoll>('get', 'inhalte/' + props.id)
	} catch (e) {
		fehler.value = fehlerText(e)
		inhalt.value = null
	} finally {
		laedt.value = false
	}
}

async function statusSetzen(status: InhaltStatus): Promise<void> {
	if (status === 'archiv' && !await fragen(
		t('unterweisung', 'Archive content'),
		t('unterweisung', 'Archived content is no longer shown to participants and no reminders are sent. Confirmations already given are kept.'),
		t('unterweisung', 'Archive'),
	)) {
		return
	}
	arbeitet.value = true
	try {
		inhalt.value = await api<InhaltVoll>('post', 'inhalte/' + props.id + '/status', { status })
		showSuccess(status === 'archiv' ? t('unterweisung', 'Content archived.') : t('unterweisung', 'Content is active again.'))
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

async function loeschen(): Promise<void> {
	if (!await fragen(
		t('unterweisung', 'Delete content'),
		t('unterweisung', 'The content, its versions, assignments and links are deleted. This cannot be undone. Content with confirmations cannot be deleted; archive it instead.'),
		t('unterweisung', 'Delete'),
		true,
	)) {
		return
	}
	arbeitet.value = true
	try {
		await api('delete', 'inhalte/' + props.id)
		wacheAufheben()
		showSuccess(t('unterweisung', 'Content deleted.'))
		gehe({ seite: 'inhalte' })
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

watch(() => props.id, laden, { immediate: true })
</script>

<style scoped>
.uw-inhalt__kopf .status-marke {
	margin-inline-end: calc(var(--default-grid-baseline) * 2);
}

.uw-inhalt__kopf {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 3);
}

.uw-tabs {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
	border-block-end: 1px solid var(--color-border);
	margin-block: calc(var(--default-grid-baseline) * 4);
}

.uw-tabs__tab {
	padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 3);
	border-block-end: 3px solid transparent;
	color: var(--color-main-text);
}

.uw-tabs__tab:hover,
.uw-tabs__tab:focus-visible {
	background-color: var(--color-background-hover);
}

.uw-tabs__tab[aria-current='page'] {
	border-block-end-color: var(--color-primary-element);
	font-weight: bold;
}
</style>
