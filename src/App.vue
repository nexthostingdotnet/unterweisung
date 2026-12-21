<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Hauptseite: „Meine Unterweisungen“ für alle Konten, Verwaltung für Admins und Verwaltergruppen
  - (Initialzustand „rolle“ aus SeiteController; der Server prüft jede Verwaltungsroute selbst).
-->
<template>
	<NcContent app-name="unterweisung">
		<NcAppNavigation :aria-label="t('unterweisung', 'Briefings')">
			<template #list>
				<NcAppNavigationItem :name="t('unterweisung', 'My briefings')"
					href="#/meine"
					:active="route.seite === 'meine' || route.seite === 'meine-ansicht'">
					<template #icon>
						<NcIconSvgWrapper :svg="ICONS.meine" :size="20" />
					</template>
					<template v-if="offenAnzahl > 0" #counter>
						<NcCounterBubble :count="offenAnzahl" />
					</template>
				</NcAppNavigationItem>
				<template v-if="rolle.verwalter">
					<NcAppNavigationCaption :name="t('unterweisung', 'Management')" />
					<NcAppNavigationItem :name="t('unterweisung', 'Contents')"
						href="#/inhalte"
						:active="route.seite === 'inhalte' || route.seite === 'inhalt'">
						<template #icon>
							<NcIconSvgWrapper :svg="ICONS.inhalte" :size="20" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem :name="t('unterweisung', 'Content packages')"
						href="#/pakete"
						:active="route.seite === 'pakete'">
						<template #icon>
							<NcIconSvgWrapper :svg="ICONS.pakete" :size="20" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem :name="t('unterweisung', 'Documentation')"
						href="#/nachweis"
						:active="route.seite === 'nachweis'">
						<template #icon>
							<NcIconSvgWrapper :svg="ICONS.nachweis" :size="20" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem :name="t('unterweisung', 'Settings')"
						href="#/einstellungen"
						:active="route.seite === 'einstellungen'">
						<template #icon>
							<NcIconSvgWrapper :svg="ICONS.einstellungen" :size="20" />
						</template>
					</NcAppNavigationItem>
				</template>
			</template>
		</NcAppNavigation>

		<NcAppContent :page-heading="t('unterweisung', 'Briefings')">
			<HinweisKarte v-if="rolle.verwalter" />
			<MeineAnsicht v-if="route.seite === 'meine-ansicht'"
				:id="route.id"
				:eintrag="meinEintrag"
				@bestaetigt="meineLaden" />
			<template v-else-if="rolle.verwalter && route.seite !== 'meine'">
				<InhaltListe v-if="route.seite === 'inhalte'" />
				<InhaltSeite v-else-if="route.seite === 'inhalt'" :id="route.id" :tab="route.tab" />
				<PaketListe v-else-if="route.seite === 'pakete'" />
				<NachweisSeite v-else-if="route.seite === 'nachweis'" />
				<EinstellungenSeite v-else-if="route.seite === 'einstellungen'" />
			</template>
			<MeineListe v-else
				:eintraege="meine"
				:laedt="meineLaedt"
				:fehler="meineFehler" />
		</NcAppContent>

		<NcDialog :open="rueckfrage.offen"
			:name="rueckfrage.titel"
			:message="rueckfrage.text"
			:buttons="knoepfe"
			:size="rueckfrage.nein ? 'normal' : 'small'"
			@update:open="(offen: boolean) => { if (!offen) beantworten('abbruch') }" />
	</NcContent>
</template>

<script setup lang="ts">
import type { MeinEintrag } from './api.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import MeineAnsicht from './meine/MeineAnsicht.vue'
import MeineListe from './meine/MeineListe.vue'
import EinstellungenSeite from './verwaltung/EinstellungenSeite.vue'
import InhaltListe from './verwaltung/InhaltListe.vue'
import InhaltSeite from './verwaltung/InhaltSeite.vue'
import NachweisSeite from './verwaltung/NachweisSeite.vue'
import PaketListe from './verwaltung/PaketListe.vue'
import { api } from './api.ts'
import { beantworten, rueckfrage } from './frage.ts'
import { ICONS } from './icons.ts'
import { useRolle } from './rolle.ts'
import { useRoute } from './routen.ts'
import { fehlerText } from './texte.ts'
import HinweisKarte from './lizenz/HinweisKarte.vue'

const rolle = useRolle()
const route = useRoute()
const meine = ref<MeinEintrag[] | null>(null)
const meineLaedt = ref(false)
const meineFehler = ref('')

const offenAnzahl = computed(() => (meine.value ?? []).filter((e) => e.status !== 'erledigt').length)
const meinEintrag = computed(() => {
	const r = route.value
	return r.seite === 'meine-ansicht' ? (meine.value ?? []).find((e) => e.id === r.id) ?? null : null
})

const knoepfe = computed(() => [
	{ label: t('unterweisung', 'Cancel'), callback: () => beantworten('abbruch') },
	...(rueckfrage.nein ? [{ label: rueckfrage.nein, variant: 'tertiary' as const, callback: () => beantworten('nein') }] : []),
	{ label: rueckfrage.ja, variant: rueckfrage.gefaehrlich ? 'error' as const : 'primary' as const, callback: () => beantworten('ja') },
])

async function meineLaden(): Promise<void> {
	meineLaedt.value = true
	try {
		meine.value = (await api<{ eintraege: MeinEintrag[] }>('get', 'meine')).eintraege
		meineFehler.value = ''
	} catch (e) {
		meineFehler.value = fehlerText(e)
	} finally {
		meineLaedt.value = false
	}
}

onMounted(meineLaden)
</script>

<style>
/* Gemeinsame Bausteine der Seiten (nur Nextcloud-Variablen, hell und dunkel) */
#unterweisung .uw-seite {
	padding: calc(var(--default-grid-baseline) * 4) calc(var(--default-grid-baseline) * 6) calc(var(--default-grid-baseline) * 8);
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 4);
	max-width: 1100px;
}

#unterweisung .uw-seite h2 {
	margin-block: 0 calc(var(--default-grid-baseline) * 3);
}

#unterweisung .uw-leise {
	color: var(--color-text-maxcontrast);
}

#unterweisung .uw-gut {
	color: var(--color-success-text);
}

#unterweisung .uw-block {
	display: block;
}

#unterweisung .uw-fehlertext {
	color: var(--color-error-text);
}

#unterweisung .uw-link,
#unterweisung .uw-zurueck {
	color: var(--color-main-text);
	text-decoration: underline;
}

#unterweisung .uw-absatz {
	white-space: pre-line;
}

#unterweisung .uw-kasten {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	align-items: stretch;
	padding: calc(var(--default-grid-baseline) * 4);
	margin-block: calc(var(--default-grid-baseline) * 4);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

#unterweisung .uw-kasten > .button-vue {
	align-self: flex-start;
}

#unterweisung .uw-kasten h3 {
	margin: 0;
	overflow-wrap: break-word;
	hyphens: auto;
}

#unterweisung .uw-zeile {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 2);
}

#unterweisung .uw-zeile--zwischen {
	justify-content: space-between;
	align-items: center;
}

#unterweisung .uw-feld {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}

#unterweisung .uw-feld select,
#unterweisung .uw-feld input {
	min-width: 180px;
	margin: 0;
}

#unterweisung .uw-sprachwahl {
	display: flex;
	flex-wrap: wrap;
	gap: 0 calc(var(--default-grid-baseline) * 4);
	border: none;
	padding: 0;
	margin: 0;
}

#unterweisung .uw-tabelle-rahmen {
	overflow-x: auto;
	container-type: inline-size;
}

#unterweisung .uw-tabelle {
	width: 100%;
	border-collapse: collapse;
}

#unterweisung .uw-tabelle th,
#unterweisung .uw-tabelle td {
	text-align: start;
	padding: calc(var(--default-grid-baseline) * 2);
	border-block-end: 1px solid var(--color-border);
	vertical-align: top;
}

#unterweisung .uw-tabelle th {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

/* Schmale Fläche: je Kurs Titel, darunter Status und Zahlen statt breiter Tabelle */
@container (max-width: 840px) {
	#unterweisung .uw-tabelle thead,
	#unterweisung .uw-tabelle .uw-tabelle__mehr {
		display: none;
	}

	#unterweisung .uw-tabelle,
	#unterweisung .uw-tabelle tbody,
	#unterweisung .uw-tabelle tr,
	#unterweisung .uw-tabelle td {
		display: block;
	}

	#unterweisung .uw-tabelle tr {
		padding-block: calc(var(--default-grid-baseline) * 2);
		border-block-end: 1px solid var(--color-border);
	}

	#unterweisung .uw-tabelle td {
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
		border: none;
		overflow-wrap: anywhere;
	}

	#unterweisung .uw-tabelle__zahlen::before {
		content: attr(data-label) ': ';
		color: var(--color-text-maxcontrast);
	}
}

#unterweisung .uw-angaben {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 4);
	margin: 0;
}

#unterweisung .uw-angaben dt {
	color: var(--color-text-maxcontrast);
}

#unterweisung .uw-angaben dd {
	margin: 0;
}
</style>
