/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { ViewerInfo } from '@/types/board'
import type { Comment } from '@/types/ticket'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const updateComment = vi.fn()

vi.mock('@/services/comments', () => ({
	updateComment: (...args: unknown[]) => updateComment(...args),
	deleteComment: vi.fn(),
}))
vi.mock('@/services/steps', () => ({
	fetchAssignable: vi.fn().mockResolvedValue([]),
}))
vi.mock('@/services/toast', () => ({
	showFailure: vi.fn(),
}))
vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, text: string) => text,
	n: (_app: string, one: string, many: string, count: number) => (count === 1 ? one : many).replace('%n', String(count)),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['ariaLabel'],
		emits: ['click'],
		template: '<button :aria-label="ariaLabel" v-bind="$attrs" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
	},
}))
vi.mock('@nextcloud/vue/components/NcAvatar', () => ({ default: { name: 'NcAvatar', template: '<span />' } }))
vi.mock('@nextcloud/vue/components/NcDateTime', () => ({ default: { name: 'NcDateTime', template: '<span />' } }))
vi.mock('@nextcloud/vue/components/NcRichText', () => ({
	default: { name: 'NcRichText', props: ['text'], template: '<div>{{ text }}</div>' },
}))
vi.mock('@nextcloud/vue/components/NcRichContenteditable', () => ({
	default: {
		name: 'NcRichContenteditable',
		props: ['modelValue'],
		template: '<div role="textbox" contenteditable="true" tabindex="0" />',
	},
}))

const viewer: ViewerInfo = { userId: 'anna', role: 'internal', isManager: false, isBoardCreator: false }

/**
 * @param id Kennung des Kommentars.
 * @param authorUserId Wer ihn geschrieben hat.
 */
function comment(id: number, authorUserId: string): Comment {
	return {
		id,
		ticketId: 7,
		authorUserId,
		body: `Text ${id}`,
		createdAt: '2026-12-01T10:00:00+00:00',
		updatedAt: '2026-12-01T10:00:00+00:00',
	}
}

let wrapper: VueWrapper | null = null

/**
 * @param comments Die angezeigten Kommentare.
 */
async function mountList(comments: Comment[]): Promise<VueWrapper> {
	const { default: CommentList } = await import('./CommentList.vue')
	wrapper = mount(CommentList, { props: { boardId: 1, ticketId: 7, comments, viewer }, attachTo: document.body })
	return wrapper
}

/**
 * @param selector CSS-Auswahl des erwarteten Fokusziels.
 */
function focusIsOn(selector: string): boolean {
	return document.activeElement instanceof HTMLElement && document.activeElement.matches(selector)
}

beforeEach(() => {
	setActivePinia(createPinia())
	updateComment.mockReset()
})

afterEach(() => {
	wrapper?.unmount()
	wrapper = null
	vi.useRealTimers()
})

describe('CommentList: Aktionen am Kommentar', () => {
	it('zeigt Ändern und Löschen als Symbole im Kopf des eigenen Kommentars', async () => {
		const w = await mountList([comment(1, 'anna')])
		const head = w.get('[data-comment-id="1"] .pw-comment__head')

		expect(head.find('button[aria-label="Kommentar ändern"]').exists()).toBe(true)
		expect(head.find('button[aria-label="Kommentar löschen"]').exists()).toBe(true)
		expect(w.find('[data-comment-id="1"] .pw-comment__body > .pw-comment__actions').exists()).toBe(false)
	})

	it('bietet am fremden Kommentar keine Aktionen an', async () => {
		const w = await mountList([comment(2, 'bernd')])

		expect(w.find('[data-comment-id="2"] button').exists()).toBe(false)
	})

	it('Löschen fragt erst nach, blendet die Symbole aus und setzt den Fokus auf Abbrechen', async () => {
		const w = await mountList([comment(1, 'anna')])

		await w.get('button[aria-label="Kommentar löschen"]').trigger('click')
		await flushPromises()

		expect(w.text()).toContain('endgültig entfernt')
		expect(w.find('button[aria-label="Kommentar löschen"]').exists()).toBe(false)
		expect(focusIsOn('.pw-comment__abbrechen')).toBe(true)
	})

	it('Abbrechen der Rückfrage bringt den Fokus zurück auf den Stift', async () => {
		const w = await mountList([comment(1, 'anna')])

		await w.get('button[aria-label="Kommentar löschen"]').trigger('click')
		await w.get('.pw-comment__abbrechen').trigger('click')
		await flushPromises()

		expect(focusIsOn('.pw-comment__aendern')).toBe(true)
	})

	it('Ändern öffnet das Eingabefeld mit Fokus darin und blendet die Symbole aus', async () => {
		const w = await mountList([comment(1, 'anna')])

		await w.get('button[aria-label="Kommentar ändern"]').trigger('click')
		await flushPromises()

		expect(w.find('.pw-comment__edit').exists()).toBe(true)
		expect(w.find('button[aria-label="Kommentar ändern"]').exists()).toBe(false)
		expect(focusIsOn('.pw-comment__edit [contenteditable]')).toBe(true)
	})

	it('nach dem Speichern steht der Fokus wieder auf dem Stift desselben Kommentars', async () => {
		updateComment.mockResolvedValue({})
		const w = await mountList([comment(1, 'anna')])

		await w.get('button[aria-label="Kommentar ändern"]').trigger('click')
		const speichern = w.findAll('.pw-comment__edit button').find((b) => b.text() === 'Speichern')
		await speichern!.trigger('click')
		await flushPromises()
		await w.setProps({ comments: [{ ...comment(1, 'anna'), body: 'neu' }] })
		await flushPromises()

		expect(updateComment).toHaveBeenCalledWith(1, 1, 'Text 1')
		expect(focusIsOn('[data-comment-id="1"] .pw-comment__aendern')).toBe(true)
	})
})

describe('CommentList: Knopfzeile des neuen Kommentars beim Klick daneben', () => {
	it('bleibt stehen, bis die Maus losgelassen ist, damit der Klick nicht verrutscht', async () => {
		vi.useFakeTimers()
		const w = await mountList([comment(1, 'anna')])
		const neu = w.get('.pw-comment-new')

		await neu.trigger('focusin')
		expect(neu.find('.pw-comment__actions').exists()).toBe(true)

		document.dispatchEvent(new Event('pointerdown'))
		await neu.trigger('focusout')
		expect(neu.find('.pw-comment__actions').exists()).toBe(true)

		document.dispatchEvent(new Event('pointerup'))
		await vi.runAllTimersAsync()
		expect(w.find('.pw-comment-new .pw-comment__actions').exists()).toBe(false)
	})

	it('bleibt offen, wenn der Fokus beim Loslassen wieder im Feld steht', async () => {
		vi.useFakeTimers()
		const w = await mountList([comment(1, 'anna')])
		const neu = w.get('.pw-comment-new')

		await neu.trigger('focusin')
		document.dispatchEvent(new Event('pointerdown'))
		await neu.trigger('focusout')
		;(neu.get('[contenteditable]').element as HTMLElement).focus()
		document.dispatchEvent(new Event('pointerup'))
		await vi.runAllTimersAsync()

		expect(w.find('.pw-comment-new .pw-comment__actions').exists()).toBe(true)
	})

	it('klappt nach einem abgebrochenen Zeiger ein', async () => {
		vi.useFakeTimers()
		const w = await mountList([comment(1, 'anna')])
		const neu = w.get('.pw-comment-new')

		await neu.trigger('focusin')
		document.dispatchEvent(new Event('pointerdown'))
		await neu.trigger('focusout')
		document.dispatchEvent(new Event('pointercancel'))
		await vi.runAllTimersAsync()

		expect(w.find('.pw-comment-new .pw-comment__actions').exists()).toBe(false)
	})

	it('verschwindet beim Verlassen per Tastatur sofort, auch nach verschlucktem Loslassen', async () => {
		const w = await mountList([comment(1, 'anna')])
		const neu = w.get('.pw-comment-new')

		document.dispatchEvent(new Event('pointerdown'))
		window.dispatchEvent(new Event('blur'))
		await neu.trigger('focusin')
		await neu.trigger('focusout')

		expect(neu.find('.pw-comment__actions').exists()).toBe(false)
	})

	it('entfernt seine Listener am Dokument beim Abbau', async () => {
		const remove = vi.spyOn(document, 'removeEventListener')
		const w = await mountList([comment(1, 'anna')])

		w.unmount()
		wrapper = null

		const typen = remove.mock.calls.map(([typ]) => typ)
		expect(typen).toEqual(expect.arrayContaining(['pointerdown', 'pointerup', 'pointercancel', 'contextmenu']))
		remove.mockRestore()
	})
})
