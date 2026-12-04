/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { blockAiAccess, fetchAiAccess, saveAiAccess, saveAiAccessChanges, unblockAiAccess } from './aiAccess.ts'
import { apiGet, apiPost, apiPut } from './api.ts'

vi.mock('./api.ts', () => ({ apiGet: vi.fn(), apiPost: vi.fn(), apiPut: vi.fn() }))

describe('KI-Zugriff', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('lädt den Stand', async () => {
		vi.mocked(apiGet).mockResolvedValue({ publicWrite: false })

		await fetchAiAccess()
		expect(apiGet).toHaveBeenCalledWith('/admin/ai-access')
	})

	it('schickt Änderungen als JSON mit Zahlen und Listen', async () => {
		await saveAiAccessChanges({ enabled: true, allowedClients: ['a', 'b'], keyDays: 30 })

		expect(apiPut).toHaveBeenCalledWith('/admin/ai-access', { enabled: true, allowedClients: ['a', 'b'], keyDays: 30 })
	})

	it('der alte Schalter schickt nur publicWrite', async () => {
		await saveAiAccess(true)

		expect(apiPut).toHaveBeenCalledWith('/admin/ai-access', { publicWrite: true })
	})

	it('sperrt und entsperrt einen Zugang', async () => {
		await blockAiAccess(4)
		await unblockAiAccess(4)

		expect(apiPost).toHaveBeenNthCalledWith(1, '/admin/ai-access/accesses/4/block', {})
		expect(apiPost).toHaveBeenNthCalledWith(2, '/admin/ai-access/accesses/4/unblock', {})
	})
})
