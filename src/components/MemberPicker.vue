<template>
	<div class="pw-member-picker">
		<fieldset class="pw-nurlesen" :disabled="readOnly">
			<div class="pw-settings__row">
				<!-- Eigener Endpunkt, weil Nextclouds Personensuche in Gast-Sitzungen leer bleibt. -->
				<NcTextField
					v-model="search"
					:labelOutside="true"
					:aria-label="t('projektwerk', 'Person suchen')"
					:placeholder="t('projektwerk', 'Person suchen')"
					@update:modelValue="searchPeople" />
				<select v-model="role" :aria-label="t('projektwerk', 'Rolle')">
					<option value="internal">
						{{ t('projektwerk', 'Intern') }}
					</option>
					<option value="external">
						{{ t('projektwerk', 'Kundenseite') }}
					</option>
				</select>
				<NcButton :disabled="busy || selected === null" @click="add">
					{{ t('projektwerk', 'Hinzufügen') }}
				</NcButton>
			</div>
		</fieldset>

		<div v-if="candidates.length > 0" class="pw-settings__hits">
			<button
				v-for="person in candidates"
				:key="person.userId"
				type="button"
				class="pw-settings__hit"
				:aria-pressed="selected?.userId === person.userId"
				@click="selected = person">
				<!-- E-Mail trennt gleichnamige Konten; bei Gästen wäre sie nur die Einladungsadresse. -->
				<span class="pw-person__name">{{ person.displayName }}</span>
				<span v-if="person.email || person.isGuest" class="pw-person__org">
					{{ person.email || t('projektwerk', 'Gast') }}
				</span>
			</button>
		</div>
		<span v-else-if="search.trim() !== '' && !searching" class="pw-settings__hint">
			{{ t('projektwerk', 'Keine passenden Konten gefunden.') }}
		</span>
	</div>
</template>

<script lang="ts">
import type { PropType } from 'vue'
import type { Candidate } from '@/services/settings'
import type { MemberRole } from '@/types/board'

import { t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { searchCandidates } from '@/services/settings'
import { showFailure } from '@/services/toast'

export interface PickedMember {
	userId: string
	displayName: string
	role: MemberRole
}

/** Suche, Treffer, Rolle; hinzufügen und danach `clear()` rufen macht der Elternteil, damit ein Fehler die Auswahl stehen lässt. */
export default defineComponent({
	name: 'MemberPicker',

	components: { NcButton, NcTextField },

	props: {
		/** `null`, solange das Board noch nicht angelegt ist: Dann wird nicht gesucht. */
		boardId: { type: Number as PropType<number | null>, default: null },
		busy: { type: Boolean, default: false },
		readOnly: { type: Boolean, default: false },
	},

	emits: ['add'],

	data() {
		return {
			search: '',
			searching: false,
			candidates: [] as Candidate[],
			searchTimer: null as ReturnType<typeof setTimeout> | null,
			searchToken: 0,
			selected: null as Candidate | null,
			role: 'external' as MemberRole,
		}
	},

	beforeUnmount() {
		this.cancelSearch()
	},

	methods: {
		t,

		/** Entprellt; der Zähler verwirft Antworten, die im Netz die Reihenfolge tauschen. */
		searchPeople(): void {
			if (this.searchTimer !== null) {
				clearTimeout(this.searchTimer)
				this.searchTimer = null
			}
			this.selected = null
			this.searchToken += 1

			const begriff = this.search.trim()
			if (begriff === '' || this.boardId === null) {
				this.candidates = []
				this.searching = false
				return
			}

			this.searching = true
			const token = this.searchToken
			const boardId = this.boardId
			this.searchTimer = setTimeout(async () => {
				this.searchTimer = null
				try {
					const treffer = await searchCandidates(boardId, begriff)
					if (token === this.searchToken) {
						this.candidates = treffer
					}
				} catch (e) {
					if (token === this.searchToken) {
						// Ohne Verwaltungsrecht kommt 403 statt einer leeren Liste; die Meldung sagt, woran es liegt.
						this.candidates = []
						showFailure(e, t('projektwerk', 'Suche fehlgeschlagen'))
					}
				} finally {
					if (token === this.searchToken) {
						this.searching = false
					}
				}
			}, 300)
		},

		/** Schwebende Suche stilllegen, damit keine Antwort in eine geschlossene Ansicht fällt. */
		cancelSearch(): void {
			if (this.searchTimer !== null) {
				clearTimeout(this.searchTimer)
				this.searchTimer = null
			}
			this.searchToken += 1
			this.searching = false
			this.candidates = []
		},

		add(): void {
			if (this.selected === null || this.busy) {
				return
			}
			const picked: PickedMember = {
				userId: this.selected.userId,
				displayName: this.selected.displayName,
				role: this.role,
			}
			this.$emit('add', picked)
		},

		/** Nach erfolgreichem Hinzufügen: Suche, Treffer und Auswahl leeren, die Rolle bleibt. */
		clear(): void {
			this.cancelSearch()
			this.search = ''
			this.selected = null
		},
	},
})
</script>

<style scoped>
/* Zeile und Treffer liegen weiter direkt im Abstands-Raster des umgebenden Abschnitts. */
.pw-member-picker {
	display: contents;
}
</style>
