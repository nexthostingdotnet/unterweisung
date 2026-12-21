<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Dokumentation der Unterweisungen: Prüfung der Bestätigungskette, Zeitstempel-Anker (Plus „anker“), Export.
-->
<template>
	<section class="uw-seite">
		<h2>{{ t('unterweisung', 'Documentation') }}</h2>
		<p class="uw-leise">
			{{ t('unterweisung', 'Every confirmation is stored as an entry in a chain: each entry contains a checksum of the one before. Changing or removing an entry afterwards breaks the chain and shows up in this check.') }}
		</p>

		<NcLoadingIcon v-if="laedt && !nachweis" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="nachweis">
			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'Chain of confirmations') }}</h3>
				<NcNoteCard v-if="nachweis.kette.ok" type="success">
					{{ n('unterweisung', 'The chain is complete: %n entry checked.', 'The chain is complete: %n entries checked.', nachweis.kette.eintraege) }}
				</NcNoteCard>
				<NcNoteCard v-else type="error">
					{{ t('unterweisung', 'The chain does not match at entry no. {seq}. Entries may have been changed or removed outside the app. Keep the export and contact your administrator.', { seq: nachweis.kette.fehler_seq ?? '?' }) }}
				</NcNoteCard>
				<NcButton :disabled="laedt" @click="laden">
					{{ t('unterweisung', 'Check again') }}
				</NcButton>
			</section>

			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'Timestamp anchor') }}</h3>
				<p class="uw-leise">
					{{ t('unterweisung', 'Once a day the latest checksum of the chain is signed with a timestamp outside this server. This shows that the entries up to then existed at that time. Only the checksum, the entry number and the date are sent, no names or contents.') }}
				</p>
				<p v-if="nachweis.anker.letzter">
					{{ t('unterweisung', 'Last anchor: {datum}, up to entry no. {seq}', { datum: datumZeit(nachweis.anker.letzter.zeit), seq: nachweis.anker.letzter.seq }) }}
				</p>
				<p v-else>
					{{ t('unterweisung', 'No anchor yet.') }}
				</p>
				<p v-if="nachweis.anker.belege.gesamt > 0">
					{{ t('unterweisung', 'Anchors with a valid signature: {gueltig} of {gesamt}', nachweis.anker.belege) }}
				</p>
				<PlusHinweis v-if="!plus.hat('anker') || plusFehlt" funktion="anker" />
				<template v-else>
					<p v-if="!nachweis.anker.an" class="uw-leise">
						{{ t('unterweisung', 'The timestamp anchor is switched off in the settings.') }}
					</p>
					<NcButton v-else :disabled="ankert || !nachweis.anker.moeglich" @click="verankern">
						{{ ankert ? t('unterweisung', 'Anchoring …') : t('unterweisung', 'Anchor now') }}
					</NcButton>
				</template>
			</section>

			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'Export') }}</h3>
				<p class="uw-leise">
					{{ t('unterweisung', 'The ZIP file contains all confirmations (CSV), the confirmed versions with their documents, the chain, the anchors and a script to check them without this app.') }}
				</p>
				<div class="uw-zeile">
					<NcButton :href="appUrl('/export/nachweis.zip')" download>
						{{ t('unterweisung', 'Download documentation (ZIP)') }}
					</NcButton>
					<NcButton :href="appUrl('/export/bestaetigungen.csv')" download>
						{{ t('unterweisung', 'All confirmations (CSV)') }}
					</NcButton>
				</div>
			</section>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Nachweis } from '../api.ts'

import { showError, showInfo, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import PlusHinweis from './PlusHinweis.vue'
import { ApiFehler, api, appUrl } from '../api.ts'
import { usePlus } from '../lizenz/usePlus.ts'
import { datumZeit, fehlerText } from '../texte.ts'

const plus = usePlus()
const nachweis = ref<Nachweis | null>(null)
const laedt = ref(false)
const fehler = ref('')
const ankert = ref(false)
const plusFehlt = ref(false)

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		nachweis.value = await api<Nachweis>('get', 'nachweis')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laedt.value = false
	}
}

async function verankern(): Promise<void> {
	ankert.value = true
	try {
		const r = await api<{ ergebnis: string }>('post', 'nachweis/anker')
		if (r.ergebnis === 'ok') {
			showSuccess(t('unterweisung', 'Anchor created.'))
		} else if (r.ergebnis === 'nichts_neu') {
			showSuccess(t('unterweisung', 'Nothing new since the last anchor.'))
		} else if (r.ergebnis === 'heute_schon') {
			showInfo(t('unterweisung', 'There is already an anchor for today. Entries added since then are anchored tomorrow.'))
		} else {
			showError(t('unterweisung', 'The timestamp anchor is switched off.'))
		}
		await laden()
	} catch (e) {
		if (e instanceof ApiFehler && e.code === 'plus_noetig') {
			plusFehlt.value = true
		} else if (e instanceof ApiFehler && e.status === 502) {
			showError(t('unterweisung', 'The timestamp service could not be reached. The app tries again automatically.'))
		} else {
			showError(fehlerText(e))
		}
	} finally {
		ankert.value = false
	}
}

onMounted(laden)
</script>
