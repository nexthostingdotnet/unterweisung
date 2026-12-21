<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Einstellungen der App: wer verwalten darf, Anker, Erinnerungen. Ändern nur für Admins (mit Passwortbestätigung).
-->
<template>
	<section class="uw-seite">
		<h2>{{ t('unterweisung', 'Settings') }}</h2>
		<NcLoadingIcon v-if="laedt && !werte" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<form v-else-if="werte" class="uw-kasten uw-einstellungen" @submit.prevent="speichern">
			<NcNoteCard v-if="!werte.darf_aendern" type="info">
				{{ t('unterweisung', 'Only administrators can change these settings.') }}
			</NcNoteCard>
			<fieldset :disabled="!werte.darf_aendern || arbeitet" class="uw-einstellungen__felder">
				<h3>{{ t('unterweisung', 'Managers') }}</h3>
				<p class="uw-leise">
					{{ t('unterweisung', 'Administrators can always manage contents. Members of these groups can manage contents, see who confirmed what and export the documentation.') }}
				</p>
				<p class="uw-leise">
					{{ t('unterweisung', 'To assign contents, managers can choose from all groups of this Nextcloud and see the display names of their members and whether they confirmed, independent of the sharing settings. Choose these groups with care.') }}
				</p>
				<GruppenWahl v-model="werte.verwalter_gruppen"
					:label="t('unterweisung', 'Manager groups')"
					:anfangsnamen="werte.gruppen_namen"
					:disabled="!werte.darf_aendern || arbeitet" />

				<h3>{{ t('unterweisung', 'Reminders') }}</h3>
				<NcCheckboxRadioSwitch v-model="werte.erinnerungen_an" type="switch">
					{{ t('unterweisung', 'Remind people of open and overdue briefings (Nextcloud notifications)') }}
				</NcCheckboxRadioSwitch>

				<h3>{{ t('unterweisung', 'Timestamp anchor') }}</h3>
				<NcCheckboxRadioSwitch v-model="werte.anker_an" type="switch">
					{{ t('unterweisung', 'Anchor the chain of confirmations once a day (needs Plus)') }}
				</NcCheckboxRadioSwitch>
			</fieldset>
			<NcButton v-if="werte.darf_aendern"
				variant="primary"
				type="submit"
				:disabled="arbeitet">
				{{ t('unterweisung', 'Save') }}
			</NcButton>
		</form>
	</section>
</template>

<script setup lang="ts">
import type { AppEinstellungen } from '../api.ts'

import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import GruppenWahl from '../components/GruppenWahl.vue'
import { api } from '../api.ts'
import { fehlerText } from '../texte.ts'

const werte = ref<AppEinstellungen | null>(null)
const laedt = ref(false)
const fehler = ref('')
const arbeitet = ref(false)

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		werte.value = await api<AppEinstellungen>('get', 'einstellungen')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laedt.value = false
	}
}

async function speichern(): Promise<void> {
	if (!werte.value) {
		return
	}
	arbeitet.value = true
	try {
		werte.value = await api<AppEinstellungen>('put', 'einstellungen', {
			verwalter_gruppen: werte.value.verwalter_gruppen,
			anker_an: werte.value.anker_an,
			erinnerungen_an: werte.value.erinnerungen_an,
		}, true)
		showSuccess(t('unterweisung', 'Settings saved.'))
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

onMounted(laden)
</script>

<style scoped>
.uw-einstellungen {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 2);
	max-width: 700px;
}

.uw-einstellungen__felder {
	border: none;
	padding: 0;
	margin: 0;
	width: 100%;
}
</style>
