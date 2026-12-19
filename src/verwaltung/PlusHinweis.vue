<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Kurzer, neutraler Hinweis an Stellen, die Plus brauchen. Der Server prüft das ohnehin selbst.
-->
<template>
	<p class="plus-hinweis">
		{{ t('unterweisung', 'Needs Plus ({funktion}).', { funktion: plusName(funktion) }) }}
		<PlusTestZeile />
	</p>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import PlusTestZeile from '../lizenz/PlusTestZeile.vue'
import { plusName } from '../texte.ts'

defineProps<{ funktion: string }>()
</script>

<style scoped>
.plus-hinweis {
	color: var(--color-text-maxcontrast);
}

.plus-hinweis a {
	text-decoration: underline;
}
</style>
