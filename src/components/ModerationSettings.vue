<!--
  - SPDX-FileCopyrightText: 2026 cpcMomentum
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="pw-settings-card">
		<h3 class="pw-settings-card__title">
			{{ t('projektwerk', 'Meldungen und Wortsperre') }}
		</h3>
		<section class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Meldungen an die Administration') }}
			</h4>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Meldungen gehen an die Projektverwaltung. Hier landen nur die, die dort niemand bearbeiten kann, etwa zu internen Vorgängen der Kundenseite oder wenn die einzige verwaltende Person selbst beteiligt ist.') }}
			</p>
			<ReportList
				v-if="reports !== null"
				:reports="reports"
				:busy="busy"
				admin
				@resolve="resolve" />
		</section>

		<section class="pw-form-section">
			<h4>
				{{ t('projektwerk', 'Wortsperre') }}
			</h4>
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Texte mit einem dieser Wörter nimmt ProjektWerk nicht an, im Browser wie in der Handy-App. Verglichen werden ganze Wörter, Groß- und Kleinschreibung spielt keine Rolle. Bestehende Texte bleiben unverändert.') }}
			</p>
			<div class="pw-feld">
				<label class="pw-feld__label" for="pw-blocked-words">{{ t('projektwerk', 'Gesperrte Wörter (eines pro Zeile)') }}</label>
				<NcTextArea
					id="pw-blocked-words"
					v-model="draft"
					:labelOutside="true"
					:label="t('projektwerk', 'Gesperrte Wörter (eines pro Zeile)')"
					rows="5"
					:disabled="busy" />
			</div>
			<NcButton :disabled="busy || draft === saved" @click="saveWords">
				{{ t('projektwerk', 'Speichern') }}
			</NcButton>
		</section>
	</div>
</template>

<script lang="ts">
import type { Report, ReportAction } from '@/services/moderation'

import { t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import ReportList from '@/components/ReportList.vue'
import { fetchModeration, resolveAdminReport, saveBlockedWords } from '@/services/moderation'
import { showFailure, showSuccess } from '@/services/toast'

export default defineComponent({
	name: 'ModerationSettings',

	components: { NcButton, NcTextArea, ReportList },

	data() {
		return {
			reports: null as Report[] | null,
			saved: '',
			draft: '',
			busy: false,
		}
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		async load(): Promise<void> {
			try {
				const { reports, blockedWords } = await fetchModeration()
				this.reports = reports
				// Ein angefangener Entwurf überlebt das Nachladen nach einer bearbeiteten Meldung.
				if (this.draft === this.saved) {
					this.draft = blockedWords.join('\n')
				}
				this.saved = blockedWords.join('\n')
			} catch (e) {
				showFailure(e, t('projektwerk', 'Einstellungen konnten nicht geladen werden'))
			}
		},

		async resolve(report: Report, action: ReportAction): Promise<void> {
			this.busy = true
			try {
				await resolveAdminReport(report.id, action)
			} catch (e) {
				showFailure(e, t('projektwerk', 'Die Meldung konnte nicht bearbeitet werden'))
			} finally {
				this.busy = false
			}
			await this.load()
		},

		async saveWords(): Promise<void> {
			this.busy = true
			try {
				this.saved = (await saveBlockedWords(this.draft.split('\n'))).join('\n')
				this.draft = this.saved
				showSuccess(t('projektwerk', 'Gespeichert'))
			} catch (e) {
				showFailure(e, t('projektwerk', 'Die Wortliste konnte nicht gespeichert werden'))
			} finally {
				this.busy = false
			}
		},
	},
})
</script>
