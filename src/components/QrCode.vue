<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - QR-Code einer Adresse als Bild (im Browser erzeugt, nichts wird gesendet) mit PNG-Download.
  - Dunkel auf Weiß auch im dunklen Design, damit Kameras ihn sicher lesen.
-->
<template>
	<div class="qr">
		<img v-if="bild"
			:src="bild"
			:alt="alt"
			width="240"
			height="240"
			class="qr__bild">
		<p v-else-if="fehler" class="uw-fehlertext">
			{{ t('unterweisung', 'The QR code could not be created.') }}
		</p>
		<NcButton v-if="bild" :href="bild" :download="dateiname">
			{{ t('unterweisung', 'Download QR code (PNG)') }}
		</NcButton>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import QRCode from 'qrcode'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'

const props = defineProps<{
	text: string
	alt: string
	dateiname: string
}>()

const bild = ref('')
const fehler = ref(false)

watch(() => props.text, async (text) => {
	bild.value = ''
	fehler.value = false
	try {
		bild.value = await QRCode.toDataURL(text, { errorCorrectionLevel: 'M', margin: 2, width: 480, color: { dark: '#000000', light: '#ffffff' } })
	} catch {
		fehler.value = true
	}
}, { immediate: true })
</script>

<style scoped>
.qr {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 2);
}

.qr__bild {
	width: 240px;
	height: 240px;
	border-radius: var(--border-radius);
}
</style>
