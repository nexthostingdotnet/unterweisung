<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="unterweisung-einstellungen">
		<!-- Plus-Abschnitt aus dem Lizenzpaket (src/lizenz, Kopie – nicht hier ändern). -->
		<PlusSeite />
		<!-- Die App hängt hier ihre eigenen Abschnitte ein. -->
	</div>
</template>

<script setup lang="ts">
import PlusSeite from './lizenz/PlusSeite.vue'
</script>
