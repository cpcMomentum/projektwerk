/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as L10n from '@nextcloud/l10n'
import type { McpKeyList } from '@/services/mcpKeys'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import McpKeysSettings from '@/components/McpKeysSettings.vue'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof L10n>()),
	t: (_app: string, text: string, vars?: Record<string, string>) => text.replace(/\{(\w+)\}/g, (_m, k: string) => vars?.[k] ?? ''),
}))

const api = vi.hoisted(() => ({
	fetchMcpKeys: vi.fn(),
	createMcpKey: vi.fn(),
	revokeMcpKey: vi.fn(),
}))
vi.mock('@/services/mcpKeys', () => api)
const toast = vi.hoisted(() => ({ showFailure: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@/services/toast', () => toast)

const key = { id: 7, name: 'Laptop', readOnly: true, createdAt: 1700000000, expiresAt: 1800000000, expired: false, lastUsedAt: null }
const stand: McpKeyList = { enabled: true, licensed: true, url: 'https://nc.example/mcp', keyDays: 90, keys: [key] }

const stubs = {
	NcButton: {
		props: ['variant', 'disabled'],
		emits: ['click'],
		template: '<button class="stub-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcNoteCard: { props: ['type', 'text'], template: '<div :class="[\'stub-note\', \'stub-note--\' + type]"><slot>{{ text }}</slot></div>' },
	NcTextField: {
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template: '<input class="stub-field" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
	NcCheckboxRadioSwitch: { props: ['modelValue'], emits: ['update:modelValue'], template: '<button class="stub-switch" :data-on="modelValue" @click="$emit(\'update:modelValue\', !modelValue)"><slot /></button>' },
	NcDialog: { props: ['open', 'name'], template: '<div v-if="open" class="stub-dialog"><slot /><slot name="actions" /></div>' },
}

/**
 * @param button Beschriftung des gesuchten Knopfs.
 * @param wrapper Die gemountete Komponente.
 */
function knopf(wrapper: ReturnType<typeof mount>, button: string) {
	return wrapper.findAll('button').filter((b) => b.text() === button)
}

describe('McpKeysSettings', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		api.fetchMcpKeys.mockResolvedValue(stand)
	})

	it('zeigt den Klartext-Schlüssel einmal und löscht ihn beim Schließen', async () => {
		api.createMcpKey.mockResolvedValue({ token: 'pwk_geheim', key })
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })
		expect(wrapper.find('.stub-note--success').exists()).toBe(false)

		const felder = wrapper.findAll('.stub-field')
		await felder[1]!.setValue('Neu')
		await knopf(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(api.createMcpKey).toHaveBeenCalledWith('Neu', false)
		const box = wrapper.find('.stub-note--success')
		expect(box.exists()).toBe(true)
		expect((box.find('.stub-field').element as HTMLInputElement).value).toBe('pwk_geheim')

		await knopf(wrapper, 'Schließen')[0]!.trigger('click')
		expect(wrapper.find('.stub-note--success').exists()).toBe(false)
		expect(wrapper.html()).not.toContain('pwk_geheim')
	})

	it('zeigt die Fehlermeldung bei 409', async () => {
		api.createMcpKey.mockRejectedValue({ status: 409, message: 'Es sind höchstens 5 gültige Schlüssel möglich.' })
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })

		await wrapper.findAll('.stub-field')[1]!.setValue('Neu')
		await knopf(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(wrapper.find('.stub-note--error').text()).toContain('höchstens 5')
	})

	it('fragt vor dem Widerruf nach', async () => {
		api.revokeMcpKey.mockResolvedValue(undefined)
		api.fetchMcpKeys.mockResolvedValue({ ...stand, keys: [] })
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })

		await knopf(wrapper, 'Widerrufen')[0]!.trigger('click')
		expect(api.revokeMcpKey).not.toHaveBeenCalled()
		expect(wrapper.find('.stub-dialog').text()).toContain('Schlüssel „Laptop“ widerrufen?')

		await wrapper.find('.stub-dialog').findAll('button').filter((b) => b.text() === 'Widerrufen')[0]!.trigger('click')
		await flushPromises()

		expect(api.revokeMcpKey).toHaveBeenCalledWith(7)
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)
	})

	it('trägt die Adresse, aber nie einen echten Schlüssel in die Anleitungen ein', () => {
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })
		const code = wrapper.findAll('pre').map((p) => p.text())

		expect(code).toHaveLength(3)
		for (const text of code) {
			expect(text).toContain('https://nc.example/mcp')
			expect(text).toContain('Bearer DEIN_SCHLÜSSEL')
		}
	})

	it('übergibt „Nur lesen“ und leert danach Name und Schalter', async () => {
		api.createMcpKey.mockResolvedValue({ token: 'pwk_x', key })
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })

		const feld = wrapper.findAll('.stub-field')[1]!
		await feld.setValue('Nur Lesen')
		await wrapper.find('.stub-switch').trigger('click')
		expect(wrapper.find('.stub-switch').attributes('data-on')).toBe('true')
		await knopf(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(api.createMcpKey).toHaveBeenCalledWith('Nur Lesen', true)
		expect((wrapper.findAll('.stub-field').at(-1)!.element as HTMLInputElement).value).toBe('')
		expect(wrapper.find('.stub-switch').attributes('data-on')).toBe('false')
	})

	it('löscht den Schlüssel beim Verlassen der Komponente', async () => {
		api.createMcpKey.mockResolvedValue({ token: 'pwk_geheim', key })
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })
		const vm = wrapper.vm as unknown as { token: string }

		await wrapper.findAll('.stub-field')[1]!.setValue('Neu')
		await knopf(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()
		expect(vm.token).toBe('pwk_geheim')

		wrapper.unmount()
		expect(vm.token).toBe('')
	})

	it('meldet ein scheiterndes Nachladen nach dem Erzeugen getrennt und lässt den Schlüssel stehen', async () => {
		api.createMcpKey.mockResolvedValue({ token: 'pwk_geheim', key })
		api.fetchMcpKeys.mockRejectedValue(new Error('offline'))
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })

		await wrapper.findAll('.stub-field')[1]!.setValue('Neu')
		await knopf(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(toast.showFailure).toHaveBeenCalledTimes(1)
		expect(toast.showFailure.mock.calls[0]![1]).toBe('Die Liste konnte nicht aktualisiert werden.')
		expect(wrapper.find('.stub-note--success').exists()).toBe(true)
	})

	it('meldet ein scheiterndes Nachladen nach dem Widerruf getrennt', async () => {
		api.revokeMcpKey.mockResolvedValue(undefined)
		api.fetchMcpKeys.mockRejectedValue(new Error('offline'))
		const wrapper = mount(McpKeysSettings, { props: { initial: stand }, global: { stubs } })

		await knopf(wrapper, 'Widerrufen')[0]!.trigger('click')
		await wrapper.find('.stub-dialog').findAll('button').filter((b) => b.text() === 'Widerrufen')[0]!.trigger('click')
		await flushPromises()

		expect(toast.showFailure).toHaveBeenCalledTimes(1)
		expect(toast.showFailure.mock.calls[0]![1]).toBe('Die Liste konnte nicht aktualisiert werden.')
	})

	it('sperrt den Kopieren-Knopf ohne Server-Adresse', () => {
		const wrapper = mount(McpKeysSettings, { props: { initial: { ...stand, url: '' } }, global: { stubs } })

		expect(knopf(wrapper, 'Kopieren')[0]!.attributes('disabled')).toBeDefined()
	})
})
