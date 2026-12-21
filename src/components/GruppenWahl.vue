<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Gruppen auswählen (Suche auf dem Server über /api/gruppen). v-model: Liste der Gruppen-IDs.
-->
<template>
	<NcSelect :model-value="gewaehlt"
		:options="optionen"
		:input-label="label"
		:multiple="true"
		:filterable="false"
		:loading="sucht"
		:disabled="disabled"
		:close-on-select="false"
		label="name"
		:placeholder="t('unterweisung', 'Search groups …')"
		@search="suchen"
		@update:model-value="aendern" />
</template>

<script setup lang="ts">
import type { Gruppe } from '../api.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { api } from '../api.ts'

const props = defineProps<{
	modelValue: string[]
	label: string
	disabled?: boolean
	/** Anzeigenamen der gewählten Gruppen vom Server (die Suche liefert nur die ersten 50 Treffer) */
	anfangsnamen?: Record<string, string>
}>()

const emit = defineEmits<{ 'update:modelValue': [gruppen: string[]] }>()

const treffer = ref<Gruppe[]>([])
const namen = ref<Record<string, string>>({})
const sucht = ref(false)
let zaehler = 0

const gewaehlt = computed<Gruppe[]>(() => props.modelValue.map((id) => ({ id, name: namen.value[id] ?? props.anfangsnamen?.[id] ?? id })))
const optionen = computed<Gruppe[]>(() => treffer.value.filter((g) => !props.modelValue.includes(g.id)))

async function suchen(suche: string): Promise<void> {
	const nr = ++zaehler
	sucht.value = true
	try {
		const r = await api<{ gruppen: Gruppe[] }>('get', 'gruppen', { suche })
		if (nr === zaehler) {
			treffer.value = r.gruppen
			for (const g of r.gruppen) {
				namen.value[g.id] = g.name
			}
		}
	} catch {
		// Suche ist nur eine Hilfe; Fehler zeigt das Speichern
	} finally {
		if (nr === zaehler) {
			sucht.value = false
		}
	}
}

function aendern(wert: Gruppe[] | Gruppe | null): void {
	const liste = Array.isArray(wert) ? wert : (wert ? [wert] : [])
	emit('update:modelValue', liste.map((g) => g.id))
}

onMounted(() => suchen(''))
</script>
