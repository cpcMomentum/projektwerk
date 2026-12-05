/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import CreateBoardWizard from '@/components/CreateBoardWizard.vue'
import { addMember } from '@/services/settings'
import { showFailure } from '@/services/toast'

vi.mock(import('@nextcloud/l10n'), async (importOriginal) => ({
	...(await importOriginal()),
	t: (_app: string, text: string) => text,
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url: string) => url }))
vi.mock('@/services/boards', () => ({ fetchBoard: vi.fn() }))
vi.mock('@/services/ownCompany', () => ({ ownCompany: { value: 'Eigene GmbH' } }))
vi.mock('@/services/settings', () => ({ addMember: vi.fn(), updateBoard: vi.fn() }))
vi.mock('@/services/toast', () => ({ showFailure: vi.fn() }))

const clear = vi.fn()
const pickerStub = { name: 'MemberPicker', props: ['boardId', 'busy', 'readOnly'], emits: ['add'], methods: { clear, cancelSearch: vi.fn() }, template: '<div />' }
const dialogStub = { name: 'NcDialog', template: '<div><slot /><slot name="actions" /></div>' }

/** Den Assistenten im Mitglieder-Schritt eines schon angelegten Projekts öffnen. */
async function mountMembersStep() {
	const wrapper = shallowMount(CreateBoardWizard, {
		props: { open: true },
		global: { stubs: { NcDialog: dialogStub, MemberPicker: pickerStub } },
	})
	await wrapper.setData({ step: 2, boardId: 9, customer: 'Kunde AG', orgInternal: 'Eigene GmbH' })
	return wrapper
}

describe('CreateBoardWizard: Mitglied hinzufügen', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.clearAllMocks()
	})

	it('setzt bei der Kundenseite den Kunden als Firma, listet die Person und leert die Suche', async () => {
		vi.mocked(addMember).mockResolvedValue({ userId: 'carla', role: 'external', resolvedName: '' } as never)
		const wrapper = await mountMembersStep()

		wrapper.findComponent({ name: 'MemberPicker' }).vm.$emit('add', { userId: 'carla', displayName: 'Carla Müller', role: 'external' })
		await flushPromises()

		expect(addMember).toHaveBeenCalledWith(9, { userId: 'carla', role: 'external', company: 'Kunde AG' })
		expect(wrapper.find('.pw-wizard__added').text()).toContain('Carla Müller')
		expect(clear).toHaveBeenCalledTimes(1)
	})

	it('setzt bei interner Rolle die eigene Firma', async () => {
		vi.mocked(addMember).mockResolvedValue({ userId: 'bert', role: 'internal', resolvedName: '' } as never)
		const wrapper = await mountMembersStep()

		wrapper.findComponent({ name: 'MemberPicker' }).vm.$emit('add', { userId: 'bert', displayName: 'Bert', role: 'internal' })
		await flushPromises()

		expect(addMember).toHaveBeenCalledWith(9, { userId: 'bert', role: 'internal', company: 'Eigene GmbH' })
	})

	it('meldet einen Fehler und lässt die Auswahl stehen', async () => {
		vi.mocked(addMember).mockRejectedValue(new Error('Netz'))
		const wrapper = await mountMembersStep()

		wrapper.findComponent({ name: 'MemberPicker' }).vm.$emit('add', { userId: 'carla', displayName: 'Carla', role: 'external' })
		await flushPromises()

		expect(showFailure).toHaveBeenCalledTimes(1)
		expect(clear).not.toHaveBeenCalled()
		expect(wrapper.find('.pw-wizard__added').exists()).toBe(false)
	})

	it('nimmt kein zweites Hinzufügen an, solange das erste läuft', async () => {
		vi.mocked(addMember).mockReturnValue(new Promise(() => {}) as never)
		const wrapper = await mountMembersStep()
		const picker = wrapper.findComponent({ name: 'MemberPicker' })

		picker.vm.$emit('add', { userId: 'carla', displayName: 'Carla', role: 'external' })
		picker.vm.$emit('add', { userId: 'carla', displayName: 'Carla', role: 'external' })
		await flushPromises()

		expect(addMember).toHaveBeenCalledTimes(1)
		expect(picker.props('busy')).toBe(true)
	})
})
