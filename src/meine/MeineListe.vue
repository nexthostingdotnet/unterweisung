<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - „Meine Unterweisungen“: alles, was einer der eigenen Gruppen zugewiesen ist, mit Status und Fälligkeit.
-->
<template>
	<section class="uw-seite">
		<h2>{{ t('unterweisung', 'My briefings') }}</h2>
		<NcLoadingIcon v-if="laedt && eintraege === null" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<NcEmptyContent v-else-if="eintraege !== null && eintraege.length === 0"
			:name="t('unterweisung', 'Nothing to confirm')"
			:description="t('unterweisung', 'Briefings and policies assigned to you will appear here.')">
			<template v-if="rolle.verwalter" #action>
				<a href="#/inhalte" class="uw-link">{{ t('unterweisung', 'Manage content') }}</a>
			</template>
		</NcEmptyContent>
		<ul v-else-if="eintraege" class="uw-meine">
			<li v-for="e in eintraege" :key="e.id">
				<a :href="'#/meine/' + e.id" class="uw-meine__eintrag">
					<span class="uw-meine__titel">{{ e.titel }}</span>
					<StatusMarke :status="e.status" />
					<span class="uw-meine__info">{{ infoText(e) }}</span>
				</a>
			</li>
		</ul>
	</section>
</template>

<script setup lang="ts">
import type { MeinEintrag } from '../api.ts'

import { t } from '@nextcloud/l10n'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import StatusMarke from '../components/StatusMarke.vue'
import { useRolle } from '../rolle.ts'
import { datum } from '../texte.ts'

const rolle = useRolle()

defineProps<{
	eintraege: MeinEintrag[] | null
	laedt: boolean
	fehler: string
}>()

function infoText(e: MeinEintrag): string {
	if (e.status === 'erledigt') {
		return e.naechste
			? t('unterweisung', 'Confirmed on {datum}, next due on {naechste}', { datum: datum(e.letzte), naechste: datum(e.naechste) })
			: t('unterweisung', 'Confirmed on {datum}', { datum: datum(e.letzte) })
	}
	if (e.status === 'ueberfaellig') {
		return t('unterweisung', 'Deadline was {datum}', { datum: datum(e.frist_bis) })
	}
	return t('unterweisung', 'Please confirm by {datum}', { datum: datum(e.frist_bis) })
}
</script>

<style scoped>
.uw-meine {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	max-width: 900px;
}

.uw-meine__eintrag {
	display: grid;
	grid-template-columns: 1fr auto;
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	color: var(--color-main-text);
}

.uw-meine__eintrag:hover,
.uw-meine__eintrag:focus-visible {
	background-color: var(--color-background-hover);
}

.uw-meine__titel {
	font-weight: bold;
	overflow-wrap: anywhere;
}

.uw-meine__info {
	grid-column: 1 / -1;
	color: var(--color-text-maxcontrast);
}
</style>
