/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Die Formen der Ticket-Endpunkte.
 *
 * `position` fehlt hier, und zwar mit Absicht: Der Server liefert sie nicht.
 * Das Ticket ist die einzige je Betrachter gefilterte Entität, und eine
 * ausgelieferte Sortierposition verriete die Lücken (§5.8). Die Reihenfolge
 * steckt in der Reihenfolge des Feldes, und Verschieben nennt Nachbar-IDs.
 */

import type { MemberRole, Visibility } from '@/types/board'

export interface Ticket {
	id: number
	boardId: number
	columnId: number
	/** Boardweit fortlaufend. Lücken sind offengelegt (§11) — sie trägt Dateinamen. */
	number: number
	title: string
	description: string | null
	visibility: Visibility
	creatorUserId: string
	/** Am Ticket eingefroren, nicht zur Laufzeit ermittelt. */
	creatorRole: MemberRole
	/** `'tool'` = über ein KI-Werkzeug angelegt, sonst `null`. */
	createdVia?: string | null
	responsibleUserId: string | null
	/** „Bis wann ist die Sache fertig" (#72). `JJJJ-MM-TT` ohne Uhrzeit, oder `null`. */
	dueDate: string | null
	closedAt: string | null
	/**
	 * Das Abschluss-Ergebnis (#171): `'done'` (erledigt) oder `'discarded'`
	 * (verworfen). `null` an einem offenen Vorgang und an einem vor #171 ohne
	 * vermerktes Ergebnis geschlossenen. Die deutschen Texte stehen nur in der
	 * Anzeige.
	 */
	closedOutcome: 'done' | 'discarded' | null
	/** Nur bei abgeschlossenen Vorgängen gesetzt; archivierte stehen nur mit „Archivierte zeigen“ auf dem Board. */
	archivedAt?: string | null
	/** Für die Konflikterkennung; unverändert zurückschicken. */
	version: number
	/**
	 * Wer den aktuellen `version`-Stand verursacht hat.
	 *
	 * `null` heißt: seit dem Anlegen unverändert. Wer es angelegt hat, steht in
	 * `creatorUserId` — die beiden Felder sagen bewusst Verschiedenes.
	 */
	lastEditorUserId: string | null
	githubIssueNumber: number | null
	githubIssueUrl: string | null
	createdAt: string | null
	updatedAt: string | null
}

/**
 * Ein Kommentar am Vorgang.
 *
 * **Ohne eigene Sichtbarkeit** — er erbt sie vollständig vom Ticket. Deshalb
 * gibt es hier kein Feld dafür und im Browser keine Bedingung darauf.
 *
 * `updatedAt` ist beim Anlegen gleich `createdAt`; ein späterer Wert heißt
 * genau „wurde nachträglich geändert".
 */
export interface TicketLogEntry {
	id: number
	ticketId: number
	actorUserId: string
	/** `'tool'` = über ein KI-Werkzeug, sonst `null`. */
	via: string | null
	action: string
	subject: string | null
	oldValue: string | null
	newValue: string | null
	createdAt: string
}

export interface Comment {
	id: number
	ticketId: number
	authorUserId: string
	/** `'tool'` = über ein KI-Werkzeug, `'mail'` = per E-Mail angelegt, sonst `null`. */
	createdVia?: string | null
	/** Markdown. Wird mit `NcRichText` gerendert, ohne `interactive`. */
	body: string
	createdAt: string | null
	updatedAt: string | null
}

/**
 * Ein Anhang — ein **Verweis** auf eine Datei, keine Kopie.
 *
 * Führend ist `fileId`. `filePath` dient der Anzeige und darf veralten: Wer den
 * Projektordner umbenennt, lässt eine Beschriftung falsch werden und keine
 * Verknüpfung reißen (§5.18).
 */
/** Eine verknüpfte Datei oder ein verknüpfter Ordner; ohne Zugriff liefert der Server sie gar nicht. */
export interface FileLink {
	id: number
	ticketId: number
	fileId: number
	name: string
	path: string | null
	type: 'file' | 'folder' | null
	url: string | null
	missing: boolean
	createdBy: string
	createdVia: string | null
	createdAt: string | null
}

export interface Attachment {
	id: number
	ticketId: number
	/** Die Datei-ID in Nextcloud — der einzige führende Wert. */
	fileId: number
	/** Nur zur Anzeige, kann veraltet sein. */
	filePath: string | null
	fileName: string
	/** 'public' | 'internal' — in welchem der beiden Projektordner sie liegt. */
	location: string
	uploadedBy: string
	/** `'tool'` = über ein KI-Werkzeug angelegt, sonst `null`. */
	createdVia?: string | null
	createdAt: string | null
	/**
	 * Ob die Datei im Dateibaum noch da ist (#9). `true` heißt: gelöscht oder
	 * weggeschoben — die Zeile zeigt „nicht mehr vorhanden" statt eines Links.
	 * Vom Server je Betrachter beim Öffnen des Vorgangs bestimmt.
	 */
	missing?: boolean
}

export interface Step {
	id: number
	ticketId: number
	title: string
	/** Eine Zeile: was zu tun ist (#247). `null`, wenn nicht gesetzt. */
	description: string | null
	/** Mehrzeilig: was dabei herauskam (#247). `null`, wenn nicht gesetzt. */
	result: string | null
	assignedUserId: string | null
	/** `'tool'` = über ein KI-Werkzeug angelegt, sonst `null`. */
	createdVia?: string | null
	/** Bei der Zuweisung **kopiert**, nicht zur Laufzeit ermittelt. */
	assignedRole: MemberRole | null
	assignedAt: string | null
	done: boolean
	doneAt: string | null
	/** JJJJ-MM-TT oder null. */
	dueDate: string | null
	position: number
	createdAt: string | null
}

/**
 * „Wartet auf Kunde" — gerechnet, nie gespeichert.
 *
 * Kommt mit jeder Ticketabfrage aus denselben Schritten, die auch die Zähler
 * speisen. Ein gespeichertes Feld müsste bei jedem Zuweisen, Erledigen und
 * Rollenwechsel mitgepflegt werden.
 */
export interface WaitState {
	/** Das **kleinste** `assignedAt` der wartenden Schritte, nicht das jüngste. */
	since: string
	userIds: string[]
	/**
	 * Ist die Fälligkeit (#72) gerissen? Steuert nur die **Intensität** der Marke
	 * (#144), nicht ihr Vorhandensein: ruhig innerhalb der Frist, laut bei Verzug.
	 * Gerechnet im Backend aus `dueDate`, nichts gespeichert.
	 */
	overdue: boolean
}

/** Zähler je Ticket-ID, aus derselben gefilterten Menge wie die Tickets. */
export type CountsByTicketId = Record<number, number>

export interface TicketList {
	tickets: Ticket[]
	counts: {
		comments: CountsByTicketId
		steps: CountsByTicketId
		stepsDone: CountsByTicketId
		attachments: CountsByTicketId
		collaborators: CountsByTicketId
	}
	/** Nur die wartenden Tickets stehen drin. */
	waiting: Record<number, WaitState>
	/**
	 * „Seit deinem Blick geändert" (#79) — nur die geänderten Vorgänge stehen
	 * drin, und nur solche, die du schon einmal geöffnet hast.
	 */
	changed: Record<number, boolean>
	/** Die Schritt-Titel je Vorgang, für die Suche im Board (#373). Ohne Schritte kein Eintrag. */
	stepTitles?: Record<number, string[]>
}

/** Ein verknüpfter Vorgang, nur so viel, wie die Liste im Vorgang braucht. */
export interface TicketLink {
	id: number
	number: number
	title: string
	columnId: number
	visibility: Visibility
	closedOutcome: 'done' | 'discarded' | null
}

export interface TicketLinks {
	dependsOn: TicketLink[]
	neededBy: TicketLink[]
}

export interface TicketDetail extends TicketLinks {
	ticket: Ticket
	waiting: WaitState | null
	comments: Comment[]
	steps: Step[]
	attachments: Attachment[]
	links: FileLink[]
	collaborators: unknown[]
	/** Was ich für mich ausgeblendet habe (blockierte Personen, eigene Meldungen); fehlt bei älteren Servern. */
	hidden?: { comments: number, attachments: number }
}
