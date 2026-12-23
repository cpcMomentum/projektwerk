<!--
  - SPDX-FileCopyrightText: 2026 cpcMomentum
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="pw-meldungen">
		<p v-if="reports.length === 0" class="pw-verlauf__leer">
			{{ t('projektwerk', 'Keine Meldungen.') }}
		</p>
		<ol v-else class="pw-verlauf__liste">
			<li
				v-for="report in reports"
				:key="report.id"
				class="pw-meldung"
				:data-report-id="report.id">
				<p class="pw-meldung__kopf">
					<strong>{{ what(report) }}</strong>
					· {{ reasonLabel(report.reason) }}
				</p>
				<p class="pw-verlauf__meta">
					{{ t('projektwerk', 'Gemeldet von {name}', { name: report.reporter?.displayName ?? t('projektwerk', 'gelöschtes Konto') }, undefined, RAW) }}
					· <NcDateTime :timestamp="new Date(report.createdAt)" relativeTime="short" />
					<template v-if="report.ticket">
						· <a :href="ticketUrl(report.ticket.id)">{{ '#' + report.ticket.number + ' ' + report.ticket.title }}</a>
					</template>
				</p>
				<blockquote v-if="report.content" class="pw-meldung__inhalt">
					{{ report.content }}
				</blockquote>
				<p v-else-if="admin && report.type !== 'user'" class="pw-verlauf__meta">
					{{ t('projektwerk', 'Den Inhalt zeigt ProjektWerk hier nicht, weil ihn nur Projektmitglieder sehen dürfen. Im Zweifel frag bei der meldenden Person nach.') }}
				</p>
				<p v-else-if="report.type !== 'user' && report.state === 'open'" class="pw-verlauf__meta">
					{{ t('projektwerk', 'Der gemeldete Inhalt ist nicht mehr zu finden.') }}
				</p>
				<p v-if="report.note" class="pw-meldung__anmerkung">
					{{ t('projektwerk', 'Anmerkung: {note}', { note: report.note }, undefined, RAW) }}
				</p>

				<div v-if="report.state !== 'open'" class="pw-verlauf__meta">
					{{ outcome(report) }}
				</div>
				<div v-else-if="confirming === report.id" class="pw-comment__confirm">
					<p>{{ confirmText(report) }}</p>
					<p v-if="admin">
						{{ t('projektwerk', 'Du entfernst den Inhalt, ohne ihn zu sehen, allein auf die Meldung hin.') }}
					</p>
					<div class="pw-comment__actions">
						<NcButton :disabled="busy" @click="confirming = null">
							{{ t('projektwerk', 'Abbrechen') }}
						</NcButton>
						<NcButton variant="error" :disabled="busy" @click="act(report, 'remove')">
							{{ t('projektwerk', 'Für alle entfernen') }}
						</NcButton>
					</div>
				</div>
				<div v-else class="pw-meldung__aktionen">
					<NcButton
						v-if="removable(report)"
						variant="error"
						:disabled="busy"
						@click="confirming = report.id">
						{{ t('projektwerk', 'Inhalt entfernen') }}
					</NcButton>
					<NcButton :disabled="busy" @click="act(report, 'done')">
						{{ t('projektwerk', 'Erledigt') }}
					</NcButton>
					<NcButton variant="tertiary" :disabled="busy" @click="act(report, 'dismiss')">
						{{ t('projektwerk', 'Unbegründet') }}
					</NcButton>
				</div>
			</li>
		</ol>
	</div>
</template>

<script lang="ts">
import type { PropType } from 'vue'
import type { Report, ReportAction } from '@/services/moderation'

import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTime from '@nextcloud/vue/components/NcDateTime'

// Die Werte landen per Mustache im Text, Vue escaped selbst.
const RAW = { escape: false }

/** Meldungen samt Aktionen; dieselbe Liste für Projektverwaltung und Administration. */
export default defineComponent({
	name: 'ReportList',

	components: { NcButton, NcDateTime },

	props: {
		reports: { type: Array as PropType<Report[]>, required: true },
		busy: { type: Boolean, default: false },
		admin: { type: Boolean, default: false },
	},

	emits: {
		resolve: (report: Report, action: ReportAction) => report.id > 0 && action.length > 0,
	},

	data() {
		return {
			confirming: null as number | null,
			RAW,
		}
	},

	methods: {
		t,

		ticketUrl(ticketId: number): string {
			return generateUrl('/apps/projektwerk/t/{ticketId}', { ticketId })
		},

		/**
		 * Die Administration sieht den Inhalt nie, kann ihn aber auf die Meldung hin entfernen.
		 *
		 * @param report Die Meldung.
		 */
		removable(report: Report): boolean {
			return report.type !== 'user' && (this.admin || report.content !== null)
		},

		act(report: Report, action: ReportAction): void {
			this.confirming = null
			this.$emit('resolve', report, action)
		},

		what(report: Report): string {
			const name = report.person?.displayName ?? t('projektwerk', 'gelöschtes Konto')
			switch (report.type) {
				case 'ticket':
					return t('projektwerk', 'Vorgang von {name}', { name }, undefined, RAW)
				case 'comment':
					return t('projektwerk', 'Kommentar von {name}', { name }, undefined, RAW)
				case 'attachment':
					return t('projektwerk', 'Anhang von {name}', { name }, undefined, RAW)
				default:
					return t('projektwerk', 'Person: {name}', { name }, undefined, RAW)
			}
		},

		reasonLabel(reason: string): string {
			switch (reason) {
				case 'harassment':
					return t('projektwerk', 'Beleidigung oder Belästigung')
				case 'hate':
					return t('projektwerk', 'Hass oder Diskriminierung')
				case 'sexual':
					return t('projektwerk', 'Sexueller Inhalt')
				case 'violence':
					return t('projektwerk', 'Gewalt oder Drohung')
				case 'illegal':
					return t('projektwerk', 'Rechtswidriger Inhalt')
				case 'spam':
					return t('projektwerk', 'Spam oder Betrug')
				default:
					return t('projektwerk', 'Anderer Grund')
			}
		},

		confirmText(report: Report): string {
			switch (report.type) {
				case 'comment':
					return t('projektwerk', 'Der Kommentar wird für alle endgültig entfernt.')
				case 'attachment':
					return t('projektwerk', 'Der Anhang wird vom Vorgang gelöst. Die Datei bleibt im Projektordner liegen; dort löschst du sie bei Bedarf selbst.')
				default:
					return t('projektwerk', 'Der ganze Vorgang mit Kommentaren und Arbeitsschritten wird für alle entfernt.')
			}
		},

		outcome(report: Report): string {
			const name = report.handledBy?.displayName ?? t('projektwerk', 'gelöschtes Konto')
			switch (report.state) {
				case 'removed':
					return t('projektwerk', 'Inhalt entfernt von {name}', { name }, undefined, RAW)
				case 'dismissed':
					return t('projektwerk', 'Als unbegründet geschlossen von {name}', { name }, undefined, RAW)
				default:
					return t('projektwerk', 'Als erledigt geschlossen von {name}', { name }, undefined, RAW)
			}
		},
	},
})
</script>
