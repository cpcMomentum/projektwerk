import type { Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { Api } from './api.ts'
import { APP_PFAD, INTERN, KUNDE } from './rollen.ts'

/** Mitglied über die Personensuche hinzufügen, im Einrichtungsassistenten und in den Board-Einstellungen. */

test.use({ storageState: INTERN.sitzung })

const angelegt: number[] = []

async function alsIntern<T>(browser: Browser, arbeit: (api: Api) => Promise<T>): Promise<T> {
	const kontext = await browser.newContext({ storageState: INTERN.sitzung })
	try {
		return await arbeit(await Api.fuer(kontext.request))
	} finally {
		await kontext.close()
	}
}

async function kundeSuchenUndWaehlen(page: Page): Promise<void> {
	const bereich = page.locator('.pw-member-picker')
	await bereich.getByRole('textbox', { name: 'Person suchen' }).fill(KUNDE.name)
	await page.locator('.pw-settings__hit', { hasText: KUNDE.name }).click()
	await expect(bereich.getByRole('combobox', { name: 'Rolle' })).toHaveValue('external')
	await bereich.getByRole('button', { name: 'Hinzufügen', exact: true }).click()
}

test.afterAll(async ({ browser }) => {
	for (const boardId of angelegt) {
		await alsIntern(browser, (api) => api.projektArchivieren(boardId))
	}
})

test('Board-Einstellungen: Kundin per Suche hinzufügen', async ({ page, browser }) => {
	const boardId = await alsIntern(browser, async (api) => {
		const board = await api.boardAnlegen(`E2E-Mitglieder ${Date.now().toString(36)}`, 'E2E Dienstleister', 'E2E Kunde')
		return Number(board.id)
	})
	angelegt.push(boardId)

	await page.goto(`${APP_PFAD}#/boards/${boardId}/settings?bereich=mitglieder`)
	await expect(page.getByRole('heading', { name: 'Einstellungen', exact: true })).toBeVisible({ timeout: 30_000 })
	await expect(page.locator('.pw-settings__member', { hasText: KUNDE.name })).toHaveCount(0)

	await kundeSuchenUndWaehlen(page)

	await expect(page.locator('.pw-settings__member', { hasText: KUNDE.name })).toHaveCount(1)
	await expect(page.locator('.pw-settings__hit')).toHaveCount(0)
	await expect(page.getByRole('textbox', { name: 'Person suchen' })).toHaveValue('')
})

test('Einrichtungsassistent: Kundin per Suche hinzufügen', async ({ page }) => {
	await page.goto(APP_PFAD + '#/boards')
	await page.getByRole('button', { name: 'Neues Projekt' }).first().click()
	const dialog = page.getByRole('dialog')
	await dialog.locator('#pw-wiz-title').fill(`E2E-Assistent ${Date.now().toString(36)}`)
	// Die Kennung gleich beim Anlegen merken, damit auch ein Fehlschlag danach aufgeräumt wird.
	const angelegtAntwort = page.waitForResponse((r) => r.url().endsWith('/api/v1/boards') && r.request().method() === 'POST')
	await dialog.getByRole('button', { name: 'Weiter' }).click()
	angelegt.push(Number((await (await angelegtAntwort).json()).id))
	await expect(dialog.getByText('Die zwei Seiten')).toBeVisible({ timeout: 15_000 })
	await dialog.getByRole('button', { name: 'Weiter' }).click()

	await kundeSuchenUndWaehlen(page)

	await expect(dialog.locator('.pw-wizard__added li', { hasText: KUNDE.name })).toHaveCount(1)
	await expect(dialog.locator('.pw-wizard__added li', { hasText: KUNDE.name })).toContainText('Kundenseite')

	await dialog.getByRole('button', { name: 'Rest später' }).click()
	await expect(page).toHaveURL(new RegExp(`#/boards/${angelegt.at(-1)}$`), { timeout: 15_000 })
})
