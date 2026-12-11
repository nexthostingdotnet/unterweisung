<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Kurzer, neutraler Hinweis an Stellen, die Plus brauchen. Der Server prüft das ohnehin selbst.
-->
<template>
	<p class="plus-hinweis">
		{{ t('unterweisung', 'Needs Plus ({funktion}).', { funktion: plusName(funktion) }) }}
		<a v-if="rolle.admin" :href="plusSeiteUrl()">{{ t('unterweisung', 'Plus settings') }}</a>
		<template v-else>
			{{ t('unterweisung', 'An administrator can switch it on in the administration settings.') }}
		</template>
	</p>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { plusSeiteUrl } from '../api.ts'
import { useRolle } from '../rolle.ts'
import { plusName } from '../texte.ts'

defineProps<{ funktion: string }>()

const rolle = useRolle()
</script>

<style scoped>
.plus-hinweis {
	color: var(--color-text-maxcontrast);
}

.plus-hinweis a {
	text-decoration: underline;
}
</style>
