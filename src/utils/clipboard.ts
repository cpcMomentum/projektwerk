/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { showFailure, showSuccess } from '@/services/toast'

/**
 * Text in die Zwischenablage legen und das Ergebnis melden.
 *
 * @param text Der zu kopierende Text.
 */
export async function copyText(text: string): Promise<void> {
	try {
		await navigator.clipboard.writeText(text)
		showSuccess(t('projektwerk', 'In die Zwischenablage kopiert.'))
	} catch (e) {
		showFailure(e, t('projektwerk', 'Kopieren war nicht möglich. Markiere den Text und kopiere ihn von Hand.'))
	}
}
