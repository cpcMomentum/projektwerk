/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Der Klartext-Schlüssel kommt nur einmal, in der Antwort von `createMcpKey`, und wird hier nicht gehalten.
 */

import { apiDelete, apiGet, apiPost } from '@/services/api'
import { confirmPassword } from '@/services/passwordConfirmation'

export interface McpKey {
	id: number
	name: string
	readOnly: boolean
	/** Unix-Sekunden. */
	createdAt: number
	/** Unix-Sekunden. */
	expiresAt: number
	expired: boolean
	/** Unix-Sekunden, null wenn nie benutzt. */
	lastUsedAt: number | null
}

export interface McpKeyList {
	enabled: boolean
	licensed: boolean
	url: string
	keyDays: number
	keys: McpKey[]
	/** Ob die Person Schlüssel anlegen darf; sonst kann sie nur noch vorhandene widerrufen. */
	allowed: boolean
}

export interface CreatedMcpKey {
	token: string
	key: McpKey
}

/** Die eigenen Schlüssel samt Server-Adresse und Freischaltung. */
export function fetchMcpKeys(): Promise<McpKeyList> {
	return apiGet<McpKeyList>('/mcp/keys')
}

/**
 * Einen Schlüssel erzeugen, nach der Passwortbestätigung.
 *
 * @param name Bezeichnung des Schlüssels.
 * @param readOnly Ob das Werkzeug nichts ändern darf.
 */
export async function createMcpKey(name: string, readOnly: boolean): Promise<CreatedMcpKey> {
	await confirmPassword()

	return apiPost<CreatedMcpKey, { name: string, readOnly: boolean }>('/mcp/keys', { name, readOnly })
}

/**
 * Einen Schlüssel widerrufen.
 *
 * @param id Kennung des Schlüssels.
 */
export function revokeMcpKey(id: number): Promise<void> {
	return apiDelete<void>(`/mcp/keys/${id}`)
}
