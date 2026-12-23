<!--
  - SPDX-FileCopyrightText: 2026 cpcMomentum
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<p v-if="reports === null" class="pw-verlauf__leer">
		{{ failed ? t('projektwerk', 'Die Meldungen konnten nicht geladen werden.') : t('projektwerk', 'Meldungen werden geladen …') }}
	</p>
	<ReportList
		v-else
		:reports="reports"
		:busy="busy"
		@resolve="resolve" />
</template>

<script lang="ts">
import type { Report, ReportAction } from '@/services/moderation'

import { t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import ReportList from '@/components/ReportList.vue'
import { fetchReports, resolveReport } from '@/services/moderation'
import { showFailure } from '@/services/toast'

export default defineComponent({
	name: 'ProjectReports',

	components: { ReportList },

	props: {
		boardId: { type: Number, required: true },
	},

	data() {
		return {
			reports: null as Report[] | null,
			failed: false,
			busy: false,
		}
	},

	watch: {
		boardId() {
			this.reports = null
			this.load()
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		async load(): Promise<void> {
			const boardId = this.boardId
			try {
				const reports = await fetchReports(boardId)
				if (boardId === this.boardId) {
					this.reports = reports
					this.failed = false
				}
			} catch {
				this.failed = true
			}
		},

		async resolve(report: Report, action: ReportAction): Promise<void> {
			this.busy = true
			try {
				await resolveReport(this.boardId, report.id, action)
			} catch (e) {
				showFailure(e, t('projektwerk', 'Die Meldung konnte nicht bearbeitet werden'))
			} finally {
				this.busy = false
			}
			await this.load()
		},
	},
})
</script>
