/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { listen } from '@nextcloud/notify_push'

export const BOARD_CHANGED = 'projektwerk_board_changed'

type Handler = (boardId: number) => void

const handlers = new Set<Handler>()
let registered = false

/**
 * Meldet, wenn der Server eine Änderung an einem Board ankündigt. Ohne notify_push kommt nie etwas.
 *
 * @param handler Bekommt die Kennung des geänderten Boards.
 * @return Zum Abmelden.
 */
export function onBoardChanged(handler: Handler): () => void {
	// Die Bibliothek kennt kein Abmelden, also genau ein Zuhörer für die ganze Seite.
	if (!registered) {
		registered = true
		try {
			listen(BOARD_CHANGED, (_type: string, body: { boardId?: unknown } | null) => {
				const boardId = Number(body?.boardId)
				if (Number.isInteger(boardId) && boardId > 0) {
					handlers.forEach((h) => h(boardId))
				}
			})
		} catch {
			// Ohne Push bleibt das Nachladen im Takt.
		}
	}
	handlers.add(handler)

	return () => handlers.delete(handler)
}
