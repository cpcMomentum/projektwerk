<!--
  - SPDX-FileCopyrightText: 2026 cpcMomentum
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="pw-settings-card">
		<h3 class="pw-settings-card__title">
			{{ t('projektwerk', 'Blockierte Personen') }}
		</h3>
		<section class="pw-form-section">
			<p class="pw-settings__hint">
				{{ t('projektwerk', 'Kommentare und Erwähnungen dieser Personen siehst du nicht, im Browser wie in der Handy-App. Vorgänge und Zuweisungen bleiben sichtbar. Die Personen erfahren nichts davon.') }}
			</p>
			<p v-if="people !== null && people.length === 0" class="pw-verlauf__leer">
				{{ t('projektwerk', 'Du hast niemanden blockiert.') }}
			</p>
			<ul v-else class="pw-verlauf__liste">
				<li v-for="person in people ?? []" :key="person.userId" class="pw-meldung__person">
					<span>{{ person.displayName }}</span>
					<NcButton :disabled="busy" @click="aufheben(person.userId)">
						{{ t('projektwerk', 'Blockierung aufheben') }}
					</NcButton>
				</li>
			</ul>
		</section>
	</div>
</template>

<script lang="ts">
import type { BlockedPerson } from '@/services/moderation'

import { t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import { fetchBlocks, unblock } from '@/services/moderation'
import { showFailure } from '@/services/toast'

export default defineComponent({
	name: 'BlockedPeople',

	components: { NcButton },

	data() {
		return {
			people: null as BlockedPerson[] | null,
			busy: false,
		}
	},

	async mounted() {
		try {
			this.people = await fetchBlocks()
		} catch (e) {
			showFailure(e, t('projektwerk', 'Einstellungen konnten nicht geladen werden'))
		}
	},

	methods: {
		t,

		async aufheben(userId: string): Promise<void> {
			this.busy = true
			try {
				this.people = await unblock(userId)
			} catch (e) {
				showFailure(e, t('projektwerk', 'Die Blockierung konnte nicht aufgehoben werden'))
			} finally {
				this.busy = false
			}
		},
	},
})
</script>
