/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Das Suchfeld im Board-Kopf (#373) — der Teil, der in der Ansicht lebt.
 *
 * Die Filterregel prüft `boardStore.spec`. Hier geht es um das Feld und den
 * Store, die nie auseinanderlaufen dürfen: Ein leeres Feld über gefilterten
 * Karten ließe Vorgänge ohne sichtbaren Grund verschwinden.
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import BoardView from '@/views/BoardView.vue'
import { useBoardStore } from '@/stores/boardStore'
import { useOutboxStore } from '@/stores/outboxStore'

vi.mock(import('@nextcloud/l10n'), async (importOriginal) => ({
	...(await importOriginal()),
	t: (_app: string, text: string) => text,
	n: (_app: string, _s: string, p: string) => p,
}))
vi.mock('@/services/boards', () => ({
	fetchBoards: () => Promise.resolve([]),
	fetchBoard: (id: number) => Promise.resolve({ board: { id }, members: [], columns: [], viewer: null }),
}))
vi.mock('@/services/tickets', () => ({
	fetchTickets: () => Promise.resolve({ tickets: [], counts: {}, waiting: {}, changed: {} }),
	fetchTicket: () => Promise.reject(new Error('nicht gebraucht')),
	moveTicket: () => Promise.resolve(),
	markTicketRead: () => Promise.resolve(),
}))
const pushHandlers = vi.hoisted(() => new Set<(boardId: number) => void>())
vi.mock('@/services/livePush', () => ({
	onBoardChanged: (h: (boardId: number) => void) => {
		pushHandlers.add(h)
		return () => pushHandlers.delete(h)
	},
}))
vi.mock('@/services/toast', () => ({ showError: () => {}, showFailure: () => {}, showUndo: () => {} }))
vi.mock('@/components/TicketDetail.vue', () => ({ default: { name: 'TicketDetail', template: '<div />' } }))
vi.mock('@/components/CreateTicketDialog.vue', () => ({ default: { name: 'CreateTicketDialog', template: '<div />' } }))
vi.mock('@/components/board/BoardDragLayer.vue', () => ({ default: { name: 'BoardDragLayer', template: '<div />' } }))

const route = reactive({ name: 'board', params: { boardId: '5' }, query: {} as Record<string, string> })

const mounted: Array<{ unmount: () => void }> = []

afterEach(() => {
	mounted.splice(0).forEach((w) => w.unmount())
})

async function mountView() {
	const wrapper = shallowMount(BoardView, {
		global: { mocks: { $route: route, $router: { push: vi.fn() } } },
	})
	mounted.push(wrapper)
	await flushPromises()
	return wrapper
}

const field = (wrapper: Awaited<ReturnType<typeof mountView>>) => wrapper.findComponent({ name: 'NcTextField' })

describe('Suchfeld im Board (#373)', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		route.name = 'board'
		route.params.boardId = '5'
		vi.useFakeTimers()
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('gibt den Suchtext entprellt an den Store', async () => {
		const wrapper = await mountView()
		const store = useBoardStore()

		field(wrapper).vm.$emit('update:modelValue', 'l')
		vi.advanceTimersByTime(150)
		field(wrapper).vm.$emit('update:modelValue', 'logo')
		vi.advanceTimersByTime(199)
		expect(store.search).toBe('')

		vi.advanceTimersByTime(1)
		expect(store.search).toBe('logo')
	})

	it('leert Feld und Store sofort mit Esc', async () => {
		const wrapper = await mountView()
		const store = useBoardStore()
		field(wrapper).vm.$emit('update:modelValue', 'logo')
		vi.advanceTimersByTime(200)

		await field(wrapper).trigger('keydown', { key: 'Escape' })

		expect(store.search).toBe('')
		expect((wrapper.vm as unknown as { searchInput: string }).searchInput).toBe('')
	})

	it('lässt einen schwebenden Suchtext nach dem Board-Wechsel nicht nachlaufen', async () => {
		const wrapper = await mountView()
		const store = useBoardStore()

		field(wrapper).vm.$emit('update:modelValue', 'logo')
		route.params.boardId = '6'
		await flushPromises()
		vi.advanceTimersByTime(500)

		expect(store.search).toBe('')
		wrapper.unmount()
	})

	it('startet nach dem Zurückkommen auf dasselbe Board ohne alte Suche', async () => {
		// Board 5 offen, „logo" gesucht, dann in die Einstellungen: Die Ansicht
		// wird abgebaut, der Store behält die Suche, `open(5)` leert sie nicht.
		const first = await mountView()
		const store = useBoardStore()
		field(first).vm.$emit('update:modelValue', 'logo')
		vi.advanceTimersByTime(200)
		first.unmount()
		expect(store.search).toBe('logo')

		const again = await mountView()

		expect(store.search).toBe('')
		expect((again.vm as unknown as { searchInput: string }).searchInput).toBe('')
	})

	it('räumt den Timer beim Verlassen der Ansicht weg', async () => {
		const wrapper = await mountView()
		const store = useBoardStore()

		field(wrapper).vm.$emit('update:modelValue', 'logo')
		wrapper.unmount()
		vi.advanceTimersByTime(500)

		expect(store.search).toBe('')
	})
})

describe('Board löschen', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		route.name = 'board'
		route.params.boardId = '5'
	})

	async function mountWith(boards: number, deletable: boolean, isManager = true) {
		const push = vi.fn()
		const wrapper = shallowMount(BoardView, {
			global: {
				mocks: { $route: route, $router: { push } },
				stubs: {
					NcActions: { template: '<div><slot /></div>' },
					NcDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				},
			},
		})
		mounted.push(wrapper)
		await flushPromises()
		const store = useBoardStore()
		store.board = { id: 5, projectId: 1, title: 'Versehen' } as never
		store.siblings = Array.from({ length: boards }, (_, i) => ({ id: 5 + i, title: 'B' + i, archived: false }))
		store.viewer = { isManager, isBoardCreator: false } as never
		store.deletable = deletable
		await flushPromises()
		return { wrapper, store, push }
	}

	const deleteItem = (wrapper: Awaited<ReturnType<typeof mountWith>>['wrapper']) => wrapper.findComponent({ name: 'NcActionButton' })

	it('zeigt kein Menü bei nur einem Board', async () => {
		const { wrapper } = await mountWith(1, true)
		expect(deleteItem(wrapper).exists()).toBe(false)
	})

	it('zeigt kein Menü ohne Einrichte-Recht', async () => {
		const { wrapper } = await mountWith(2, true, false)
		expect(deleteItem(wrapper).exists()).toBe(false)
	})

	it('graut den Eintrag aus, solange das Board nicht löschbar ist', async () => {
		const { wrapper } = await mountWith(2, false)
		expect(deleteItem(wrapper).props('disabled')).toBe(true)
	})

	it('löscht nach der Rückfrage und wechselt auf das verbleibende Board', async () => {
		const { wrapper, store, push } = await mountWith(2, true)
		expect(deleteItem(wrapper).props('disabled')).toBe(false)
		const spy = vi.spyOn(store, 'deleteCurrentBoard').mockResolvedValue(6)

		deleteItem(wrapper).vm.$emit('click')
		await flushPromises()
		const confirm = wrapper.findAllComponents({ name: 'NcButton' }).find((b) => b.props('variant') === 'error')
		expect(confirm).toBeDefined()
		confirm!.vm.$emit('click')
		await flushPromises()

		expect(spy).toHaveBeenCalledOnce()
		expect(push).toHaveBeenCalledWith({ name: 'board', params: { boardId: '6' } })
	})

	it('schließt die Rückfrage bei Ablehnung und lädt das Board neu', async () => {
		const { wrapper, store, push } = await mountWith(2, true)
		vi.spyOn(store, 'deleteCurrentBoard').mockRejectedValue(new Error('Dieses Board kann nicht gelöscht werden.'))
		const open = vi.spyOn(store, 'open').mockResolvedValue()

		deleteItem(wrapper).vm.$emit('click')
		await flushPromises()
		wrapper.findAllComponents({ name: 'NcButton' }).find((b) => b.props('variant') === 'error')!.vm.$emit('click')
		await flushPromises()

		expect(open).toHaveBeenCalledWith(5)
		expect(push).not.toHaveBeenCalled()
		expect(wrapper.findAllComponents({ name: 'NcButton' }).some((b) => b.props('variant') === 'error')).toBe(false)
	})
})

describe('Board | Übersicht (#388)', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		route.name = 'board'
		route.params.boardId = '5'
	})

	async function mountWithPush() {
		const push = vi.fn()
		const wrapper = shallowMount(BoardView, {
			global: { mocks: { $route: route, $router: { push } } },
		})
		mounted.push(wrapper)
		await flushPromises()
		return { wrapper, push }
	}

	const knoepfe = (wrapper: Awaited<ReturnType<typeof mountWithPush>>['wrapper']) => wrapper.findAll('.pw-ansicht .pw-umschalter__knopf')

	it('zeigt den Umschalter auch ohne Board-Reiter, das Board ist aktiv', async () => {
		const { wrapper } = await mountWithPush()

		expect(wrapper.findComponent({ name: 'NcRadioGroup' }).exists()).toBe(false)
		expect(knoepfe(wrapper).map((k) => k.attributes('aria-pressed'))).toEqual(['true', 'false'])
		expect(wrapper.findComponent({ name: 'ProjectOverview' }).exists()).toBe(false)
	})

	it('wechselt per Adresse in die Übersicht und leert dabei die Suche', async () => {
		const { wrapper, push } = await mountWithPush()
		const store = useBoardStore()
		store.search = 'logo'

		await knoepfe(wrapper)[1].trigger('click')

		expect(push).toHaveBeenCalledWith({ name: 'board-overview', params: { boardId: '5' } })
		expect(store.search).toBe('')
	})

	it('zeigt in der Übersicht deren Inhalt ohne Suche und lädt das Board nicht neu', async () => {
		const { wrapper } = await mountWithPush()
		const open = vi.spyOn(useBoardStore(), 'open')

		route.name = 'board-overview'
		await flushPromises()

		expect(wrapper.findComponent({ name: 'ProjectOverview' }).exists()).toBe(true)
		expect(field(wrapper as never).exists()).toBe(false)
		expect(knoepfe(wrapper).map((k) => k.attributes('aria-pressed'))).toEqual(['false', 'true'])
		expect(open).not.toHaveBeenCalled()
	})

	it('zeigt in der Übersicht keinen Suchhinweis, auch wenn noch ein Suchbegriff steht', async () => {
		const { wrapper } = await mountWithPush()
		useBoardStore().search = 'zzz'
		await flushPromises()
		expect(wrapper.find('.pw-search-empty').exists()).toBe(true)

		route.name = 'board-overview'
		await flushPromises()

		expect(wrapper.find('.pw-search-empty').exists()).toBe(false)
	})

	it('behält die Übersicht beim Wechsel auf ein anderes Board', async () => {
		route.name = 'board-overview'
		const { wrapper, push } = await mountWithPush()

		;(wrapper.vm as unknown as { switchBoard: (id: number) => void }).switchBoard(6)

		expect(push).toHaveBeenCalledWith({ name: 'board-overview', params: { boardId: '6' } })
	})
})

describe('Live-Aktualisierung', () => {
	let sichtbar: DocumentVisibilityState = 'visible'

	beforeEach(() => {
		setActivePinia(createPinia())
		route.name = 'board'
		route.params.boardId = '5'
		sichtbar = 'visible'
		Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => sichtbar })
		vi.useFakeTimers()
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('lädt beim Zurückkommen ins Fenster genau einmal still nach', async () => {
		await mountView()
		const refresh = vi.spyOn(useBoardStore(), 'refresh').mockResolvedValue()

		window.dispatchEvent(new Event('focus'))
		document.dispatchEvent(new Event('visibilitychange'))
		vi.advanceTimersByTime(500)

		expect(refresh).toHaveBeenCalledTimes(1)
		expect(refresh).toHaveBeenCalledWith(5)
	})

	it('lädt alle 60 Sekunden nach, aber nur bei sichtbarem Tab', async () => {
		await mountView()
		const refresh = vi.spyOn(useBoardStore(), 'refresh').mockResolvedValue()

		vi.advanceTimersByTime(60_500)
		expect(refresh).toHaveBeenCalledTimes(1)

		sichtbar = 'hidden'
		document.dispatchEvent(new Event('visibilitychange'))
		vi.advanceTimersByTime(120_500)
		expect(refresh).toHaveBeenCalledTimes(1)
	})

	it('lädt nach, wenn der Tab wieder sichtbar wird', async () => {
		await mountView()
		const refresh = vi.spyOn(useBoardStore(), 'refresh').mockResolvedValue()
		sichtbar = 'hidden'
		document.dispatchEvent(new Event('visibilitychange'))
		vi.advanceTimersByTime(500)
		expect(refresh).not.toHaveBeenCalled()

		sichtbar = 'visible'
		document.dispatchEvent(new Event('visibilitychange'))
		vi.advanceTimersByTime(500)
		expect(refresh).toHaveBeenCalledWith(5)
	})

	it('zieht Änderungen aus einem anderen Tab still nach, ohne Ladeanzeige', async () => {
		let fremderTab: () => void = () => {}
		vi.spyOn(useOutboxStore(), 'onExternalChange').mockImplementation((listener) => {
			fremderTab = listener
			return () => {}
		})
		await mountView()
		const store = useBoardStore()
		const refresh = vi.spyOn(store, 'refresh').mockResolvedValue()
		const open = vi.spyOn(store, 'open')

		fremderTab()
		vi.advanceTimersByTime(500)

		expect(refresh).toHaveBeenCalledWith(5)
		expect(open).not.toHaveBeenCalled()
	})

	it('lädt nach einem Push-Hinweis für dieses Board nach, nicht für andere', async () => {
		await mountView()
		const refresh = vi.spyOn(useBoardStore(), 'refresh').mockResolvedValue()

		pushHandlers.forEach((h) => h(6))
		vi.advanceTimersByTime(500)
		expect(refresh).not.toHaveBeenCalled()

		pushHandlers.forEach((h) => h(5))
		vi.advanceTimersByTime(500)
		expect(refresh).toHaveBeenCalledWith(5)
	})

	it('hört nach dem Verlassen der Ansicht auf', async () => {
		await mountView()
		const refresh = vi.spyOn(useBoardStore(), 'refresh').mockResolvedValue()
		mounted.splice(0).forEach((w) => w.unmount())

		window.dispatchEvent(new Event('focus'))
		pushHandlers.forEach((h) => h(5))
		vi.advanceTimersByTime(61_000)

		expect(refresh).not.toHaveBeenCalled()
		expect(pushHandlers.size).toBe(0)
	})
})
