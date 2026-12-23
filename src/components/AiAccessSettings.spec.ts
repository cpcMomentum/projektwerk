/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as L10n from '@nextcloud/l10n'
import type { AiAccess } from '@/services/aiAccess'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AiAccessSettings from '@/components/AiAccessSettings.vue'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof L10n>()),
	t: (_app: string, text: string, vars?: Record<string, string>) => text.replace(/\{(\w+)\}/g, (_m, k: string) => vars?.[k] ?? ''),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path: string) => `/index.php${path}` }))

const api = vi.hoisted(() => ({
	fetchAiAccess: vi.fn(),
	saveAiAccessChanges: vi.fn(),
	blockAiAccess: vi.fn(),
	unblockAiAccess: vi.fn(),
}))
vi.mock('@/services/aiAccess', () => api)
const toast = vi.hoisted(() => ({ showFailure: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@/services/toast', () => toast)

const zugang = { id: 3, userId: 'anna', displayName: 'Anna', credential: 'key:5', via: 'key', keyName: 'Laptop', firstSeen: 1700000000, lastUsed: 1700000100, blockedAt: null }
const stand: AiAccess = { publicWrite: false, werkplus: true, enabled: true, url: 'https://nc.example/mcp', allowedClients: ['abc'], keyDays: 90, oidcAvailable: true, accesses: [zugang] }

const stubs = {
	NcButton: { props: ['disabled'], emits: ['click'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
	NcNoteCard: { props: ['type', 'text'], template: '<div :class="\'stub-note--\' + type">{{ text }}</div>' },
	NcTextField: { props: ['modelValue'], emits: ['update:modelValue'], template: '<input class="stub-field" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">' },
	NcTextArea: { props: ['modelValue'], emits: ['update:modelValue'], template: '<textarea class="stub-area" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
	NcCheckboxRadioSwitch: { props: ['modelValue'], emits: ['update:modelValue'], template: '<button class="stub-switch" :data-on="modelValue" @click="$emit(\'update:modelValue\', !modelValue)"><slot /></button>' },
	NcDialog: { props: ['open'], template: '<div v-if="open" class="stub-dialog"><slot /><slot name="actions" /></div>' },
}

describe('AiAccessSettings', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		api.fetchAiAccess.mockResolvedValue(stand)
	})

	/** Die gemountete Komponente nach dem Laden. */
	async function mounted() {
		const wrapper = mount(AiAccessSettings, { global: { stubs } })
		await flushPromises()

		return wrapper
	}

	it('der MCP-Schalter bleibt bei 402 aus', async () => {
		api.fetchAiAccess.mockResolvedValue({ ...stand, enabled: false })
		api.saveAiAccessChanges.mockRejectedValue({ status: 402, message: 'WerkPlus', data: { werkplusLimit: true } })
		const wrapper = await mounted()

		await wrapper.findAll('.stub-switch')[1]!.trigger('click')
		await flushPromises()

		expect(api.saveAiAccessChanges).toHaveBeenCalledWith({ enabled: true })
		expect(toast.showFailure).toHaveBeenCalledWith(expect.objectContaining({ status: 402 }), expect.any(String))
		expect(wrapper.findAll('.stub-switch')[1]!.attributes('data-on')).toBe('false')
	})

	it('speichert die Client-IDs getrimmt und ohne Leerzeilen', async () => {
		api.saveAiAccessChanges.mockResolvedValue({ ...stand, allowedClients: ['a', 'b'] })
		const wrapper = await mounted()

		await wrapper.find('.stub-area').setValue('  a \n\n b\n')
		const speichern = wrapper.findAll('button').filter((b) => b.text() === 'Speichern')
		await speichern[1]!.trigger('click')
		await flushPromises()

		expect(api.saveAiAccessChanges).toHaveBeenCalledWith({ allowedClients: ['a', 'b'] })
	})

	it('zeigt den 400-Fehler der Gültigkeit', async () => {
		api.saveAiAccessChanges.mockRejectedValue({ status: 400, message: 'Die Gültigkeit muss zwischen 1 und 365 Tagen liegen.' })
		const wrapper = await mounted()

		await wrapper.findAll('.stub-field')[1]!.setValue('999')
		await wrapper.findAll('button').filter((b) => b.text() === 'Speichern')[0]!.trigger('click')
		await flushPromises()

		expect(api.saveAiAccessChanges).toHaveBeenCalledWith({ keyDays: 999 })
		expect(wrapper.find('.stub-note--error').text()).toContain('zwischen 1 und 365')
	})

	it('sperrt erst nach Bestätigung und übernimmt die Antwort', async () => {
		api.blockAiAccess.mockResolvedValue({ ...stand, accesses: [{ ...zugang, blockedAt: 1700000200 }] })
		const wrapper = await mounted()
		expect(wrapper.text()).toContain('Schlüssel „Laptop“')

		await wrapper.findAll('button').filter((b) => b.text() === 'Person sperren')[0]!.trigger('click')
		expect(api.blockAiAccess).not.toHaveBeenCalled()
		expect(wrapper.find('.stub-dialog').text()).toContain('Alle KI-Zugänge von')
		expect(wrapper.find('.stub-dialog').text()).toContain('für jeden Schlüssel und jedes verbundene Werkzeug')

		await wrapper.find('.stub-dialog').findAll('button').filter((b) => b.text() === 'Person sperren')[0]!.trigger('click')
		await flushPromises()

		expect(api.blockAiAccess).toHaveBeenCalledWith(3)
		expect(wrapper.text()).toContain('Gesperrt')
		expect(wrapper.text()).toContain('Person entsperren')
	})

	it('entsperrt einen gesperrten Zugang ohne Rückfrage', async () => {
		const gesperrt = { ...zugang, blockedAt: 1700000200 }
		api.fetchAiAccess.mockResolvedValue({ ...stand, accesses: [gesperrt] })
		api.unblockAiAccess.mockResolvedValue({ ...stand, accesses: [zugang] })
		const wrapper = await mounted()

		await wrapper.findAll('button').filter((b) => b.text() === 'Person entsperren')[0]!.trigger('click')
		await flushPromises()

		expect(api.unblockAiAccess).toHaveBeenCalledWith(3)
		expect(api.blockAiAccess).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('Aktiv')
	})

	it('erklärt unter der Tabelle, dass die Sperre für die ganze Person gilt', async () => {
		expect((await mounted()).text()).toContain('Eine Sperre gilt für die ganze Person: für alle ihre Schlüssel und verbundenen Werkzeuge, auch für später angelegte.')
	})

	it('zeigt den Leerzustand', async () => {
		api.fetchAiAccess.mockResolvedValue({ ...stand, accesses: [] })

		expect((await mounted()).text()).toContain('Noch keine Verbindungen.')
	})

	it('verlinkt die oidc-Einstellungen nur, wenn die App installiert ist', async () => {
		expect((await mounted()).html()).toContain('/index.php/settings/admin/oidc_provider')

		api.fetchAiAccess.mockResolvedValue({ ...stand, oidcAvailable: false })
		const ohne = await mounted()
		expect(ohne.html()).not.toContain('oidc_provider')
		expect(ohne.html()).toContain('/index.php/settings/apps/security/oidc')
	})
})
