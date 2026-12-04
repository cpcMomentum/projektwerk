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

const stand: McpKeyList = { enabled: true, licensed: true, url: 'https://nc.example/mcp', keyDays: 90, keys: [] }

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

	it('versteckt den Bereich für Gäste ohne Meldung', async () => {
		const ergebnis = await navKeys(Object.assign(new Error('Gast'), { status: 403 }))

		expect(ergebnis.keys).not.toContain('ki')
		expect(toast.showFailure).not.toHaveBeenCalled()
	})
})
