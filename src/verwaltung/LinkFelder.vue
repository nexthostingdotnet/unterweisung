<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Eingaben eines Links ohne Konto (Name, Zusatzfrage, Ablaufdatum, Höchstzahl, Drossel).
-->
<template>
	<div class="uw-zeile uw-link-felder">
		<NcTextField :model-value="modelValue.bezeichnung"
			:label="t('unterweisung', 'Name of the link (for example “Visitors reception”)')"
			:maxlength="100"
			required
			@update:model-value="(v: string | number) => setzen('bezeichnung', String(v))" />
		<NcTextField :model-value="modelValue.zusatz_frage"
			:label="t('unterweisung', 'Extra question (optional, for example “Company”)')"
			:maxlength="60"
			@update:model-value="(v: string | number) => setzen('zusatz_frage', String(v))" />
		<label class="uw-feld">
			<span>{{ t('unterweisung', 'Valid until (optional)') }}</span>
			<input type="date" :value="modelValue.bis" @input="setzen('bis', ($event.target as HTMLInputElement).value)">
		</label>
		<label class="uw-feld">
			<span>{{ t('unterweisung', 'Maximum confirmations') }}</span>
			<input type="number"
				min="1"
				max="100000"
				step="1"
				:value="modelValue.max"
				@input="setzen('max', ($event.target as HTMLInputElement).value)">
		</label>
		<label class="uw-feld">
			<span>{{ t('unterweisung', 'At most per 10 minutes') }}</span>
			<input type="number"
				min="1"
				max="500"
				step="1"
				:value="modelValue.drossel_10min"
				@input="setzen('drossel_10min', ($event.target as HTMLInputElement).value)">
		</label>
		<label class="uw-feld">
			<span>{{ t('unterweisung', 'At most per day') }}</span>
			<input type="number"
				min="1"
				max="5000"
				step="1"
				:value="modelValue.drossel_tag"
				@input="setzen('drossel_tag', ($event.target as HTMLInputElement).value)">
		</label>
		<p class="uw-leise uw-link-felder__hinweis">
			{{ t('unterweisung', 'The limits protect against misuse if the link is passed on. For an event with many people at once, raise “At most per 10 minutes”.') }}
		</p>
	</div>
</template>

<script setup lang="ts">
import type { LinkFormular } from '../links.ts'

import { t } from '@nextcloud/l10n'
import NcTextField from '@nextcloud/vue/components/NcTextField'

const props = defineProps<{ modelValue: LinkFormular }>()
const emit = defineEmits<{ 'update:modelValue': [wert: LinkFormular] }>()

function setzen<K extends keyof LinkFormular>(feld: K, wert: LinkFormular[K]): void {
	emit('update:modelValue', { ...props.modelValue, [feld]: wert })
}
</script>

<style scoped>
.uw-link-felder {
	align-items: flex-end;
}

.uw-link-felder__hinweis {
	flex-basis: 100%;
	margin: 0;
}
</style>
