/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as L10n from '@nextcloud/l10n'
import type { McpKeyList } from '@/services/mcpKeys'

import { flushPromises, shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import MySettingsView from '@/views/MySettingsView.vue'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof L10n>()),
	t: (_app: string, text: string) => text,
}))

const api = vi.hoisted(() => ({ fetchMcpKeys: vi.fn() }))
vi.mock('@/services/mcpKeys', () => api)
vi.mock('@/services/boards', () => ({ fetchBoards: () => Promise.resolve([]) }))
vi.mock('@/services/github', () => ({ fetchGithubTokenStatus: () => Promise.resolve({ present: false }), setGithubToken: vi.fn(), clearGithubToken: vi.fn() }))
vi.mock('@/services/notifyPrefs', () => ({ fetchNotifyPrefs: () => Promise.resolve({ global: {}, boards: {} }), setNotifyPref: vi.fn(), clearNotifyOverrides: vi.fn() }))
vi.mock('@/services/privateFolder', () => ({ fetchPrivateFolder: () => Promise.resolve({ path: '' }), setPrivateFolder: vi.fn() }))
const toast = vi.hoisted(() => ({ showFailure: vi.fn() }))
vi.mock('@/services/toast', () => toast)

const stand: McpKeyList = { enabled: true, licensed: true, url: 'https://nc.example/mcp', keyDays: 90, keys: [], allowed: true }

/** Die Einträge der Navigation, wie das Bauteil sie bekommt. */
async function navKeys(list: McpKeyList | Error): Promise<{ keys: string[], card: boolean }> {
	if (list instanceof Error) {
		api.fetchMcpKeys.mockRejectedValue(list)
	} else {
		api.fetchMcpKeys.mockResolvedValue(list)
	}
	const wrapper = shallowMount(MySettingsView)
	await flushPromises()
	const groups = wrapper.findComponent({ name: 'PwSettingsNav' }).props('groups') as Array<{ items: Array<{ key: string }> }>

	return { keys: groups.flatMap((g) => g.items.map((i) => i.key)), card: wrapper.findComponent({ name: 'McpKeysSettings' }).exists() }
}

describe('MySettingsView: KI-Werkzeuge', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('zeigt den Bereich, wenn eingeschaltet und lizenziert', async () => {
		expect(await navKeys(stand)).toEqual({ keys: expect.arrayContaining(['ki']), card: true })
	})

	it.each([
		['ausgeschaltet', { ...stand, enabled: false }],
		['ohne Lizenz', { ...stand, licensed: false }],
	])('versteckt den Bereich %s', async (_name, list) => {
		const ergebnis = await navKeys(list)

		expect(ergebnis.keys).not.toContain('ki')
		expect(ergebnis.card).toBe(false)
	})

	it('versteckt den Bereich ohne Sitzung ohne Meldung', async () => {
		const ergebnis = await navKeys(Object.assign(new Error('Keine Sitzung'), { status: 403 }))

		expect(ergebnis.keys).not.toContain('ki')
		expect(toast.showFailure).not.toHaveBeenCalled()
	})

	it('versteckt den Bereich für Gäste ohne Schlüssel, auch wenn ausgeschaltet oder ohne Lizenz', async () => {
		const ergebnis = await navKeys({ ...stand, allowed: false, enabled: false, licensed: false })

		expect(ergebnis).toEqual({ keys: expect.not.arrayContaining(['ki']), card: false })
	})

	it('zeigt den Bereich für Gäste, solange sie Schlüssel haben', async () => {
		const key = { id: 7, name: 'Laptop', readOnly: false, createdAt: 1, expiresAt: 2, expired: false, lastUsedAt: null }

		expect(await navKeys({ ...stand, allowed: false, enabled: false, licensed: false, keys: [key] })).toEqual({ keys: expect.arrayContaining(['ki']), card: true })
	})

	describe('nach dem Widerruf des letzten Schlüssels', () => {
		const key = { id: 7, name: 'Laptop', readOnly: false, createdAt: 1, expiresAt: 2, expired: false, lastUsedAt: null }

		/** Öffnet den KI-Bereich, lässt die Komponente die leere Liste melden und liefert Navigation und aktiven Bereich. */
		async function nachWiderruf(list: McpKeyList) {
			api.fetchMcpKeys.mockResolvedValue(list)
			const wrapper = shallowMount(MySettingsView)
			await flushPromises()
			const nav = () => wrapper.findComponent({ name: 'PwSettingsNav' })
			await nav().vm.$emit('update:modelValue', 'ki')
			expect(nav().props('modelValue')).toBe('ki')

			await wrapper.findComponent({ name: 'McpKeysSettings' }).vm.$emit('changed', { ...list, keys: [] })
			await flushPromises()
			const groups = nav().props('groups') as Array<{ items: Array<{ key: string }> }>

			return { keys: groups.flatMap((g) => g.items.map((i) => i.key)), active: nav().props('modelValue') as string, card: wrapper.findComponent({ name: 'McpKeysSettings' }).exists() }
		}

		it('entfernt für Gäste den Menüpunkt und wechselt auf den ersten Bereich', async () => {
			const ergebnis = await nachWiderruf({ ...stand, allowed: false, keys: [key] })

			expect(ergebnis.keys).not.toContain('ki')
			expect(ergebnis.active).toBe('benachrichtigungen')
			expect(ergebnis.card).toBe(false)
		})

		it('lässt den Bereich für normale Nutzer stehen', async () => {
			const ergebnis = await nachWiderruf({ ...stand, keys: [key] })

			expect(ergebnis.keys).toContain('ki')
			expect(ergebnis.active).toBe('ki')
			expect(ergebnis.card).toBe(true)
		})
	})
})
