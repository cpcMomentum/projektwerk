/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as L10n from '@nextcloud/l10n'
import type { Report } from '@/services/moderation'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import BlockedPeople from '@/components/BlockedPeople.vue'
import ModerationSettings from '@/components/ModerationSettings.vue'
import ProjectReports from '@/components/ProjectReports.vue'
import ReportList from '@/components/ReportList.vue'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof L10n>()),
	t: (_app: string, text: string, vars?: Record<string, string>) => text.replace(/\{(\w+)\}/g, (_m, k: string) => vars?.[k] ?? ''),
}))
const api = vi.hoisted(() => ({
	fetchReports: vi.fn(),
	resolveReport: vi.fn(),
	fetchModeration: vi.fn(),
	resolveAdminReport: vi.fn(),
	saveBlockedWords: vi.fn(),
	fetchBlocks: vi.fn(),
	unblock: vi.fn(),
}))
vi.mock('@/services/moderation', () => api)
const toast = vi.hoisted(() => ({ showFailure: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@/services/toast', () => toast)

const stubs = {
	NcButton: { props: ['disabled'], emits: ['click'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
	NcDateTime: { template: '<time />' },
	NcTextArea: { props: ['modelValue'], emits: ['update:modelValue'], template: '<textarea :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
}

const comment: Report = {
	id: 5,
	type: 'comment',
	reason: 'harassment',
	note: 'unhöflich',
	state: 'open',
	createdAt: '2026-12-23T12:00:00+00:00',
	handledAt: null,
	handledBy: null,
	reporter: { userId: 'carla', displayName: 'Carla' },
	person: { userId: 'bert', displayName: 'Bert' },
	ticket: { id: 3, number: 7, title: 'Angebot' },
	content: 'Du <b>Dings</b>',
}

/**
 * @param wrapper Die gemountete Komponente.
 * @param label Beschriftung des Knopfs.
 */
function button(wrapper: ReturnType<typeof mount>, label: string) {
	return wrapper.findAll('button').find((b) => b.text() === label)
}

describe('ReportList', () => {
	const list = (report: Partial<Report> = {}, admin = false) => mount(ReportList, { props: { reports: [{ ...comment, ...report }], admin }, global: { stubs } })

	it('zeigt Person, Grund, Vorgang und den Inhalt als reinen Text', () => {
		const wrapper = list()

		expect(wrapper.text()).toContain('Kommentar von Bert')
		expect(wrapper.text()).toContain('Beleidigung oder Belästigung')
		expect(wrapper.find('a').text()).toBe('#7 Angebot')
		expect(wrapper.find('blockquote').text()).toBe('Du <b>Dings</b>')
		expect(wrapper.find('b').exists()).toBe(false)
	})

	it('entfernt erst nach der Rückfrage', async () => {
		const wrapper = list()
		await button(wrapper, 'Inhalt entfernen')!.trigger('click')
		expect(wrapper.emitted('resolve')).toBeUndefined()

		await button(wrapper, 'Für alle entfernen')!.trigger('click')
		expect(wrapper.emitted('resolve')![0]).toEqual([expect.objectContaining({ id: 5 }), 'remove'])
	})

	it('bietet bei Personen und verschwundenem Inhalt kein Entfernen an', () => {
		expect(button(list({ type: 'user', content: null }), 'Inhalt entfernen')).toBeUndefined()
		expect(button(list({ content: null }), 'Inhalt entfernen')).toBeUndefined()
		expect(button(list({ content: null }), 'Erledigt')).toBeDefined()
	})

	it('sagt der Administration, dass sie den Inhalt nicht sieht, und lässt sie ihn entfernen', () => {
		const wrapper = list({ content: null, ticket: null }, true)

		expect(wrapper.text()).toContain('weil ihn nur Projektmitglieder sehen dürfen')
		expect(button(wrapper, 'Inhalt entfernen')).toBeDefined()
	})

	it('zeigt bei bearbeiteten Meldungen das Ergebnis ohne Knöpfe', () => {
		const wrapper = list({ state: 'removed', handledBy: { userId: 'anna', displayName: 'Anna' } })

		expect(wrapper.text()).toContain('Inhalt entfernt von Anna')
		expect(wrapper.findAll('button')).toHaveLength(0)
	})
})

describe('Meldungen und Blockierungen laden und speichern', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		api.fetchReports.mockResolvedValue([comment])
		api.fetchModeration.mockResolvedValue({ reports: [], blockedWords: ['Mist'] })
		api.fetchBlocks.mockResolvedValue([{ userId: 'bert', displayName: 'Bert', createdAt: null }])
	})

	it('lädt die Projektmeldungen nach dem Bearbeiten neu, auch wenn jemand schneller war', async () => {
		api.resolveReport.mockRejectedValue(new Error('409'))
		const wrapper = mount(ProjectReports, { props: { boardId: 1 }, global: { stubs } })
		await flushPromises()
		await button(wrapper, 'Unbegründet')!.trigger('click')
		await flushPromises()

		expect(api.resolveReport).toHaveBeenCalledWith(1, 5, 'dismiss')
		expect(toast.showFailure).toHaveBeenCalled()
		expect(api.fetchReports).toHaveBeenCalledTimes(2)
	})

	it('speichert die Wortsperre zeilenweise und übernimmt die Antwort', async () => {
		api.saveBlockedWords.mockResolvedValue(['Mist', 'Quark'])
		const wrapper = mount(ModerationSettings, { global: { stubs } })
		await flushPromises()
		expect(button(wrapper, 'Speichern')!.attributes('disabled')).toBeDefined()

		await wrapper.find('textarea').setValue('Mist\nQuark\n')
		await button(wrapper, 'Speichern')!.trigger('click')
		await flushPromises()

		expect(api.saveBlockedWords).toHaveBeenCalledWith(['Mist', 'Quark', ''])
		expect((wrapper.find('textarea').element as HTMLTextAreaElement).value).toBe('Mist\nQuark')
	})

	it('hebt eine Blockierung auf', async () => {
		api.unblock.mockResolvedValue([])
		const wrapper = mount(BlockedPeople, { global: { stubs } })
		await flushPromises()
		await button(wrapper, 'Blockierung aufheben')!.trigger('click')
		await flushPromises()

		expect(api.unblock).toHaveBeenCalledWith('bert')
		expect(wrapper.text()).toContain('Du hast niemanden blockiert.')
	})
})
