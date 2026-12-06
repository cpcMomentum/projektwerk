/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'

const listenSpy = vi.hoisted(() => vi.fn())
vi.mock('@nextcloud/notify_push', () => ({ listen: listenSpy }))

describe('onBoardChanged', () => {
	it('meldet sich einmal an und verteilt nur gültige Boards an angemeldete Zuhörer', async () => {
		const { onBoardChanged, BOARD_CHANGED } = await import('@/services/livePush')
		const a = vi.fn()
		const b = vi.fn()
		const abmelden = onBoardChanged(a)
		onBoardChanged(b)

		expect(listenSpy).toHaveBeenCalledTimes(1)
		expect(listenSpy.mock.calls[0][0]).toBe(BOARD_CHANGED)
		const push = listenSpy.mock.calls[0][1]

		push(BOARD_CHANGED, { boardId: 5 })
		push(BOARD_CHANGED, { boardId: 'x' })
		push(BOARD_CHANGED, null)
		abmelden()
		push(BOARD_CHANGED, { boardId: 6 })

		expect(a.mock.calls).toEqual([[5]])
		expect(b.mock.calls).toEqual([[5], [6]])
	})
})
