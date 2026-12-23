<template>
	<div v-if="list.allowed || keys.length > 0" class="pw-settings-card">
		<h3 class="pw-settings-card__title">
			{{ t('projektwerk', 'Mit KI-Werkzeug verbinden') }}
		</h3>

		<NcNoteCard v-if="!list.allowed" type="info" :text="t('projektwerk', 'Gastkonten haben keinen KI-Zugriff. Deine Schlüssel funktionieren deshalb nicht, würden aber wieder gelten, sobald dein Konto kein Gastkonto mehr ist. Hier kannst du sie widerrufen.')" />

		<section v-if="list.allowed" class="pw-form-section">
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Ein KI-Werkzeug wie Claude Code, Cursor oder VS Code arbeitet mit deinem Schlüssel in deinem Namen. Es sieht und darf genau das, was du in ProjektWerk siehst und darfst.') }}
			</p>

			<div class="pw-feld">
				<label class="pw-feld__label" for="pw-mcp-url">{{ t('projektwerk', 'Server-Adresse') }}</label>
				<div class="pw-settings__row">
					<NcTextField
						id="pw-mcp-url"
						:modelValue="list.url"
						:labelOutside="true"
						:label="t('projektwerk', 'Server-Adresse')"
						readonly />
					<NcButton :disabled="list.url === ''" @click="copyText(list.url)">
						<template #icon>
							<ContentCopyIcon :size="20" />
						</template>
						{{ t('projektwerk', 'Kopieren') }}
					</NcButton>
				</div>
			</div>
		</section>

		<section v-if="list.allowed" class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Neuen Schlüssel erzeugen') }}
			</h4>

			<NcNoteCard v-if="token !== ''" type="success" class="pw-mcp__token">
				<p>{{ t('projektwerk', 'Kopiere den Schlüssel jetzt. Er wird nur dieses eine Mal angezeigt.') }}</p>
				<div class="pw-settings__row">
					<NcTextField
						:modelValue="token"
						:labelOutside="true"
						:label="t('projektwerk', 'Neuer Schlüssel')"
						readonly />
					<NcButton @click="copyText(token)">
						<template #icon>
							<ContentCopyIcon :size="20" />
						</template>
						{{ t('projektwerk', 'Kopieren') }}
					</NcButton>
					<NcButton @click="tokenSchliessen">
						{{ t('projektwerk', 'Schließen') }}
					</NcButton>
				</div>
			</NcNoteCard>

			<NcNoteCard v-if="fehler !== ''" type="error" :text="fehler" />

			<div class="pw-feld">
				<label class="pw-feld__label" for="pw-mcp-name">{{ t('projektwerk', 'Name des Schlüssels') }}</label>
				<NcTextField
					id="pw-mcp-name"
					v-model="name"
					:labelOutside="true"
					:label="t('projektwerk', 'Name des Schlüssels')"
					:placeholder="t('projektwerk', 'z. B. Claude Code auf dem Laptop')"
					:maxlength="64"
					:disabled="busy"
					@keydown.enter="erzeugen" />
			</div>
			<label class="pw-settings__check">
				<NcCheckboxRadioSwitch v-model="readOnly" :disabled="busy">
					{{ t('projektwerk', 'Nur lesen') }}
				</NcCheckboxRadioSwitch>
			</label>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Das Werkzeug kann dann nichts ändern.') }}
			</p>
			<div class="pw-settings__row">
				<NcButton variant="primary" :disabled="busy || name.trim() === ''" @click="erzeugen">
					{{ t('projektwerk', 'Schlüssel erzeugen') }}
				</NcButton>
			</div>
		</section>

		<section class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Deine Schlüssel') }}
			</h4>

			<p v-if="keys.length === 0" class="pw-settings__hint">
				{{ t('projektwerk', 'Du hast noch keinen Schlüssel.') }}
			</p>
			<div v-else class="pw-table-scroll">
				<table class="pw-table pw-mcp__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('projektwerk', 'Name') }}
							</th>
							<th scope="col">
								{{ t('projektwerk', 'Erstellt') }}
							</th>
							<th scope="col">
								{{ t('projektwerk', 'Läuft ab') }}
							</th>
							<th scope="col">
								{{ t('projektwerk', 'Zuletzt benutzt') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{ t('projektwerk', 'Aktionen') }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="key in keys" :key="key.id">
							<th scope="row" class="pw-table__name">
								{{ key.name }}
								<span class="pw-mcp__sub">{{ key.readOnly ? t('projektwerk', 'Nur lesen') : t('projektwerk', 'Lesen und schreiben') }}</span>
							</th>
							<td>{{ formatUnixDate(key.createdAt) }}</td>
							<td>
								<span v-if="key.expired" class="pw-mcp__expired">
									<AlertIcon :size="16" />
									{{ t('projektwerk', 'Abgelaufen') }}
								</span>
								<template v-else>
									{{ formatUnixDate(key.expiresAt) }}
								</template>
							</td>
							<td>
								{{ key.lastUsedAt === null ? t('projektwerk', 'Noch nie') : formatUnixDate(key.lastUsedAt) }}
							</td>
							<td>
								<NcButton :disabled="busy" @click="widerrufen = key">
									{{ t('projektwerk', 'Widerrufen') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p v-if="list.allowed" class="pw-settings__hint">
				{{ t('projektwerk', 'Höchstens 5 gültige Schlüssel. Ein Schlüssel gilt {days} Tage.', { days: String(list.keyDays) }) }}
			</p>
		</section>

		<section v-if="list.allowed" class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Werkzeug einrichten') }}
			</h4>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Ersetze {placeholder} durch den Schlüssel, den du oben erzeugt hast.', { placeholder: platzhalter }) }}
			</p>

			<h5>Claude Code</h5>
			<pre class="pw-mcp__code">{{ claudeCode }}</pre>

			<h5>Cursor (~/.cursor/mcp.json)</h5>
			<pre class="pw-mcp__code">{{ cursorConfig }}</pre>

			<h5>VS Code (.vscode/mcp.json)</h5>
			<pre class="pw-mcp__code">{{ vsCodeConfig }}</pre>

			<h5>claude.ai</h5>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'claude.ai verbindet sich ohne Schlüssel über die Anmeldung mit deinem Nextcloud-Konto, wenn deine Verwaltung das eingerichtet hat.') }}
			</p>
		</section>

		<NcDialog
			:open="widerrufen !== null"
			:name="t('projektwerk', 'Schlüssel widerrufen?')"
			size="normal"
			@update:open="widerrufen = null">
			<!-- Die App-Klasse muss im teleportierten Dialog stehen, sonst greift das App-CSS nicht. -->
			<div class="app-projektwerk">
				<p v-if="widerrufen !== null">
					{{ t('projektwerk', 'Schlüssel „{name}“ widerrufen? Werkzeuge mit diesem Schlüssel verlieren sofort den Zugriff.', { name: widerrufen.name }) }}
				</p>
			</div>

			<template #actions>
				<NcButton :disabled="busy" @click="widerrufen = null">
					{{ t('projektwerk', 'Abbrechen') }}
				</NcButton>
				<NcButton variant="error" :disabled="busy" @click="widerrufenBestaetigt">
					{{ t('projektwerk', 'Widerrufen') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script lang="ts">
import type { PropType } from 'vue'
import type { McpKey, McpKeyList } from '@/services/mcpKeys'

import { t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AlertIcon from 'vue-material-design-icons/AlertCircleOutline.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import { createMcpKey, fetchMcpKeys, revokeMcpKey } from '@/services/mcpKeys'
import { showFailure } from '@/services/toast'
import { copyText } from '@/utils/clipboard'
import { formatUnixDate } from '@/utils/date'

/** Der Klartext-Schlüssel lebt nur in `token`, damit er nirgends zwischengespeichert wird. */
export default defineComponent({
	name: 'McpKeysSettings',

	components: { AlertIcon, ContentCopyIcon, NcButton, NcCheckboxRadioSwitch, NcDialog, NcNoteCard, NcTextField },

	props: {
		/** Der beim Öffnen der Seite geladene Stand. */
		initial: { type: Object as PropType<McpKeyList>, required: true },
	},

	emits: ['changed'],

	data() {
		return {
			list: { ...this.initial } as McpKeyList,
			keys: [...this.initial.keys] as McpKey[],
			busy: false,
			name: '',
			readOnly: false,
			/** Der frisch erzeugte Schlüssel im Klartext, bis er geschlossen wird. */
			token: '',
			/** Fehlertext des letzten Erzeugens (400/409). */
			fehler: '',
			/** Der Schlüssel, dessen Widerruf bestätigt werden soll. */
			widerrufen: null as McpKey | null,
		}
	},

	computed: {
		/** Platzhalter für den Schlüssel in den Anleitungen, nie der echte Schlüssel. */
		platzhalter(): string {
			return t('projektwerk', 'DEIN_SCHLÜSSEL')
		},

		claudeCode(): string {
			return `claude mcp add --transport http projektwerk ${this.list.url} --header "Authorization: Bearer ${this.platzhalter}"`
		},

		cursorConfig(): string {
			return JSON.stringify({
				mcpServers: {
					projektwerk: { url: this.list.url, headers: { Authorization: `Bearer ${this.platzhalter}` } },
				},
			}, null, 2)
		},

		vsCodeConfig(): string {
			return JSON.stringify({
				servers: {
					projektwerk: { type: 'http', url: this.list.url, headers: { Authorization: `Bearer ${this.platzhalter}` } },
				},
			}, null, 2)
		},
	},

	beforeUnmount() {
		this.token = ''
	},

	methods: {
		t,
		formatUnixDate,
		copyText,

		tokenSchliessen(): void {
			this.token = ''
		},

		async nachladen(): Promise<void> {
			const stand = await fetchMcpKeys()
			this.list = stand
			this.keys = stand.keys
			this.$emit('changed', stand)
		},

		/** Die Aktion selbst hat geklappt; scheitert nur die Liste, ist das eine eigene Meldung. */
		async nachladenOderMelden(): Promise<void> {
			try {
				await this.nachladen()
			} catch (e) {
				showFailure(e, t('projektwerk', 'Die Liste konnte nicht aktualisiert werden.'))
			}
		},

		async erzeugen(): Promise<void> {
			if (this.busy || this.name.trim() === '') {
				return
			}

			this.busy = true
			this.fehler = ''
			try {
				const created = await createMcpKey(this.name.trim(), this.readOnly)
				this.token = created.token
				this.name = ''
				this.readOnly = false
				await this.nachladenOderMelden()
			} catch (e) {
				const error = e as { status?: number, message?: string }
				if (error.status === 400 || error.status === 409) {
					this.fehler = error.message ?? ''
				} else {
					showFailure(e, t('projektwerk', 'Schlüssel konnte nicht erzeugt werden'))
				}
			} finally {
				this.busy = false
			}
		},

		async widerrufenBestaetigt(): Promise<void> {
			const key = this.widerrufen
			if (this.busy || key === null) {
				return
			}

			this.busy = true
			try {
				await revokeMcpKey(key.id)
				this.widerrufen = null
				await this.nachladenOderMelden()
			} catch (e) {
				showFailure(e, t('projektwerk', 'Schlüssel konnte nicht widerrufen werden'))
			} finally {
				this.busy = false
			}
		},
	},
})
</script>

<style scoped>
/* Schmale Einstellungskarte: Spalten enger als in den Projekttabellen. */
.pw-table.pw-mcp__table th,
.pw-table.pw-mcp__table td {
	padding-inline: 8px;
	white-space: normal;
}

.pw-mcp__table .pw-table__name {
	min-width: 96px;
}

.pw-mcp__sub {
	display: block;
	font-size: 13px;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
}

.pw-mcp__code {
	padding: 8px 12px;
	overflow-x: auto;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-background-dark);
	font-size: 13px;
	white-space: pre;
}

.pw-mcp__expired {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	color: var(--color-error-text, var(--color-error));
}

.pw-mcp__token {
	margin-block-end: 12px;
}
</style>
