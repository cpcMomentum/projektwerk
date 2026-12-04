/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { apiDelete, apiGet, apiPost } from './api.ts'
import { createMcpKey, fetchMcpKeys, revokeMcpKey } from './mcpKeys.ts'
import { confirmPassword } from './passwordConfirmation.ts'

vi.mock('./api.ts', () => ({ apiGet: vi.fn(), apiPost: vi.fn(), apiDelete: vi.fn() }))
vi.mock('./passwordConfirmation.ts', () => ({ confirmPassword: vi.fn() }))

const key = { id: 7, name: 'Laptop', readOnly: true, createdAt: 1, expiresAt: 2, expired: false, lastUsedAt: null }

describe('MCP-Schlüssel', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('lädt die Liste von /mcp/keys', async () => {
		const stand = { enabled: true, licensed: true, url: 'https://x/mcp', keyDays: 90, keys: [key] }
		vi.mocked(apiGet).mockResolvedValue(stand)

		await expect(fetchMcpKeys()).resolves.toEqual(stand)
		expect(apiGet).toHaveBeenCalledWith('/mcp/keys')
	})

	it('erzeugt erst nach der Passwortbestätigung', async () => {
		let bestaetigen = (): void => {}
		vi.mocked(confirmPassword).mockReturnValue(new Promise<void>((resolve) => {
			bestaetigen = resolve
		}))
		vi.mocked(apiPost).mockResolvedValue({ token: 'geheim', key })

		const laeuft = createMcpKey('Laptop', true)
		await Promise.resolve()
		expect(apiPost).not.toHaveBeenCalled()

		bestaetigen()
		await laeuft
		expect(apiPost).toHaveBeenCalledWith('/mcp/keys', { name: 'Laptop', readOnly: true })
	})

	it('schickt nichts, wenn die Bestätigung abgebrochen wird', async () => {
		vi.mocked(confirmPassword).mockRejectedValue(new Error('abgebrochen'))

		await expect(createMcpKey('Laptop', false)).rejects.toThrow('abgebrochen')
		expect(apiPost).not.toHaveBeenCalled()
	})

	it('gibt den Schlüssel zurück und merkt ihn sich nicht', async () => {
		vi.mocked(confirmPassword).mockResolvedValue()
		vi.mocked(apiPost).mockResolvedValueOnce({ token: 'geheim', key })

		await expect(createMcpKey('Laptop', true)).resolves.toEqual({ token: 'geheim', key })

		// Ein zweiter Lesevorgang liefert den Klartext nicht mehr.
		vi.mocked(apiGet).mockResolvedValue({ enabled: true, licensed: true, url: '', keyDays: 90, keys: [key] })
		expect(JSON.stringify(await fetchMcpKeys())).not.toContain('geheim')
	})

	it('widerruft über DELETE', async () => {
		vi.mocked(apiDelete).mockResolvedValue(undefined)

		await revokeMcpKey(7)
		expect(apiDelete).toHaveBeenCalledWith('/mcp/keys/7')
	})
})
