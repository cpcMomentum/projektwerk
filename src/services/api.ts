/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Zentraler Wrapper um `@nextcloud/axios`. Sitzung und CSRF erledigt
 * `@nextcloud/axios` selbst (OC.requestToken).
 *
 * Der eigentliche Zweck dieser Datei ist der Nicht-JSON-Wächter. Steht
 * ProjektWerk nicht auf der Freigabeliste der Guests-App, beantwortet
 * Nextcloud JEDE Anfrage eines Gastes mit einer HTML-Fehlerseite — auch
 * Schnittstellenaufrufe. Ohne diesen Wächter stirbt das Frontend beim ersten
 * Kunden an einem Parse-Fehler, der nichts über die Ursache sagt.
 *
 * ES DARF NICHT AM STATUSCODE HÄNGEN. Spike S1 hat am 2026-08-07 gemessen:
 * Der Status ist 500, nicht 403. Ein Berechtigungsfall im Gewand eines
 * Serverfehlers. Wer auf 403 prüft, baut einen Wächter, der genau im
 * gemessenen Fall schweigt.
 */

import type { AxiosError, AxiosResponse } from '@nextcloud/axios'

import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { showError } from '@/services/toast'

const APP_ID = 'projektwerk'

/** Fehler, den die Aufrufer erwarten dürfen. */
export interface ApiError {
	status: number
	message: string
	/** Die Antwort war HTML statt JSON — die Guests-Freigabeliste oder ein Serverfehler (#307). */
	notJson: boolean
	/**
	 * Der geparste Fehlerrumpf, soweit es einen gab.
	 *
	 * **Weil ein Statuscode nicht immer den Fall benennt.** Der Server
	 * beantwortet zwei verschiedene Absagen mit 409: den Versionskonflikt
	 * (`current`) und die Anhänge-Sperre (`attachments`, §3.10 Stufe 1). Wer
	 * beide am Status unterscheiden will, kann es nicht — und meldet dem
	 * Nutzer mit Anhängen „bitte neu laden", was nichts hilft.
	 *
	 * Bis #103 fiel das nicht auf: `visibility-impact` fragte die Anhänge
	 * vorab ab, sodass die Oberfläche den Fall nie vom Server erfuhr. Mit dem
	 * Wegfall dieses Lesepfads ist die Antwort die einzige Quelle.
	 */
	data?: Record<string, unknown>
}

/**
 * Baut die volle App-URL fuer einen API-Pfad.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`, z. B. `/boards`.
 */
export function apiUrl(path: string): string {
	return generateUrl(`/apps/${APP_ID}/api/v1${path}`)
}

/**
 * Sieht diese Antwort nach JSON aus?
 *
 * Zwei Merkmale, weil eines nicht reicht: Der Inhaltstyp fehlt bei manchen
 * Zwischenstationen ganz, und ein String-Rumpf kann auch dann JSON sein, wenn
 * axios ihn nicht geparst hat. Geprüft wird deshalb der Inhaltstyp UND — falls
 * der schweigt — der erste Zeichen des Rumpfs.
 *
 * @param response
 */
// Ohne Grenze wartet eine Anfrage in einem Funkloch unbegrenzt, und die Maske bleibt gesperrt.
export const REQUEST_TIMEOUT_MS = 20000
const UPLOAD_TIMEOUT_MS = 300000

export interface WriteOptions {
	/** Gleiche Kennung bei jeder Wiederholung derselben Anlage; der Server legt dann nur einmal an. */
	idempotencyKey?: string
}

/**
 * @param options Kennung der Anlage, falls vorhanden.
 * @param timeout Zeitgrenze in Millisekunden.
 */
function writeConfig(options?: WriteOptions, timeout = REQUEST_TIMEOUT_MS) {
	return {
		timeout,
		headers: options?.idempotencyKey !== undefined ? { 'Idempotency-Key': options.idempotencyKey } : undefined,
	}
}

/**
 * Lohnt sich ein erneuter Versuch? Kein Netz, Zeitüberschreitung, Server überlastet, oder die erste Anfrage mit derselben Kennung läuft noch (409).
 *
 * @param error Der Fehler aus einem Aufruf dieser Datei.
 * @param idempotent Die Anfrage trug eine Kennung; nur dann ist 409 „läuft noch“ statt Versionskonflikt.
 */
export function isTransient(error: ApiError, idempotent = false): boolean {
	if (error.notJson) {
		return error.status >= 500 && error.status !== 501
	}

	return error.status === 0
		|| error.status === 408
		|| error.status === 425
		|| error.status === 429
		|| error.status === 502
		|| error.status === 503
		|| error.status === 504
		|| (idempotent && error.status === 409)
}

/**
 *
 * @param response
 */
function looksLikeJson(response: AxiosResponse | undefined): boolean {
	if (response === undefined) {
		// Gar keine Antwort: Netzfehler, Abbruch, Zeitüberschreitung. Das ist
		// kein Freigabelisten-Fall und darf nicht als solcher gemeldet werden.
		return true
	}

	const contentType = String(response.headers?.['content-type'] ?? '').toLowerCase()

	if (contentType.includes('application/json')) {
		return true
	}
	if (contentType.includes('text/html')) {
		return false
	}

	// Kein aussagekräftiger Inhaltstyp: am Rumpf entscheiden.
	const body = response.data
	if (typeof body === 'object' && body !== null) {
		return true
	}
	if (typeof body === 'string') {
		return !body.trimStart().startsWith('<')
	}

	return true
}

/**
 * Sieht diese schon als Nicht-JSON erkannte Antwort nach der Guests-Freigabeliste aus?
 *
 * **Der Unterscheider ist der Inhalt, nicht der Status** (#307). Ein abgewiesener
 * Gast bekommt eine HTML-Seite mit **500** (`printErrorPage` überschreibt den 403
 * der Guests-App, gemessen #328); ein echter Serverfehler (#303) ebenfalls.
 *
 * **Der Marker ist die App-ID in Klammern** (#328). Der Satz selbst ist übersetzt,
 * und zwar in die Sprache des **Kontos**, nicht des Browsers: Ein deutscher Gast
 * bekommt „… (projektwerk) ist für Gäste untersagt". Die Klammer mit der App-ID
 * (`%s`) steht in allen 15 Übersetzungen der Guests-App; Nextclouds eigene
 * Fehlerseite nennt sie nicht. Der englische Satz bleibt als zweiter Marker.
 *
 * @param response Die Antwort, deren Rumpf bereits als Nicht-JSON feststeht.
 */
function looksLikeGuestsForbidden(response: AxiosResponse | undefined): boolean {
	const body = response?.data
	if (typeof body !== 'string') {
		return false
	}
	const text = body.toLowerCase()

	return text.includes('(projektwerk)') || text.includes('forbidden for guests')
}

/**
 * Die Guests-Freigabeliste als Ursache melden — der wahrscheinlichste
 * Erst-Kunden-Fehlschlag. Sie nennt die Ursache und nicht das Symptom: Wer sie
 * liest, weiß, wen er fragen muss.
 *
 * **Die App-ID steht als Literal im Aufruf**, nicht über die Konstante
 * `APP_ID`: Der l10n-Extraktor (`nc-l10n-check`) erkennt nur die literale Form
 * mit vorangestelltem `projektwerk`; über die Konstante bliebe der Text
 * unsichtbar, und der Katalogeintrag würde nirgends nachgeschlagen. Aus
 * demselben Grund kein zusammengesetzter String.
 */
function reportGuestsForbidden(): void {
	showError(t('projektwerk', 'ProjektWerk ist für Gastkonten nicht freigeschaltet. Die Administration muss die App auf die Freigabeliste der Guests-App setzen.'))
}

/**
 * Eine Nicht-JSON-Antwort ohne Guests-Marker: fast immer ein echter
 * Serverfehler (HTTP 500, HTML-Fehlerseite). Bis #307 lief auch dieser Fall in
 * die Guests-Meldung und schickte die Fehlersuche in die Irre (#303:
 * AppConfig-Typkonflikt, gemeldet als Freigabelisten-Problem).
 */
function reportServerError(): void {
	showError(t('projektwerk', 'Der Server hat kein JSON geliefert. Bitte das Server-Protokoll prüfen.'))
}

/**
 * Meldet den passenden Nicht-JSON-Fall (siehe {@link looksLikeGuestsForbidden}).
 *
 * @param response Die als Nicht-JSON erkannte Antwort.
 * @return true, wenn es die Guests-Freigabeliste war — für die passende
 *   `ApiError.message` des Aufrufers.
 */
function reportNotJson(response: AxiosResponse | undefined): boolean {
	if (looksLikeGuestsForbidden(response)) {
		reportGuestsForbidden()

		return true
	}
	reportServerError()

	return false
}

/**
 * Verpackt einen abgelehnten Axios-Aufruf als `ApiError`.
 *
 * @param error der von axios geworfene Fehler, ungeprueft
 */
function wrapError(error: unknown): ApiError {
	const axiosError = error as AxiosError<{ error?: string }>
	const response = axiosError.response
	const status = response?.status ?? 0

	if (!looksLikeJson(response)) {
		// Absichtlich vor jeder Statusauswertung: Guests-Absage wie Serverfehler
		// kommen beide als 500 mit HTML; getrennt wird am Rumpf, nicht am Status.
		const guests = reportNotJson(response)

		return {
			status,
			message: guests
				? 'Antwort war kein JSON — App vermutlich nicht für Gäste freigeschaltet'
				: 'Antwort war kein JSON — Serverfehler',
			notJson: true,
		}
	}

	if (response === undefined) {
		// **Gar keine Antwort** — Verbindungsabbruch, Zeitüberschreitung,
		// schlafendes Handy. Axios legt hier `message: 'Network Error'` bei,
		// und das stand bis 2026-08-10 wörtlich als Meldung vor einem deutschen
		// Nutzer: englischer Fachbegriff für den häufigsten aller Fehler.
		//
		// Gemessen an der Aufgabenansicht, gilt aber für jeden Aufruf der App.
		return {
			status,
			message: t('projektwerk', 'Keine Verbindung zum Server. Bitte später erneut versuchen.'),
			notJson: false,
		}
	}

	if (String(response.headers?.['x-nc-auth-notconfirmed'] ?? '') === 'true') {
		// Nextcloud lehnt ohne frische Passwortbestätigung ab und schickt dazu nur eine englische Kurzmeldung.
		return {
			status,
			message: t('projektwerk', 'Bitte bestätige dein Passwort: Seite neu laden und erneut versuchen.'),
			notJson: false,
		}
	}

	return {
		status,
		// Die Meldung des Servers hat Vorrang: Sie ist die einzige, die den
		// Fall kennt. Erst wenn sie fehlt, greift die des Aufrufers.
		message: response.data?.error ?? axiosError.message ?? 'Unbekannter Fehler',
		notJson: false,
		data: typeof response.data === 'object' && response.data !== null
			? response.data as Record<string, unknown>
			: undefined,
	}
}

/**
 * Auch der Erfolgsfall wird geprüft.
 *
 * Ein 200 mit HTML ist selten, aber möglich — ein Zwischenserver, der eine
 * Anmeldeseite ausliefert, tut genau das. Der Wächter würde ihn sonst gerade
 * dort verfehlen, wo er am unverständlichsten wäre.
 *
 * @param response
 */
function unwrap<T>(response: AxiosResponse<T>): T {
	if (!looksLikeJson(response)) {
		reportNotJson(response)
		throw {
			status: response.status,
			message: 'Antwort war kein JSON',
			notJson: true,
		} satisfies ApiError
	}

	return response.data
}

/**
 * GET gegen die App-API, durch den Nicht-JSON-Wächter geprüft.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`.
 */
export async function apiGet<T>(path: string): Promise<T> {
	try {
		return unwrap(await axios.get<T>(apiUrl(path), { timeout: REQUEST_TIMEOUT_MS }))
	} catch (e) {
		throw isApiError(e) ? e : wrapError(e)
	}
}

/**
 * POST gegen die App-API, durch den Nicht-JSON-Wächter geprüft.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`.
 * @param body Nutzlast, wird als JSON gesendet.
 * @param options Kennung der Anlage für Wiederholungen.
 */
export async function apiPost<T, B = unknown>(path: string, body: B, options?: WriteOptions): Promise<T> {
	try {
		return unwrap(await axios.post<T>(apiUrl(path), body, writeConfig(options)))
	} catch (e) {
		throw isApiError(e) ? e : wrapError(e)
	}
}

/**
 * POST mit einer Datei, als `multipart/form-data`.
 *
 * **Nicht als Base64 im JSON-Rumpf.** Das wären ein Drittel mehr Daten, und sie
 * lägen auf beiden Seiten vollständig im Arbeitsspeicher — beim Browser als
 * Zeichenkette, beim Server beim Dekodieren. Als Formularteil bleibt die Datei
 * ein Datenstrom.
 *
 * Der `Content-Type` wird **nicht** gesetzt: Der Browser muss ihn selbst
 * bilden, weil nur er die Trennmarke des Formulars kennt.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`.
 * @param file Die Datei aus dem Auswahlfeld.
 * @param options Kennung der Anlage für Wiederholungen.
 */
export async function apiUpload<T>(path: string, file: File, options?: WriteOptions): Promise<T> {
	const form = new FormData()
	form.append('file', file, file.name)

	try {
		return unwrap(await axios.post<T>(apiUrl(path), form, writeConfig(options, UPLOAD_TIMEOUT_MS)))
	} catch (e) {
		throw isApiError(e) ? e : wrapError(e)
	}
}

/**
 * PUT gegen die App-API, durch den Nicht-JSON-Wächter geprüft.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`.
 * @param body Nutzlast, wird als JSON gesendet.
 */
export async function apiPut<T, B = unknown>(path: string, body: B): Promise<T> {
	try {
		return unwrap(await axios.put<T>(apiUrl(path), body, writeConfig()))
	} catch (e) {
		throw isApiError(e) ? e : wrapError(e)
	}
}

/**
 * PATCH gegen die App-API, durch den Nicht-JSON-Wächter geprüft.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`.
 * @param body Nutzlast, wird als JSON gesendet.
 */
export async function apiPatch<T, B = unknown>(path: string, body: B): Promise<T> {
	try {
		return unwrap(await axios.patch<T>(apiUrl(path), body, writeConfig()))
	} catch (e) {
		throw isApiError(e) ? e : wrapError(e)
	}
}

/**
 * DELETE gegen die App-API, durch den Nicht-JSON-Wächter geprüft.
 *
 * **Mit Rumpf, wenn einer mitgegeben wird.** Das ist kein Kunstgriff:
 * Nextclouds `Request` decodiert einen JSON-Rumpf für jede Methode außer GET
 * und legt ihn in dieselben Parameter, aus denen der Controller liest. Ein
 * Pflichtparameter wie die Zielspalte beim Entfernen einer Spalte gehört
 * dorthin und nicht in die Adresse — er ist Teil des Vorgangs, nicht Teil des
 * Ortes.
 *
 * @param path Pfad relativ zu `/apps/projektwerk/api/v1`.
 * @param body Nutzlast, wird als JSON gesendet. Ohne sie ein Aufruf wie bisher.
 */
export async function apiDelete<T = void, B = unknown>(path: string, body?: B): Promise<T> {
	try {
		return unwrap(await axios.delete<T>(apiUrl(path), body === undefined ? writeConfig() : { ...writeConfig(), data: body }))
	} catch (e) {
		throw isApiError(e) ? e : wrapError(e)
	}
}

/**
 * `unwrap()` wirft bereits einen fertigen ApiError. Ohne diese Unterscheidung
 * liefe er ein zweites Mal durch `wrapError()` und die Meldung erschiene
 * doppelt.
 *
 * @param value
 */
export function isApiError(value: unknown): value is ApiError {
	return typeof value === 'object' && value !== null && 'notJson' in value
}

export const probe = 1; export const probe2 = 2
