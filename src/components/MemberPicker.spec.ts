/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Candidate } from '@/services/settings'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const searchCandidates = vi.fn()
const showFailure = vi.fn()

vi.mock('@/services/settings', () => ({
	searchCandidates: (...args: unknown[]) => searchCandidates(...args),
}))
vi.mock('@/services/toast', () => ({
	showFailure: (...args: unknown[]) => showFailure(...args),
}))
vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, text: string) => text,
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: { name: 'NcButton', emits: ['click'], template: '<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>' },
}))
vi.mock('@nextcloud/vue/components/NcTextField', () => ({
	default: {
		name: 'NcTextField',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template: '<input type="text" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
}))

/**
 * @param userId Kennung.
 * @param displayName Anzeigename.
 */
function person(userId: string, displayName: string): Candidate {
	return { userId, displayName, email: '', isGuest: false } as Candidate
}

let wrapper: VueWrapper | null = null

/**
 * @param props Eigenschaften des Bauteils.
 */
async function mountPicker(props: Record<string, unknown> = { boardId: 5 }): Promise<VueWrapper> {
	const { default: MemberPicker } = await import('./MemberPicker.vue')
	wrapper = mount(MemberPicker, { props })
	return wrapper
}

/**
 * @param w Das Bauteil.
 * @param text Der getippte Suchbegriff.
 */
async function tippen(w: VueWrapper, text: string): Promise<void> {
	await w.get('input[type="text"]').setValue(text)
}

/**
 * @param w Das Bauteil.
 */
function hinzufuegen(w: VueWrapper) {
	return w.findAll('button').find((b) => b.text() === 'Hinzufügen')!
}

beforeEach(() => {
	vi.useFakeTimers()
	searchCandidates.mockReset()
	showFailure.mockReset()
})

afterEach(() => {
	wrapper?.unmount()
	wrapper = null
	vi.useRealTimers()
})

describe('MemberPicker', () => {
	it('sucht entprellt: mehrere Anschläge, eine Anfrage nach 300 ms', async () => {
		searchCandidates.mockResolvedValue([person('anna', 'Anna Reuter')])
		const w = await mountPicker()

		await tippen(w, 'a')
		await tippen(w, 'an')
		await tippen(w, 'ann')
		await vi.advanceTimersByTimeAsync(299)
		expect(searchCandidates).not.toHaveBeenCalled()

		await vi.advanceTimersByTimeAsync(1)
		await flushPromises()

		expect(searchCandidates).toHaveBeenCalledTimes(1)
		expect(searchCandidates).toHaveBeenCalledWith(5, 'ann')
		expect(w.findAll('.pw-settings__hit')).toHaveLength(1)
	})

	it('verwirft eine veraltete Antwort, die nach der neueren ankommt', async () => {
		let alteAntwort: (v: Candidate[]) => void = () => {}
		searchCandidates
			.mockImplementationOnce(() => new Promise((resolve) => {
				alteAntwort = resolve
			}))
			.mockResolvedValueOnce([person('bert', 'Bert König')])
		const w = await mountPicker()

		await tippen(w, 'a')
		await vi.advanceTimersByTimeAsync(300)
		await tippen(w, 'b')
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		alteAntwort([person('anna', 'Anna Reuter')])
		await flushPromises()

		expect(w.findAll('.pw-settings__hit').map((h) => h.text())).toEqual(['Bert König'])
	})

	it('meldet einen Fehler der Suche per Toast und leert die Treffer', async () => {
		searchCandidates.mockRejectedValue(Object.assign(new Error('Verboten'), { response: { status: 403 } }))
		const w = await mountPicker()

		await tippen(w, 'a')
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()

		expect(showFailure).toHaveBeenCalledTimes(1)
		expect(showFailure.mock.calls[0][1]).toBe('Suche fehlgeschlagen')
		expect(w.findAll('.pw-settings__hit')).toHaveLength(0)
	})

	it('räumt den Timer beim Schließen auf: keine Anfrage nach dem Abbau', async () => {
		const w = await mountPicker()

		await tippen(w, 'a')
		w.unmount()
		wrapper = null
		await vi.advanceTimersByTimeAsync(1000)

		expect(searchCandidates).not.toHaveBeenCalled()
	})

	it('sucht nicht, solange es noch kein Board gibt', async () => {
		const w = await mountPicker({ boardId: null })

		await tippen(w, 'a')
		await vi.advanceTimersByTimeAsync(1000)

		expect(searchCandidates).not.toHaveBeenCalled()
	})

	it('meldet den gewählten Treffer mit Rolle nach oben und behält die Auswahl, bis der Elternteil leert', async () => {
		searchCandidates.mockResolvedValue([person('anna', 'Anna Reuter')])
		const w = await mountPicker()

		expect(hinzufuegen(w).attributes('disabled')).toBeDefined()
		await tippen(w, 'an')
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		await w.get('.pw-settings__hit').trigger('click')
		await w.get('select').setValue('internal')
		await hinzufuegen(w).trigger('click')

		expect(w.emitted('add')).toEqual([[{ userId: 'anna', displayName: 'Anna Reuter', role: 'internal' }]])
		expect(w.get('.pw-settings__hit').attributes('aria-pressed')).toBe('true')

		;(w.vm as unknown as { clear: () => void }).clear()
		await flushPromises()

		expect((w.get('input[type="text"]').element as HTMLInputElement).value).toBe('')
		expect(w.findAll('.pw-settings__hit')).toHaveLength(0)
		expect((w.get('select').element as HTMLSelectElement).value).toBe('internal')
	})

	it('sperrt Hinzufügen, solange der Elternteil schreibt', async () => {
		searchCandidates.mockResolvedValue([person('anna', 'Anna Reuter')])
		const w = await mountPicker({ boardId: 5, busy: true })

		await tippen(w, 'an')
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		await w.get('.pw-settings__hit').trigger('click')

		expect(hinzufuegen(w).attributes('disabled')).toBeDefined()
	})
	it('sperrt bei Nur-Lesen die Eingabezeile', async () => {
		const w = await mountPicker({ boardId: 5, readOnly: true })

		expect(w.get('fieldset').attributes('disabled')).toBeDefined()
	})

	it('cancelSearch verwirft eine schwebende Suche', async () => {
		const w = await mountPicker()

		await tippen(w, 'a')
		;(w.vm as unknown as { cancelSearch: () => void }).cancelSearch()
		await vi.advanceTimersByTimeAsync(1000)

		expect(searchCandidates).not.toHaveBeenCalled()
	})
})
