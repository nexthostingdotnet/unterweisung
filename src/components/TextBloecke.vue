<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Reiner Text als Absätze und Aufzählungen. Nur Textausgabe, nie HTML.
-->
<template>
	<div class="text-bloecke">
		<template v-for="(b, i) in liste" :key="i">
			<p v-if="b.art === 'absatz'">
				{{ b.text }}
			</p>
			<ul v-else>
				<li v-for="(p, j) in b.punkte" :key="j">
					{{ p }}
				</li>
			</ul>
		</template>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { bloecke } from '../texte.ts'

const props = defineProps<{ text: string }>()

const liste = computed(() => bloecke(props.text))
</script>

<style scoped>
.text-bloecke p,
.text-bloecke li {
	white-space: pre-line;
	overflow-wrap: anywhere;
}

.text-bloecke p {
	margin-block: 0 calc(var(--default-grid-baseline) * 3);
}

.text-bloecke ul {
	list-style: disc;
	padding-inline-start: calc(var(--default-grid-baseline) * 6);
	margin-block: 0 calc(var(--default-grid-baseline) * 3);
}
</style>
