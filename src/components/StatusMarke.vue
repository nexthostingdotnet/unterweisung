<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Status als kleine Marke (Text, Farbe nur zusätzlich).
-->
<template>
	<span class="status-marke" :class="'status-marke--' + art">{{ statusText(status) }}</span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { statusText } from '../texte.ts'

const props = defineProps<{ status: string }>()

const art = computed(() => {
	switch (props.status) {
	case 'erledigt':
	case 'aktiv':
		return 'gut'
	case 'ueberfaellig':
		return 'fehler'
	case 'offen':
		return 'warnung'
	default:
		return 'neutral'
	}
})
</script>

<style scoped>
.status-marke {
	display: inline-block;
	align-self: start;
	padding: 0 calc(var(--default-grid-baseline) * 2);
	border-radius: var(--border-radius-pill);
	border: 1px solid currentcolor;
	font-size: var(--font-size-small, 13px);
	white-space: nowrap;
}

.status-marke--gut {
	color: var(--color-success-text);
}

.status-marke--warnung {
	color: var(--color-warning-text);
}

.status-marke--fehler {
	color: var(--color-error-text);
}

.status-marke--neutral {
	color: var(--color-text-maxcontrast);
}
</style>
