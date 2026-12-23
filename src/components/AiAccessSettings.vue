<template>
	<div class="pw-settings-card">
		<h3 class="pw-settings-card__title">
			{{ t('projektwerk', 'KI-Zugriff') }}
		</h3>

		<section class="pw-form-section">
			<NcNoteCard v-if="ai.werkplus === false" type="info" :text="t('projektwerk', 'Der KI-Zugriff über MCP ist Teil von WerkPlus. Ohne WerkPlus-Lizenz weist ProjektWerk jede Anfrage von KI-Werkzeugen ab, die Einstellungen bleiben gespeichert.')" />
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Über den KI-Zugang (MCP) können KI-Werkzeuge im Namen einer Person Vorgänge lesen, anlegen und ändern. Interne und private Vorgänge sind immer erlaubt.') }}
			</p>
			<label class="pw-settings__check">
				<NcCheckboxRadioSwitch
					:modelValue="ai.publicWrite"
					type="switch"
					:disabled="busy || (ai.werkplus === false && !ai.publicWrite)"
					@update:modelValue="speichern({ publicWrite: $event })">
					{{ t('projektwerk', 'KI darf in kundensichtbare Vorgänge schreiben') }}
				</NcCheckboxRadioSwitch>
			</label>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Ist der Schalter aus, lehnt ProjektWerk jede KI-Änderung an Vorgängen ab, die der Kunde sieht, und die KI kann keinen Vorgang für den Kunden sichtbar machen. Ist er an, muss die KI vor jeder solchen Änderung nachfragen. Dateien aus der Nextcloud hängt die KI nie an kundensichtbare Vorgänge an.') }}
			</p>
		</section>

		<section class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Zugang über MCP') }}
			</h4>
			<label class="pw-settings__check">
				<NcCheckboxRadioSwitch
					:modelValue="ai.enabled === true"
					type="switch"
					:disabled="busy"
					@update:modelValue="speichern({ enabled: $event })">
					{{ t('projektwerk', 'KI-Zugriff über MCP') }}
				</NcCheckboxRadioSwitch>
			</label>

			<div v-if="(ai.url ?? '') !== ''" class="pw-feld">
				<label class="pw-feld__label" for="pw-ai-url">{{ t('projektwerk', 'Server-Adresse') }}</label>
				<div class="pw-settings__row">
					<NcTextField
						id="pw-ai-url"
						:modelValue="ai.url"
						:labelOutside="true"
						:label="t('projektwerk', 'Server-Adresse')"
						readonly />
					<NcButton @click="copyText(ai.url ?? '')">
						<template #icon>
							<ContentCopyIcon :size="20" />
						</template>
						{{ t('projektwerk', 'Kopieren') }}
					</NcButton>
				</div>
			</div>

			<NcNoteCard v-if="tageFehler !== ''" type="error" :text="tageFehler" />
			<div class="pw-feld">
				<label class="pw-feld__label" for="pw-ai-days">{{ t('projektwerk', 'Gültigkeit neuer Schlüssel (Tage)') }}</label>
				<div class="pw-settings__row">
					<NcTextField
						id="pw-ai-days"
						v-model="tage"
						:labelOutside="true"
						:label="t('projektwerk', 'Gültigkeit neuer Schlüssel (Tage)')"
						type="number"
						min="1"
						max="365"
						:disabled="busy" />
					<NcButton :disabled="busy || tage === String(ai.keyDays ?? '')" @click="tageSpeichern">
						{{ t('projektwerk', 'Speichern') }}
					</NcButton>
				</div>
			</div>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Zwischen 1 und 365 Tagen. Gilt für Schlüssel, die danach erzeugt werden.') }}
			</p>
		</section>

		<section class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Anmeldung über OAuth (für claude.ai)') }}
			</h4>
			<p class="pw-settings__status">
				<CheckIcon v-if="ai.oidcAvailable" :size="18" class="pw-settings__status-icon pw-settings__status-icon--ok" />
				<AlertIcon v-else :size="18" class="pw-settings__status-icon" />
				{{ ai.oidcAvailable
					? t('projektwerk', 'Die App „OpenID Connect“ (oidc) ist installiert.')
					: t('projektwerk', 'Die App „OpenID Connect“ (oidc) ist nicht installiert.') }}
			</p>
			<p class="pw-settings__hint">
				<a :href="oidcStoreUrl" target="_blank" rel="noopener noreferrer">{{ t('projektwerk', 'oidc im App-Store ansehen') }}</a>
				<template v-if="ai.oidcAvailable">
					·
					<a :href="oidcAdminUrl" target="_blank" rel="noopener noreferrer">{{ t('projektwerk', 'Einstellungen der oidc-App öffnen') }}</a>
				</template>
			</p>

			<NcNoteCard v-if="clientsFehler !== ''" type="error" :text="clientsFehler" />
			<div class="pw-feld">
				<label class="pw-feld__label" for="pw-ai-clients">{{ t('projektwerk', 'Zugelassene Client-IDs (eine pro Zeile)') }}</label>
				<NcTextArea
					id="pw-ai-clients"
					v-model="clients"
					:labelOutside="true"
					:label="t('projektwerk', 'Zugelassene Client-IDs (eine pro Zeile)')"
					rows="4"
					:disabled="busy" />
			</div>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Client-IDs legst du in der oidc-App an. Für Schlüssel brauchst du hier nichts einzutragen.') }}
			</p>
			<div class="pw-settings__row">
				<NcButton :disabled="busy" @click="clientsSpeichern">
					{{ t('projektwerk', 'Speichern') }}
				</NcButton>
			</div>
		</section>

		<section class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Zugänge') }}
			</h4>
			<p v-if="accesses.length === 0" class="pw-settings__hint">
				{{ t('projektwerk', 'Noch keine Verbindungen.') }}
			</p>
			<div v-else class="pw-table-scroll">
				<table class="pw-table pw-ai__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('projektwerk', 'Person') }}
							</th>
							<th scope="col">
								{{ t('projektwerk', 'Seit') }}
							</th>
							<th scope="col">
								{{ t('projektwerk', 'Zuletzt benutzt') }}
							</th>
							<th scope="col">
								{{ t('projektwerk', 'Status') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{ t('projektwerk', 'Aktionen') }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="access in accesses" :key="access.id">
							<th scope="row" class="pw-table__name">
								{{ access.displayName }}
								<span class="pw-ai__sub">{{ zugangText(access) }}</span>
							</th>
							<td>{{ formatUnixDate(access.firstSeen) }}</td>
							<td>{{ formatUnixDate(access.lastUsed) }}</td>
							<td>
								<span v-if="access.blockedAt !== null" class="pw-ai__blocked">
									<AlertIcon :size="16" />
									{{ t('projektwerk', 'Gesperrt') }}
								</span>
								<template v-else>
									{{ t('projektwerk', 'Aktiv') }}
								</template>
							</td>
							<td>
								<NcButton v-if="access.blockedAt !== null" :disabled="busy" @click="entsperren(access)">
									{{ t('projektwerk', 'Person entsperren') }}
								</NcButton>
								<NcButton v-else :disabled="busy" @click="sperrenFrage = access">
									{{ t('projektwerk', 'Person sperren') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Eine Sperre gilt für die ganze Person: für alle ihre Schlüssel und verbundenen Werkzeuge, auch für später angelegte.') }}
			</p>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Alle Zugänge auf einmal sperrst du, indem du den KI-Zugriff ausschaltest.') }}
			</p>
		</section>

		<NcDialog
			:open="sperrenFrage !== null"
			:name="t('projektwerk', 'Person sperren?')"
			size="normal"
			@update:open="sperrenFrage = null">
			<!-- Die App-Klasse muss im teleportierten Dialog stehen, sonst greift das App-CSS nicht. -->
			<div class="app-projektwerk">
				<p v-if="sperrenFrage !== null">
					{{ t('projektwerk', 'Alle KI-Zugänge von {name} sperren? Das gilt für jeden Schlüssel und jedes verbundene Werkzeug, auch für später angelegte, bis du die Person wieder entsperrst.', { name: sperrenFrage.displayName }) }}
				</p>
			</div>

			<template #actions>
				<NcButton :disabled="busy" @click="sperrenFrage = null">
					{{ t('projektwerk', 'Abbrechen') }}
				</NcButton>
				<NcButton variant="error" :disabled="busy" @click="sperrenBestaetigt">
					{{ t('projektwerk', 'Person sperren') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script lang="ts">
import type { AiAccess, AiAccessChanges, AiAccessEntry } from '@/services/aiAccess'

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AlertIcon from 'vue-material-design-icons/AlertCircleOutline.vue'
import CheckIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import { blockAiAccess, fetchAiAccess, saveAiAccessChanges, unblockAiAccess } from '@/services/aiAccess'
import { showFailure, showSuccess } from '@/services/toast'
import { copyText } from '@/utils/clipboard'
import { formatUnixDate } from '@/utils/date'

/** Jede Aktion übernimmt die Antwort des Servers als neuen Stand. */
export default defineComponent({
	name: 'AiAccessSettings',

	components: { AlertIcon, CheckIcon, ContentCopyIcon, NcButton, NcCheckboxRadioSwitch, NcDialog, NcNoteCard, NcTextArea, NcTextField },

	data() {
		return {
			ai: { publicWrite: false } as AiAccess,
			busy: false,
			tage: '',
			tageFehler: '',
			clients: '',
			clientsFehler: '',
			sperrenFrage: null as AiAccessEntry | null,
		}
	},

	computed: {
		accesses(): AiAccessEntry[] {
			return this.ai.accesses ?? []
		},

		oidcStoreUrl(): string {
			return generateUrl('/settings/apps/security/oidc')
		},

		oidcAdminUrl(): string {
			return generateUrl('/settings/admin/oidc_provider')
		},
	},

	async mounted() {
		await this.laden()
	},

	methods: {
		t,
		copyText,
		formatUnixDate,

		/**
		 * Den Stand vom Server holen. Formularfelder werden dabei neu befüllt.
		 */
		async laden(): Promise<void> {
			try {
				this.uebernehmen(await fetchAiAccess())
			} catch (e) {
				showFailure(e, t('projektwerk', 'Einstellungen konnten nicht geladen werden'))
			}
		},

		/**
		 * @param stand Die Antwort des Servers.
		 * @param felder Ob die Eingabefelder neu befüllt werden.
		 */
		uebernehmen(stand: AiAccess, felder = true): void {
			this.ai = stand
			if (felder) {
				this.tage = String(stand.keyDays ?? '')
				this.clients = (stand.allowedClients ?? []).join('\n')
			}
		},

		/**
		 * Nur die Lizenz nachladen, ungespeicherte Eingaben bleiben stehen.
		 */
		async lizenzNachladen(): Promise<void> {
			try {
				this.uebernehmen(await fetchAiAccess(), false)
			} catch {
				// Die Hinweise bleiben dann bis zum nächsten Laden stehen.
			}
		},

		/**
		 * @param changes Die zu speichernden Einstellungen.
		 * @return Ob der Server sie angenommen hat.
		 */
		async speichern(changes: AiAccessChanges): Promise<boolean> {
			this.busy = true
			try {
				// Nur der Schalterstand ändert sich; die Eingabefelder behalten ihren Entwurf.
				this.uebernehmen(await saveAiAccessChanges(changes), false)
				showSuccess(t('projektwerk', 'Einstellungen gespeichert.'))

				return true
			} catch (e) {
				// Bei 402 und 400 bleibt der Stand unverändert, der Schalter springt zurück.
				if (changes.keyDays !== undefined && (e as { status?: number }).status === 400) {
					this.tageFehler = (e as { message?: string }).message ?? ''
				} else if (changes.allowedClients !== undefined && (e as { status?: number }).status === 400) {
					this.clientsFehler = (e as { message?: string }).message ?? ''
				} else {
					showFailure(e, t('projektwerk', 'Einstellungen konnten nicht gespeichert werden'))
				}

				return false
			} finally {
				this.busy = false
			}
		},

		async tageSpeichern(): Promise<void> {
			this.tageFehler = ''
			const wert = Number(this.tage)
			if (this.tage.trim() === '' || !Number.isInteger(wert)) {
				this.tageFehler = t('projektwerk', 'Bitte eine ganze Zahl eingeben.')

				return
			}
			if (await this.speichern({ keyDays: wert })) {
				this.tage = String(this.ai.keyDays ?? wert)
			}
		},

		async clientsSpeichern(): Promise<void> {
			this.clientsFehler = ''
			const liste = this.clients.split('\n').map((zeile) => zeile.trim()).filter((zeile) => zeile !== '')
			if (await this.speichern({ allowedClients: liste })) {
				this.clients = (this.ai.allowedClients ?? []).join('\n')
			}
		},

		/**
		 * @param access Der Zugang.
		 */
		zugangText(access: AiAccessEntry): string {
			if (access.via === 'key') {
				return access.keyName === null
					? t('projektwerk', 'Schlüssel (gelöscht)')
					: t('projektwerk', 'Schlüssel „{name}“', { name: access.keyName })
			}
			const kurz = access.credential.length > 16 ? `${access.credential.slice(0, 16)}…` : access.credential

			return t('projektwerk', 'OAuth-Client {id}', { id: kurz })
		},

		async sperrenBestaetigt(): Promise<void> {
			const access = this.sperrenFrage
			if (access === null) {
				return
			}
			if (await this.zugangAendern(() => blockAiAccess(access.id))) {
				this.sperrenFrage = null
			}
		},

		/**
		 * @param access Der Zugang.
		 */
		async entsperren(access: AiAccessEntry): Promise<void> {
			await this.zugangAendern(() => unblockAiAccess(access.id))
		},

		/**
		 * @param run Sperren oder Entsperren.
		 * @return Ob der Server die Änderung angenommen hat.
		 */
		async zugangAendern(run: () => Promise<AiAccess>): Promise<boolean> {
			this.busy = true
			try {
				this.uebernehmen(await run(), false)

				return true
			} catch (e) {
				showFailure(e, t('projektwerk', 'Der Zugang konnte nicht geändert werden'))

				return false
			} finally {
				this.busy = false
			}
		},
	},
})
</script>

<style scoped>
/* Schmale Einstellungskarte: Spalten enger als in den Projekttabellen. */
.pw-table.pw-ai__table th,
.pw-table.pw-ai__table td {
	padding-inline: 8px;
	white-space: normal;
}

.pw-ai__table .pw-table__name {
	min-width: 96px;
}

.pw-ai__sub {
	display: block;
	font-size: 13px;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
}

.pw-ai__blocked {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	color: var(--color-error-text, var(--color-error));
}
</style>
