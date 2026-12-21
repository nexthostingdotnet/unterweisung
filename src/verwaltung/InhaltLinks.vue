<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -
  - Links für die Teilnahme ohne Konto (Plus „ohne_konto“): anlegen, Adresse kopieren, QR-Code, ändern, abschalten,
  - löschen. Ansehen, ändern und löschen geht auch ohne Plus.
-->
<template>
	<div>
		<NcNoteCard type="info">
			<p>{{ t('unterweisung', 'People without an account can read and confirm this content with a link or QR code. They enter their name; an optional extra question (for example “Company”) is asked as well.') }}</p>
			<p>{{ t('unterweisung', 'Anyone who has the link can confirm. Share it only with the people concerned and switch it off when it is no longer needed.') }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="inhalt.status !== 'aktiv'" type="warning">
			{{ t('unterweisung', 'Links only work while the content is published and active.') }}
		</NcNoteCard>

		<NcLoadingIcon v-if="laedt && links === null" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="links">
			<p v-if="links.length === 0" class="uw-leise">
				{{ t('unterweisung', 'No links yet.') }}
			</p>
			<section v-for="l in links"
				:key="l.id"
				class="uw-kasten uw-link-karte"
				:class="{ 'uw-link-karte--neu': l.id === neuId }">
				<div class="uw-zeile uw-zeile--zwischen">
					<h3>{{ l.bezeichnung }}</h3>
					<span :class="l.aktiv ? 'uw-gut' : 'uw-leise'">{{ l.aktiv ? t('unterweisung', 'On') : t('unterweisung', 'Off') }}</span>
				</div>
				<NcNoteCard v-if="l.id === neuId" type="success">
					{{ t('unterweisung', 'Link created. Copy it or download the QR code and share it with the people concerned.') }}
				</NcNoteCard>
				<p class="uw-leise">
					{{ linkInfo(l) }}
				</p>
				<template v-if="l.adresse">
					<div class="uw-zeile uw-link-karte__adresse">
						<NcTextField :model-value="l.adresse"
							:label="t('unterweisung', 'Link')"
							readonly
							@focus="($event: FocusEvent) => ($event.target as HTMLInputElement | null)?.select()" />
						<NcButton @click="adresseKopieren(l.adresse)">
							{{ t('unterweisung', 'Copy link') }}
						</NcButton>
						<NcButton :aria-expanded="qrOffen.includes(l.id) ? 'true' : 'false'" @click="qrUmschalten(l.id)">
							{{ qrOffen.includes(l.id) ? t('unterweisung', 'Hide QR code') : t('unterweisung', 'Show QR code') }}
						</NcButton>
					</div>
					<QrCode v-if="qrOffen.includes(l.id)"
						:text="l.adresse"
						:alt="t('unterweisung', 'QR code for the link “{name}”', { name: l.bezeichnung }, ROH)"
						:dateiname="'qr-' + inhalt.id + '-' + l.id + '.png'" />
				</template>
				<p v-else class="uw-leise">
					{{ t('unterweisung', 'The address of this link can no longer be shown (the server secret has changed). The link keeps working; create a new link if you need the address again.') }}
				</p>

				<form v-if="bearbeiten === l.id" class="uw-link-form" @submit.prevent="aendern(l)">
					<LinkFelder v-model="form" />
					<NcCheckboxRadioSwitch v-model="formAktiv">
						{{ t('unterweisung', 'Link is switched on') }}
					</NcCheckboxRadioSwitch>
					<div class="uw-zeile">
						<NcButton variant="primary" type="submit" :disabled="arbeitet || !form.bezeichnung.trim()">
							{{ t('unterweisung', 'Save') }}
						</NcButton>
						<NcButton @click="bearbeiten = null">
							{{ t('unterweisung', 'Cancel') }}
						</NcButton>
					</div>
				</form>
				<div v-else class="uw-zeile">
					<NcButton variant="tertiary" @click="bearbeitenStart(l)">
						{{ t('unterweisung', 'Edit') }}
					</NcButton>
					<NcButton variant="tertiary" :disabled="arbeitet" @click="umschalten(l)">
						{{ l.aktiv ? t('unterweisung', 'Switch off') : t('unterweisung', 'Switch on') }}
					</NcButton>
					<NcButton v-if="l.teilnahmen === 0"
						variant="tertiary"
						:disabled="arbeitet"
						@click="loeschen(l)">
						{{ t('unterweisung', 'Delete') }}
					</NcButton>
				</div>
			</section>

			<section class="uw-kasten">
				<h3>{{ t('unterweisung', 'New link') }}</h3>
				<PlusHinweis v-if="!plus.hat('ohne_konto') || plusFehlt" funktion="ohne_konto" />
				<form v-else class="uw-link-form" @submit.prevent="anlegen">
					<LinkFelder v-model="neu" />
					<NcButton variant="primary" type="submit" :disabled="arbeitet || !neu.bezeichnung.trim()">
						{{ t('unterweisung', 'Create link') }}
					</NcButton>
				</form>
			</section>
		</template>
	</div>
</template>

<script setup lang="ts">
import type { InhaltVoll, Link } from '../api.ts'
import type { LinkFormular } from '../links.ts'

import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import QrCode from '../components/QrCode.vue'
import LinkFelder from './LinkFelder.vue'
import PlusHinweis from './PlusHinweis.vue'
import { ApiFehler, api } from '../api.ts'
import { fragen } from '../frage.ts'
import { DROSSEL_10_MIN, DROSSEL_TAG, kopieren, linkDaten, MAX_STANDARD, zeitZuTag } from '../links.ts'
import { usePlus } from '../lizenz/usePlus.ts'
import { datum, fehlerText, ROH, tagDatum } from '../texte.ts'

const props = defineProps<{ inhalt: InhaltVoll }>()

const plus = usePlus()
const links = ref<Link[] | null>(null)
const laedt = ref(false)
const fehler = ref('')
const arbeitet = ref(false)
const neuId = ref<number | null>(null)
const qrOffen = ref<number[]>([])
const bearbeiten = ref<number | null>(null)
const plusFehlt = ref(false)
const leer = (): LinkFormular => ({ bezeichnung: '', zusatz_frage: '', bis: '', max: MAX_STANDARD, drossel_10min: DROSSEL_10_MIN, drossel_tag: DROSSEL_TAG })
const neu = ref<LinkFormular>(leer())
const form = ref<LinkFormular>(leer())
const formAktiv = ref(true)

function linkInfo(l: Link): string {
	const teile = [n('unterweisung', '%n confirmation', '%n confirmations', l.teilnahmen)]
	teile.push(t('unterweisung', 'limit {max}', { max: l.max_teilnahmen }))
	if (l.drossel_gemeldet) {
		teile.push(t('unterweisung', 'submission limit reached on {tag}', { tag: tagDatum(l.drossel_gemeldet) }))
	}
	teile.push(l.gueltig_bis ? t('unterweisung', 'valid until {datum}', { datum: datum(l.gueltig_bis) }) : t('unterweisung', 'no end date'))
	if (l.zusatz_frage) {
		teile.push(t('unterweisung', 'extra question: {frage}', { frage: l.zusatz_frage }, ROH))
	}
	return teile.join(' · ')
}

async function laden(): Promise<void> {
	laedt.value = true
	fehler.value = ''
	try {
		links.value = (await api<{ links: Link[] }>('get', 'inhalte/' + props.inhalt.id + '/links')).links
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laedt.value = false
	}
}

async function anlegen(): Promise<void> {
	arbeitet.value = true
	try {
		const r = await api<{ neu: number, links: Link[] }>('post', 'inhalte/' + props.inhalt.id + '/links', linkDaten(neu.value))
		links.value = r.links
		neuId.value = r.neu
		qrOffen.value = [...qrOffen.value, r.neu]
		neu.value = leer()
		showSuccess(t('unterweisung', 'Link created.'))
	} catch (e) {
		if (e instanceof ApiFehler && e.code === 'plus_noetig') {
			plusFehlt.value = true
		} else {
			showError(fehlerText(e))
		}
	} finally {
		arbeitet.value = false
	}
}

function bearbeitenStart(l: Link): void {
	form.value = { bezeichnung: l.bezeichnung, zusatz_frage: l.zusatz_frage ?? '', bis: zeitZuTag(l.gueltig_bis), max: l.max_teilnahmen, drossel_10min: l.drossel_10min, drossel_tag: l.drossel_tag }
	formAktiv.value = l.aktiv
	bearbeiten.value = l.id
}

async function speichern(l: Link, daten: Record<string, unknown>): Promise<boolean> {
	arbeitet.value = true
	try {
		links.value = (await api<{ links: Link[] }>('put', 'links/' + l.id, daten)).links
		return true
	} catch (e) {
		showError(fehlerText(e))
		return false
	} finally {
		arbeitet.value = false
	}
}

async function aendern(l: Link): Promise<void> {
	if (await speichern(l, { ...linkDaten(form.value), aktiv: formAktiv.value })) {
		bearbeiten.value = null
		showSuccess(t('unterweisung', 'Link saved.'))
	}
}

async function umschalten(l: Link): Promise<void> {
	const daten = { ...linkDaten({ bezeichnung: l.bezeichnung, zusatz_frage: l.zusatz_frage ?? '', bis: '', max: l.max_teilnahmen, drossel_10min: l.drossel_10min, drossel_tag: l.drossel_tag }), gueltig_bis: l.gueltig_bis, aktiv: !l.aktiv }
	if (await speichern(l, daten)) {
		showSuccess(l.aktiv ? t('unterweisung', 'Link switched off.') : t('unterweisung', 'Link switched on.'))
	}
}

async function loeschen(l: Link): Promise<void> {
	if (!await fragen(
		t('unterweisung', 'Delete link'),
		t('unterweisung', 'The link “{name}” stops working and is deleted. Printed QR codes no longer work.', { name: l.bezeichnung }, ROH),
		t('unterweisung', 'Delete'),
		true,
	)) {
		return
	}
	arbeitet.value = true
	try {
		links.value = (await api<{ links: Link[] }>('delete', 'links/' + l.id)).links
		showSuccess(t('unterweisung', 'Link deleted.'))
	} catch (e) {
		showError(fehlerText(e))
	} finally {
		arbeitet.value = false
	}
}

async function adresseKopieren(adresse: string): Promise<void> {
	if (await kopieren(adresse)) {
		showSuccess(t('unterweisung', 'Link copied.'))
	} else {
		showError(t('unterweisung', 'The link could not be copied. Please select and copy it by hand.'))
	}
}

function qrUmschalten(id: number): void {
	qrOffen.value = qrOffen.value.includes(id) ? qrOffen.value.filter((x) => x !== id) : [...qrOffen.value, id]
}

watch(() => props.inhalt.id, laden, { immediate: true })
</script>

<style scoped>
.uw-link-karte--neu {
	border-color: var(--color-success);
}

.uw-link-karte__adresse {
	align-items: flex-end;
}

.uw-link-karte__adresse > :first-child {
	flex: 1 1 320px;
}

.uw-link-form {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 3);
}
</style>
