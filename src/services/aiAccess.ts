/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { apiGet, apiPost, apiPut } from '@/services/api'

/** Ein Zugang, über den ein KI-Werkzeug im Namen einer Person zugreift. */
export interface AiAccessEntry {
	id: number
	userId: string
	displayName: string
	credential: string
	/** Art des Zugangs, z. B. Schlüssel oder OAuth. */
	via: string
	keyName: string | null
	/** Unix-Sekunden. */
	firstSeen: number
	/** Unix-Sekunden. */
	lastUsed: number
	/** Unix-Sekunden, null wenn nicht gesperrt. */
	blockedAt: number | null
}

export interface AiAccess {
	publicWrite: boolean
	werkplus?: boolean
	enabled?: boolean
	url?: string
	allowedClients?: string[]
	keyDays?: number
	oidcAvailable?: boolean
	accesses?: AiAccessEntry[]
}

/** Was sich an den Einstellungen ändern lässt; fehlende Felder bleiben unberührt. */
export interface AiAccessChanges {
	publicWrite?: boolean
	enabled?: boolean
	allowedClients?: string[]
	keyDays?: number
}

/** Der Stand des KI-Zugriffs (nur Administration). */
export function fetchAiAccess(): Promise<AiAccess> {
	return apiGet<AiAccess>('/admin/ai-access')
}

/**
 * @param changes Die zu ändernden Einstellungen.
 */
export function saveAiAccessChanges(changes: AiAccessChanges): Promise<AiAccess> {
	return apiPut<AiAccess, AiAccessChanges>('/admin/ai-access', changes)
}

/**
 * Der Schalter für KI-Schreiben in kundensichtbare Vorgänge.
 *
 * @param publicWrite Ob die KI in kundensichtbare Vorgänge schreiben darf.
 */
export function saveAiAccess(publicWrite: boolean): Promise<AiAccess> {
	return saveAiAccessChanges({ publicWrite })
}

/**
 * Einen Zugang sperren.
 *
 * @param id Kennung des Zugangs.
 */
export function blockAiAccess(id: number): Promise<AiAccess> {
	return apiPost<AiAccess, Record<string, never>>(`/admin/ai-access/accesses/${id}/block`, {})
}

/**
 * Einen Zugang wieder freigeben.
 *
 * @param id Kennung des Zugangs.
 */
export function unblockAiAccess(id: number): Promise<AiAccess> {
	return apiPost<AiAccess, Record<string, never>>(`/admin/ai-access/accesses/${id}/unblock`, {})
}
