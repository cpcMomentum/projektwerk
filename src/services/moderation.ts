/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { apiDelete, apiGet, apiPost, apiPut } from '@/services/api'
import { confirmPassword } from '@/services/passwordConfirmation'

export type ReportAction = 'remove' | 'dismiss' | 'done'

export interface ReportPerson {
	userId: string
	displayName: string
}

export interface Report {
	id: number
	type: 'ticket' | 'comment' | 'attachment' | 'user'
	reason: string
	note: string | null
	state: 'open' | 'removed' | 'dismissed' | 'done'
	createdAt: string
	handledAt: string | null
	handledBy: ReportPerson | null
	reporter: ReportPerson | null
	person: ReportPerson | null
	/** null, wenn der Vorgang weg ist oder die Administration ihn nicht sehen darf. */
	ticket: { id: number, number: number, title: string } | null
	content: string | null
}

export interface Moderation {
	reports: Report[]
	blockedWords: string[]
}

export interface BlockedPerson extends ReportPerson {
	createdAt: string | null
}

/**
 * Die Meldungen eines Projekts, offene zuerst (nur Projektverwaltung).
 *
 * @param boardId Ein Board des Projekts.
 */
export function fetchReports(boardId: number): Promise<Report[]> {
	return apiGet<Report[]>(`/boards/${boardId}/reports`)
}

/**
 * @param boardId Ein Board des Projekts.
 * @param reportId Kennung der Meldung.
 * @param action Was mit dem Gemeldeten geschieht.
 */
export function resolveReport(boardId: number, reportId: number, action: ReportAction): Promise<Report> {
	return apiPost<Report>(`/boards/${boardId}/reports/${reportId}/resolve`, { action })
}

/** Meldungen, die keine Projektverwaltung sehen darf, und die Wortsperre (nur Administration). */
export function fetchModeration(): Promise<Moderation> {
	return apiGet<Moderation>('/admin/moderation')
}

/**
 * @param reportId Kennung der Meldung.
 * @param action Was mit dem Gemeldeten geschieht.
 */
export async function resolveAdminReport(reportId: number, action: ReportAction): Promise<Report> {
	await confirmPassword()

	return apiPost<Report>(`/admin/moderation/reports/${reportId}/resolve`, { action })
}

/**
 * @param words Die gesperrten Wörter.
 */
export async function saveBlockedWords(words: string[]): Promise<string[]> {
	return (await apiPut<{ blockedWords: string[] }>('/admin/moderation/blocked-words', { words })).blockedWords
}

/** Wen ich für mich ausgeblendet habe. */
export function fetchBlocks(): Promise<BlockedPerson[]> {
	return apiGet<BlockedPerson[]>('/blocks')
}

/**
 * @param userId Kennung der Person.
 */
export function unblock(userId: string): Promise<BlockedPerson[]> {
	return apiDelete<BlockedPerson[]>('/blocks', { userId })
}
