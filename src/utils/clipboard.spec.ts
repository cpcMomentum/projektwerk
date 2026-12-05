/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { copyText } from '@/utils/clipboard'

const toast = vi.hoisted(() => ({ showFailure: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@/services/toast', () => toast)

describe('copyText', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('legt den Text ab und meldet den Erfolg', async () => {
		const writeText = vi.fn().mockResolvedValue(undefined)
		vi.stubGlobal('navigator', { clipboard: { writeText } })

		await copyText('abc')

		expect(writeText).toHaveBeenCalledWith('abc')
		expect(toast.showSuccess).toHaveBeenCalledTimes(1)
		expect(toast.showFailure).not.toHaveBeenCalled()
	})

	it('meldet einen Fehler, wenn die Zwischenablage nicht erreichbar ist', async () => {
		const fehler = new Error('verweigert')
		vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn().mockRejectedValue(fehler) } })

		await copyText('abc')

		expect(toast.showFailure).toHaveBeenCalledWith(fehler, expect.any(String))
		expect(toast.showSuccess).not.toHaveBeenCalled()
	})
})
