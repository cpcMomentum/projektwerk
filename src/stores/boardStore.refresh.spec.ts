/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TicketList } from '@/types/ticket'

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useBoardStore } from '@/stores/boardStore'

const fetchBoardSpy = vi.hoisted(() => vi.fn())
const fetchTicketsSpy = vi.hoisted(() => vi.fn())
const moveSpy = vi.hoisted(() => vi.fn(() => Promise.resolve()))
const showErrorSpy = vi.hoisted(() => vi.fn())
vi.mock('@/services/boards', () => ({ fetchBoards: () => Promise.resolve([]), fetchBoard: fetchBoardSpy }))
vi.mock('@/services/tickets', () => ({
	fetchTickets: fetchTicketsSpy,
	moveTicket: moveSpy,
	markTicketRead: () => Promise.resolve(),
}))
vi.mock('@/services/toast', () => ({ showError: showErrorSpy, showFailure: showErrorSpy }))

/**
 * @param id Kennung des Boards.
 * @param title Titel.
 */
function detail(id: number, title = 'Board') {
	return { board: { id, title }, members: [], columns: [{ id: 1, title: 'Offen' }], viewer: null }
}

/**
 * @param ids Kennungen der Vorgänge in Spalte 1.
 */
function list(ids: number[]): TicketList {
	return { tickets: ids.map((id) => ({ id, columnId: 1, version: 1 })), counts: {}, waiting: {} } as unknown as TicketList
}

/** Offene Versprechen abarbeiten lassen. */
async function flush() {
	for (let i = 0; i < 5; i++) {
		await Promise.resolve()
	}
}

/** Ein Versprechen, das der Test selbst auflöst. */
function deferred<T>() {
	let resolve!: (value: T) => void
	const promise = new Promise<T>((r) => {
		resolve = r
	})
	return { promise, resolve }
}

describe('refresh', () => {
	beforeEach(async () => {
		setActivePinia(createPinia())
		fetchBoardSpy.mockReset().mockImplementation((id: number) => Promise.resolve(detail(id)))
		fetchTicketsSpy.mockReset().mockResolvedValue(list([1]))
		showErrorSpy.mockReset()
		await useBoardStore().open(5)
	})

	it('übernimmt neue Vorgänge und Board-Daten ohne Ladeanzeige', async () => {
		const store = useBoardStore()
		fetchBoardSpy.mockResolvedValue(detail(5, 'Neu'))
		fetchTicketsSpy.mockResolvedValue(list([1, 2]))
		const loading: boolean[] = []
		store.$subscribe(() => loading.push(store.loading))

		await store.refresh(5)

		expect(loading).not.toContain(true)
		expect(store.board?.title).toBe('Neu')
		expect([...store.tickets.keys()]).toEqual([1, 2])
	})

	it('meldet Fehler nicht und lässt den Stand stehen', async () => {
		const store = useBoardStore()
		fetchTicketsSpy.mockRejectedValue(new Error('offline'))

		await store.refresh(5)

		expect(showErrorSpy).not.toHaveBeenCalled()
		expect(store.error).toBeNull()
		expect([...store.tickets.keys()]).toEqual([1])
	})

	it('lässt Suche und aufgeklappte Spalten unberührt', async () => {
		const store = useBoardStore()
		store.search = 'abc'
		store.expandedColumns = [1]

		await store.refresh(5)

		expect(store.search).toBe('abc')
		expect(store.expandedColumns).toEqual([1])
	})

	it('tut nichts für ein anderes als das offene Board', async () => {
		fetchBoardSpy.mockClear()
		await useBoardStore().refresh(9)
		expect(fetchBoardSpy).not.toHaveBeenCalled()
	})

	it('verwirft die Antwort, wenn inzwischen ein anderes Board offen ist', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise)
		const lauf = store.refresh(5)
		fetchTicketsSpy.mockResolvedValue(list([7]))
		await store.open(6)

		späte.resolve(list([1, 2, 3]))
		await lauf

		expect(store.board?.id).toBe(6)
		expect([...store.tickets.keys()]).toEqual([7])
	})

	it('lädt nicht, solange eine Karte gezogen wird', async () => {
		const store = useBoardStore()
		fetchTicketsSpy.mockClear()
		store.setDragging(true)

		await store.refresh(5)

		expect(fetchTicketsSpy).not.toHaveBeenCalled()
	})

	it('verwirft die Antwort, wenn während des Ladens ein Ziehen beginnt', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise)
		const lauf = store.refresh(5)
		store.setDragging(true)

		späte.resolve(list([1, 2]))
		await lauf

		expect([...store.tickets.keys()]).toEqual([1])
	})

	it('überschreibt kein Verschieben, das während des Ladens lief', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise)
		const lauf = store.refresh(5)
		fetchTicketsSpy.mockResolvedValue(list([1, 4]))
		await store.moveTicket(1, 1, null, null)

		späte.resolve(list([1, 2, 3]))
		await lauf

		expect([...store.tickets.keys()]).toEqual([1, 4])
	})

	it('startet keinen zweiten Lauf parallel, holt ihn aber danach genau einmal nach', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockClear().mockReturnValueOnce(späte.promise)
		const erster = store.refresh(5)
		await store.refresh(5)
		await store.refresh(5)
		expect(fetchTicketsSpy).toHaveBeenCalledTimes(1)

		späte.resolve(list([1]))
		await erster
		await flush()

		expect(fetchTicketsSpy).toHaveBeenCalledTimes(2)
	})

	it('bleibt nicht für immer gesperrt, wenn eine Anfrage nie antwortet', async () => {
		const store = useBoardStore()
		vi.useFakeTimers({ toFake: ['Date'] })
		try {
			fetchTicketsSpy.mockClear().mockReturnValueOnce(new Promise(() => {}))
			store.refresh(5)
			await store.refresh(5)
			expect(fetchTicketsSpy).toHaveBeenCalledTimes(1)

			vi.setSystemTime(Date.now() + 31_000)
			await store.refresh(5)
			expect(fetchTicketsSpy).toHaveBeenCalledTimes(2)
		} finally {
			vi.useRealTimers()
		}
	})

	it('überschreibt keinen lokal ersetzten Vorgang', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise).mockReturnValue(new Promise(() => {}))
		const lauf = store.refresh(5)
		store.replaceTicket({ ...store.tickets.get(1)!, title: 'lokal' })

		späte.resolve(list([1, 2]))
		await lauf

		expect(store.tickets.get(1)?.title).toBe('lokal')
		expect(store.tickets.has(2)).toBe(false)
	})

	it('überschreibt keinen lokal angelegten Vorgang', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise).mockReturnValue(new Promise(() => {}))
		const lauf = store.refresh(5)
		store.addTicket({ id: 9, columnId: 1, version: 1 } as never)

		späte.resolve(list([1]))
		await lauf

		expect(store.tickets.has(9)).toBe(true)
	})

	it('verwirft die Antwort, wenn inzwischen der Archiv-Schalter umgelegt wurde', async () => {
		const store = useBoardStore()
		const späte = deferred<TicketList>()
		const archiv = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise).mockReturnValueOnce(archiv.promise).mockReturnValue(new Promise(() => {}))
		const lauf = store.refresh(5)
		const umschalten = store.setShowArchived(true)

		späte.resolve(list([1, 2]))
		await lauf
		expect([...store.tickets.keys()]).toEqual([1])

		archiv.resolve(list([1, 3]))
		await umschalten
		expect([...store.tickets.keys()]).toEqual([1, 3])
	})

	it('lädt nicht, solange ein Verschieben unterwegs ist, und holt es danach nach', async () => {
		const store = useBoardStore()
		const verschieben = deferred<void>()
		moveSpy.mockReturnValueOnce(verschieben.promise)
		const zug = store.moveTicket(1, 1, null, null)
		fetchTicketsSpy.mockClear()

		await store.refresh(5)
		expect(fetchTicketsSpy).not.toHaveBeenCalled()

		verschieben.resolve()
		await zug
		await flush()
		expect(fetchTicketsSpy).toHaveBeenCalledTimes(2)
	})

	it('holt ein während des Ziehens abgewiesenes Nachladen nach dem Loslassen nach', async () => {
		const store = useBoardStore()
		fetchTicketsSpy.mockClear()
		store.setDragging(true)
		await store.refresh(5)
		expect(fetchTicketsSpy).not.toHaveBeenCalled()

		store.setDragging(false)
		await flush()
		expect(fetchTicketsSpy).toHaveBeenCalledTimes(1)
	})

	it('lädt nicht, während das Board regulär geladen wird', async () => {
		const store = useBoardStore()
		fetchTicketsSpy.mockClear()
		store.loading = true

		await store.refresh(5)

		expect(fetchTicketsSpy).not.toHaveBeenCalled()
	})

	it('bringt den Geändert-Punkt eines gerade geöffneten Vorgangs nicht zurück', async () => {
		const store = useBoardStore()
		store.changed = { 1: true }
		const späte = deferred<TicketList>()
		fetchTicketsSpy.mockReturnValueOnce(späte.promise).mockReturnValue(new Promise(() => {}))
		const lauf = store.refresh(5)
		await store.markRead(1)

		späte.resolve({ ...list([1]), changed: { 1: true } } as TicketList)
		await lauf

		expect(store.changed[1]).toBeUndefined()
	})
})
