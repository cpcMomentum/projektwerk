/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Der Zustand eines geöffneten Boards.
 *
 * **Normalisiert: `Map<id, Ticket>` plus `columnOrder`**, nicht verschachtelte
 * Arrays. Das kostet heute nichts und ist Voraussetzung für den späteren
 * Delta-Poll und den `notify_push`-Pfad — eine verschachtelte Struktur müsste
 * dafür umgebaut werden, wenn niemand mehr weiß, wer sie liest.
 */

import type { Board, BoardDetail, Column, Member, SiblingBoard, ViewerInfo } from '@/types/board'
import type { Ticket, TicketDetail, TicketList, WaitState } from '@/types/ticket'

import { t } from '@nextcloud/l10n'
import { defineStore } from 'pinia'
import { fetchBoard, fetchBoards, setBoardPin } from '@/services/boards'
import { lastBoards, rememberLastBoard } from '@/services/lastBoard'
import { groupByProject, targetBoard } from '@/services/projectTiles'
import { createBoard as createBoardRequest, createSiblingBoard as createSiblingBoardRequest, deleteBoard as deleteBoardRequest } from '@/services/settings'
import { fetchTickets, markTicketRead, moveTicket as moveTicketRequest } from '@/services/tickets'
import { showError, showFailure } from '@/services/toast'

/**
 * Wie viele geschlossene Vorgänge je Spalte stehen bleiben (#59).
 *
 * **Eine Konstante und keine Einstellung.** Eine Einstellung wäre die Art, die
 * Entscheidung nicht zu treffen: Wer ein Projekt anlegt, hat noch kein volles
 * Board und könnte die Zahl noch weniger begründen als wir — er ließe sie
 * stehen, und wir hätten Feld, Migration und Validierung dafür bezahlt.
 *
 * Zehn ist etwa ein Bildschirm Nachlauf unter den offenen Karten. Stellt sich
 * die Zahl als falsch heraus, ist sie an genau dieser Stelle zu ändern; eine
 * Einstellung lässt sich dann immer noch ergänzen. Umgekehrt — eine Einstellung
 * wieder wegzunehmen, die jemand gesetzt hat — ist ungleich teurer.
 */
export const CLOSED_TAIL = 10

const REFRESH_TIMEOUT = 30_000

interface State {
	boards: Board[]
	board: Board | null
	members: Member[]
	columns: Column[]
	viewer: ViewerInfo | null
	/** Ob das Projekt „Mitglieder dürfen Boards anlegen" gesetzt hat (#281). */
	memberBoardsAllowed: boolean
	/** Der Name des Projekts des geöffneten Boards (#350). */
	projectTitle: string
	projectDescription: string | null
	projectArchived: boolean
	/** Alle Boards des geöffneten Projekts, archivierte eingeschlossen. */
	siblings: SiblingBoard[]
	/** Projekt-ID → zuletzt genutztes Board, gespiegelt aus dem Browser-Speicher. */
	lastBoards: Record<string, number>
	/** Der Projektordner des geöffneten Boards (#351), oder null. */
	projectFolder: { id: number, path: string, reachable: boolean } | null
	/** Ob der Betrachter das geöffnete Board jetzt löschen dürfte. */
	deletable: boolean
	tickets: Map<number, Ticket>
	/** Ticket-IDs je Spalte, in Serverreihenfolge. */
	columnOrder: Map<number, number[]>
	counts: TicketList['counts'] | null
	/** Gerechnet, nie gespeichert — nur die wartenden Tickets stehen drin. */
	waiting: Record<number, WaitState>
	/** „Seit deinem Blick geändert" (#79) — nur die geänderten Vorgänge. */
	changed: Record<number, boolean>
	/** Filterschalter „Nur wartend"; liegt quer zu den Spalten. */
	onlyWaiting: boolean
	/** Ob archivierte Vorgänge mitgeladen werden. */
	showArchived: boolean
	/** Suchtext im Board-Kopf (#373), bereits entprellt. Leer heißt: keine Suche. */
	search: string
	/** Schritt-Titel je Vorgang, nur für die Suche (#373). */
	stepTitles: Record<number, string[]>
	/** Spalten, in denen „ältere anzeigen" gerade aufgeklappt ist (#59). */
	expandedColumns: number[]
	loading: boolean
	/** Eine Karte wird gerade gezogen; stilles Nachladen wartet. */
	dragging: boolean
	/** Laufende Verschiebungen. */
	moving: number
	/** Zählt jede lokale Änderung an den Vorgängen, damit eine überholte Nachladeantwort verworfen wird. */
	epoch: number
	/** Start des laufenden stillen Nachladens; eine Anfrage, die nie antwortet, sperrt nur begrenzt. */
	refreshStarted: number
	/** Ein Nachladen wurde abgewiesen oder verworfen und wird nachgeholt. */
	refreshQueued: boolean
	/**
	 * Ob die Boardliste seit dem Seitenaufruf **mindestens einmal** geladen
	 * wurde (#234). Nicht `boards.length > 0`: Ein interner Nutzer ohne Projekt
	 * hat eine leere, aber gültige Liste — und das Gäste-Gate muss „noch nicht
	 * geladen" von „geladen, aber leer" unterscheiden können.
	 */
	loaded: boolean
	/** Der laufende Ladevorgang, damit Rahmen und Gate ihn sich teilen (#234). */
	loadPromise: Promise<void> | null
	error: string | null
}

export const useBoardStore = defineStore('board', {
	state: (): State => ({
		boards: [],
		board: null,
		members: [],
		columns: [],
		viewer: null,
		memberBoardsAllowed: false,
		projectTitle: '',
		projectDescription: null,
		projectArchived: false,
		siblings: [],
		lastBoards: lastBoards(),
		projectFolder: null,
		deletable: false,
		tickets: new Map(),
		columnOrder: new Map(),
		counts: null,
		waiting: {},
		changed: {},
		onlyWaiting: false,
		showArchived: false,
		search: '',
		stepTitles: {},
		expandedColumns: [],
		loading: false,
		dragging: false,
		moving: 0,
		epoch: 0,
		refreshStarted: 0,
		refreshQueued: false,
		loaded: false,
		loadPromise: null,
		error: null,
	}),

	getters: {
		/**
		 * Ob der Betrachter zur internen Seite gehört.
		 *
		 * Entscheidet, ob die Sichtbarkeitskennzeichnung überhaupt erscheint: In
		 * der Kundenansicht entfällt sie vollständig, dort ist jedes sichtbare
		 * Ticket öffentlich und die Markierung wäre Rauschen (§9).
		 *
		 * @param state Der Speicher.
		 */
		isInternal: (state): boolean => state.viewer?.role === 'internal',

		/**
		 * Ob der Betrachter dieses Board einrichten darf (#281): Projekt-Manager
		 * ODER Ersteller genau dieses Boards. Trägt Spalten-/Umbenennen-/Archiv-
		 * Aktionen im Frontend; der Server setzt dasselbe durch.
		 *
		 * @param state
		 */
		canConfigureBoard: (state): boolean => state.viewer?.isManager === true || state.viewer?.isBoardCreator === true,

		/**
		 * Ob der Betrachter hier ein weiteres Board anlegen darf (#281): Manager
		 * oder wo das Projekt „Mitglieder dürfen Boards anlegen" gesetzt hat.
		 *
		 * @param state
		 */
		canAddBoard: (state): boolean => state.viewer?.readOnly !== true && (state.viewer?.isManager === true || state.memberBoardsAllowed),

		/** @param state Der Speicher. */
		readOnly: (state): boolean => state.viewer?.readOnly === true,

		/**
		 * Hat das Board überhaupt eine Gegenseite?
		 *
		 * Ohne externe Mitglieder entfällt die Kennzeichnung ganz — es gibt
		 * niemanden, vor dem etwas verborgen wäre (§9).
		 *
		 * @param state Der Speicher.
		 */
		hasExternalMembers: (state): boolean => state.members.some((m) => m.role === 'external'),

		/**
		 * Die Firmenzeile eines Boards — beide Seiten, nicht nur eine.
		 *
		 * Nimmt ein beliebiges Board entgegen statt nur das geöffnete: Die
		 * Boardliste braucht die Zeile für jede Karte, das geöffnete Board für
		 * genau eine.
		 */
		orgLine: () => (board: Pick<Board, 'orgInternal' | 'customer'>): string => [board.orgInternal, board.customer].filter(Boolean).join(' · '),

		/**
		 * Firmen-Vorschläge (#309): die schon vergebenen Firmen der geladenen
		 * Mitglieder, alphabetisch und ohne Dubletten. Speist das
		 * selbst-füllende Auswahlfeld — **kein** eigener Lesepfad, nur aus dem
		 * State destilliert, den `board#show` ohnehin liefert.
		 *
		 * @param state Der Speicher.
		 */
		companySuggestions: (state): string[] => [...new Set(state.members
			.map((m) => m.company?.trim())
			.filter((c): c is string => !!c))].sort((a, b) => a.localeCompare(b)),

		/**
		 * Kunden-Vorschläge (#309): die schon vergebenen Kunden der geladenen
		 * Boards, alphabetisch und ohne Dubletten — aus dem Board-Index-State,
		 * kein eigener Lesepfad.
		 *
		 * @param state Der Speicher.
		 */
		customerSuggestions: (state): string[] => [...new Set(state.boards
			.map((b) => b.customer?.trim())
			.filter((c): c is string => !!c))].sort((a, b) => a.localeCompare(b)),

		/**
		 * Die aktiven Boards des geöffneten Projekts für die Reiter, auch in einem archivierten Projekt.
		 *
		 * @param state Der Speicher.
		 */
		siblingBoards: (state): SiblingBoard[] => state.siblings.filter((b) => !b.archived),

		/**
		 * Je angepinntem Projekt ein Eintrag mit dem Projektnamen, auch wenn mehrere seiner Boards angepinnt sind.
		 *
		 * @param state Der Speicher.
		 */
		pinnedProjects: (state): { boardId: number, projectId: number | null, title: string }[] => groupByProject(state.boards)
			.filter((gruppe) => gruppe.some((b) => b.pinned === true))
			.map((gruppe) => ({
				boardId: targetBoard(gruppe, state.lastBoards, (b) => b.pinned === true).id,
				projectId: gruppe[0].projectId ?? null,
				title: gruppe[0].projectTitle ?? gruppe[0].title,
			})),

		/**
		 * Ob der Betrachter in **mindestens einem** Projekt intern ist (#234).
		 *
		 * Das Unterscheidungsmerkmal zwischen Dienstleister und Kunde über alle
		 * Projekte hinweg: Der Überblick ist ein internes Steuerungswerkzeug,
		 * und der „Überblick"-Eintrag der Seitenleiste erscheint nur, wo er
		 * hinführt. Ein Betrachter ohne jedes Projekt gilt hier **nicht** als
		 * extern — er sieht den Überblick (leer), um sein erstes Projekt
		 * anzulegen.
		 *
		 * @param state Der Speicher.
		 */
		internalSomewhere: (state): boolean => state.boards.some((board) => board.viewerRole === 'internal'),

		/**
		 * Wie viele sichtbare Vorgänge gerade warten.
		 *
		 * Für die Zählanzeige am Filterschalter. Aus derselben Menge wie die
		 * Marken selbst — ein eigener Zähler wäre der zweite Ort, an dem die
		 * Regel stimmen müsste.
		 *
		 * @param state Der Speicher.
		 */
		waitingCount: (state): number => Object.keys(state.waiting).length,

		/**
		 * Die Suchbegriffe (#373): kleingeschrieben, an Leerraum getrennt. Ein
		 * Vorgang muss **alle** enthalten — „rechnung müller" grenzt ein, statt
		 * zu erweitern. Ein einzelnes `#` ist der Anfang einer Nummer, kein
		 * Begriff — sonst stünde beim Tippen von „#42" kurz „keine Vorgänge".
		 *
		 * @param state Der Speicher.
		 */
		searchTerms: (state): string[] => state.search.toLocaleLowerCase().split(/\s+/).filter((term) => term !== '' && term !== '#'),

		/**
		 * Alle Anzeigenamen des Boards auf einmal — Kennung => Name.
		 *
		 * Für Bauteile, die **mehrere** Personen zeigen (die Kugeln der
		 * Wartemarke). Ihnen `nameOf` durchzureichen hiesse, eine Funktion als
		 * Eigenschaft zu uebergeben; eine Zuordnung ist das ehrlichere Mittel
		 * und aus derselben Quelle.
		 *
		 * @param state Der Speicher.
		 */
		memberNames: (state): Record<string, string> => Object.fromEntries(state.members.map((m) => [m.userId, m.resolvedName])),

		/**
		 * Der anzuzeigende Name einer Person.
		 *
		 * Der Server hat ihn bereits aufgelöst: Name an der Mitgliedschaft, sonst
		 * der aus Nextcloud, sonst die Kennung. Nie die Kennung, wo ein Name da
		 * ist — sonst steht bei einem Gastkonto ein 64-stelliger Hash auf der
		 * Karte.
		 *
		 * @param state Der Speicher.
		 */
		nameOf: (state) => (userId: string | null): string => {
			if (userId === null) {
				return ''
			}
			const member = state.members.find((m) => m.userId === userId)
			return member?.resolvedName ?? userId
		},
	},

	actions: {
		async loadBoards(): Promise<void> {
			this.loading = true
			this.error = null
			try {
				this.boards = await fetchBoards()
				this.loaded = true
			} catch (e) {
				this.error = (e as { message?: string }).message ?? 'Unbekannter Fehler'
				showError(this.error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Die Boardliste einmal laden und den laufenden Ladevorgang teilen (#234).
		 *
		 * Der App-Rahmen (für den Pin-Abschnitt) und das Gäste-Gate (im Router)
		 * feuern beide beim Seitenaufruf — ohne Bündelung wäre das ein doppelter
		 * Abruf und ein Wettlauf. Ist die Liste geladen, kehrt die Methode sofort
		 * zurück; läuft gerade ein Abruf, hängt sie sich an ihn.
		 *
		 * **Bei Fehlschlag bleibt `loaded` falsch** — ein erneuter Aufruf
		 * versucht es wieder. Das Gate wertet das als „unbekannt" und zeigt den
		 * Überblick (fail-open): Die Zahlen dort sind ohnehin
		 * sichtbarkeits-sicher, und ein interner Nutzer soll bei einem Flackern
		 * nicht aus seinem Werkzeug ausgesperrt werden.
		 */
		async ensureBoards(): Promise<void> {
			if (this.loaded) {
				return
			}
			if (this.loadPromise !== null) {
				return this.loadPromise
			}
			this.loadPromise = this.loadBoards()
			try {
				await this.loadPromise
			} finally {
				this.loadPromise = null
			}
		},

		/**
		 * Ein neues Projekt anlegen (#135). Wer anlegt, wird Eigentümer und
		 * interner Verwalter — das entscheidet der Server.
		 *
		 * Der neue Stand wird sofort in die Liste aufgenommen, damit er nach dem
		 * Wechsel zurück auf „Projekte" ohne Nachladerunde dasteht. Fehler wirft
		 * die Action weiter, damit die Ansicht beim Dialog bleiben kann.
		 *
		 * @param data Titel und optional Beschreibung sowie die beiden Firmennamen.
		 * @param data.title Titel des Projekts.
		 * @param data.description Optionale Beschreibung.
		 * @param data.orgInternal Firmenname der eigenen Seite.
		 * @param data.customer Name des Kunden des Projekts.
		 * @return Das angelegte Projekt.
		 */
		async createBoard(data: { title: string, description?: string | null, orgInternal?: string | null, customer?: string | null }): Promise<Board> {
			const board = await createBoardRequest(data)
			this.boards = [...this.boards, board]
			return board
		},

		/**
		 * Ein weiteres Board im Projekt des geöffneten Boards anlegen (#246).
		 *
		 * Es erbt Projekt, Mitglieder und Ordner; die Board-Liste wird danach
		 * neu geladen, damit das neue Board sofort im Wechsler steht. Die
		 * Navigation dorthin macht der Aufrufer.
		 *
		 * @param title Titel des neuen Boards.
		 */
		async addSiblingBoard(title: string): Promise<Board> {
			const current = this.board
			if (current === null) {
				throw new Error('Kein Projekt geöffnet.')
			}
			const board = await createSiblingBoardRequest(current.id, title)
			this.boards = [...this.boards, board]
			return board
		},

		/**
		 * Das geöffnete Board löschen und die Kennung des Boards liefern, auf das die Ansicht wechseln soll.
		 */
		async deleteCurrentBoard(): Promise<number> {
			const current = this.board
			if (current === null) {
				throw new Error('Kein Projekt geöffnet.')
			}
			const { nextBoardId } = await deleteBoardRequest(current.id)
			this.boards = this.boards.filter((b) => b.id !== current.id)
			return nextBoardId
		},

		rememberBoard(projectId: number, boardId: number): void {
			this.lastBoards = { ...this.lastBoards, [String(projectId)]: boardId }
			rememberLastBoard(projectId, boardId)
		},

		/**
		 * Ein Projekt an- oder abpinnen und den neuen Stand sofort zeigen (#115).
		 *
		 * Optimistisch mit Rückabwicklung: Der Stern kippt sofort, und nur wenn
		 * der Server ablehnt, springt er zurück — sonst hinge die Seitenleiste
		 * eine Netzrunde hinterher.
		 *
		 * @param boardId Kennung des Projekts.
		 */
		async togglePin(boardId: number): Promise<void> {
			const board = this.boards.find((b) => b.id === boardId)
			if (board === undefined) {
				return
			}

			const vorher = board.pinned === true
			board.pinned = !vorher
			try {
				await setBoardPin(boardId, !vorher)
			} catch (e) {
				board.pinned = vorher
				showFailure(e, t('projektwerk', 'Anpinnen fehlgeschlagen'))
			}
		},

		/**
		 * Board und Tickets laden.
		 *
		 * @param boardId Kennung des Projekts.
		 */
		async open(boardId: number): Promise<void> {
			this.loading = true
			this.refreshQueued = false
			this.error = null
			// **Nur beim Wechsel des Boards**, nicht bei jedem Neuladen. `open()`
			// ist auch der allgemeine Nachladepfad: nach einem abgehakten
			// Arbeitsschritt, nach einem angelegten Vorgang, nach einem 409.
			// Bedingungslos geleert klappte die Spalte dem Nutzer unter der Hand
			// wieder zu — mitsamt seiner Scrollposition, und ohne dass irgendwas
			// erklärte, warum.
			if (this.board?.id !== boardId) {
				this.expandedColumns = []
				// Eine Suche gilt dem Board, auf dem sie getippt wurde (#373).
				this.search = ''
				this.showArchived = false
			}
			try {
				this.applyBoard(await fetchBoard(boardId))
				this.applyTickets(await fetchTickets(boardId, undefined, this.showArchived))
			} catch (e) {
				// Reiter eines anderen Projekts dürfen nicht unter einer fremden Adresse stehen bleiben.
				if (this.board?.id !== boardId) {
					this.siblings = []
				}
				this.error = (e as { message?: string }).message ?? 'Unbekannter Fehler'
				showError(this.error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Board und Vorgänge still nachladen: ohne Ladeanzeige, ohne Fehlermeldung, nie über eine lokale Änderung.
		 *
		 * @param boardId Kennung des offenen Boards.
		 */
		async refresh(boardId: number): Promise<void> {
			if (this.board?.id !== boardId || this.loading) {
				return
			}
			if (!this.canRefresh(boardId) || Date.now() - this.refreshStarted < REFRESH_TIMEOUT) {
				this.refreshQueued = true
				return
			}
			const epoch = this.epoch
			const archived = this.showArchived
			const started = Date.now()
			this.refreshStarted = started
			this.refreshQueued = false
			try {
				const [detail, list] = await Promise.all([fetchBoard(boardId), fetchTickets(boardId, undefined, archived)])
				if (this.board?.id !== boardId || this.loading) {
					return
				}
				if (!this.canRefresh(boardId) || this.epoch !== epoch || this.showArchived !== archived) {
					this.refreshQueued = true
					return
				}
				this.applyBoard(detail)
				this.applyTickets(list)
			} catch {
				// Der nächste Anlauf kommt von selbst.
			} finally {
				if (this.refreshStarted === started) {
					this.refreshStarted = 0
				}
				this.retryRefresh()
			}
		},

		/** Ein abgewiesenes Nachladen nachholen, sobald nichts mehr dagegen spricht. */
		retryRefresh(): void {
			if (this.refreshQueued && this.board !== null && this.refreshStarted === 0 && this.canRefresh(this.board.id)) {
				this.refresh(this.board.id)
			}
		},

		/**
		 * @param boardId Kennung des Boards, das nachgeladen werden soll.
		 */
		canRefresh(boardId: number): boolean {
			return this.board?.id === boardId && !this.loading && !this.dragging && this.moving === 0
		},

		/**
		 * @param on Ob gerade eine Karte gezogen wird.
		 */
		setDragging(on: boolean): void {
			this.dragging = on
			if (!on) {
				this.retryRefresh()
			}
		},

		/**
		 * @param detail Antwort von `board#show`.
		 */
		applyBoard(detail: BoardDetail): void {
			this.board = detail.board
			this.members = detail.members
			this.columns = detail.columns
			this.viewer = detail.viewer
			this.memberBoardsAllowed = detail.memberBoardsAllowed ?? false
			this.projectTitle = detail.projectTitle ?? ''
			this.projectDescription = detail.projectDescription ?? null
			this.projectArchived = detail.projectArchived ?? false
			// Ein Board ohne Projekt (Altbestand) hat keine Geschwister, steht aber selbst in der Liste.
			this.siblings = detail.siblings?.length ? detail.siblings : [{ id: detail.board.id, title: detail.board.title, archived: detail.board.archived }]
			this.projectFolder = detail.projectFolder ?? null
			this.deletable = detail.deletable ?? false
		},

		/**
		 * Ein Ticket verschieben — mit Nachbar-IDs, nie mit einer Position.
		 *
		 * @param ticketId Kennung des Tickets.
		 * @param targetColumnId Zielspalte.
		 * @param beforeId Nachbar darüber oder null.
		 * @param afterId Nachbar darunter oder null.
		 */
		async moveTicket(
			ticketId: number,
			targetColumnId: number,
			beforeId: number | null,
			afterId: number | null,
		): Promise<void> {
			const ticket = this.tickets.get(ticketId)
			if (ticket === undefined || this.board === null) {
				return
			}

			this.moving++
			this.epoch++
			try {
				await moveTicketRequest(this.board.id, ticketId, ticket.version, {
					targetColumnId,
					beforeId,
					afterId,
				})

				// Neu laden statt lokal umsortieren: Der Server ordnet über die ungefilterte Liste.
				this.applyTickets(await fetchTickets(this.board.id, undefined, this.showArchived))
			} finally {
				this.moving--
			}
			this.retryRefresh()
		},

		/**
		 * Einen Vorgang als gelesen vermerken (#79) — der Punkt geht sofort aus.
		 *
		 * Optimistisch: Der Punkt verschwindet vor der Netzrunde; scheitert der
		 * Server, liefert das nächste `open()` den wahren Stand. Immer senden,
		 * auch ohne sichtbaren Punkt — sonst entstünde beim allerersten Öffnen
		 * nie ein Lesestand, und „seit deinem Blick geändert" bliebe für diesen
		 * Vorgang für immer aus (der Server erwartet ohnehin einen Upsert).
		 *
		 * @param ticketId Kennung des Vorgangs.
		 */
		async markRead(ticketId: number): Promise<void> {
			if (this.board === null) {
				return
			}

			if (this.changed[ticketId] === true) {
				this.epoch++
				// Neues Objekt für die Reaktivität, wie bei den Maps.
				const next = { ...this.changed }
				delete next[ticketId]
				this.changed = next
			}

			try {
				await markTicketRead(this.board.id, ticketId)
			} catch {
				// Kein Rückgängig: Beim nächsten Laden gewinnt der Server. Ein
				// Fehler beim „gelesen" ist kein Grund, den Nutzer zu stören.
			}
		},

		// Nur die Vorgänge neu, nicht das ganze Board; eine überholte Antwort wird verworfen.
		async setShowArchived(an: boolean): Promise<void> {
			const board = this.board
			if (board === null) {
				this.showArchived = an
				return
			}
			const vorher = this.showArchived
			this.showArchived = an
			try {
				const liste = await fetchTickets(board.id, undefined, an)
				if (this.showArchived === an && this.board?.id === board.id) {
					this.applyTickets(liste)
				}
			} catch (e) {
				if (this.showArchived === an) {
					this.showArchived = vorher
				}
				showFailure(e, t('projektwerk', 'Archivierte Vorgänge konnten nicht geladen werden'))
			}
		},

		/**
		 * Ein einzelnes Ticket durch den Stand vom Server ersetzen.
		 *
		 * Kein Neuladen der ganzen Liste. Hat der Server die Spalte gewechselt
		 * (Abschließen schiebt in die Endspalte), wandert das Ticket ans Ende der
		 * neuen Spalte, so wie der Server es einsortiert hat.
		 *
		 * Das Ticket bleibt danach sichtbar, auch wenn es gerade verborgener
		 * wurde — wer die Sichtbarkeit ändern darf, gehört nach §7 zur
		 * besitzenden Seite und behält den Zugriff in jeder der drei Stufen.
		 *
		 * @param ticket Der neue Stand.
		 */
		replaceTicket(ticket: Ticket): void {
			this.epoch++
			const previous = this.tickets.get(ticket.id)
			// Ohne Schalter verlässt ein archivierter Vorgang das Board; in der Liste bleibt er für ein offenes Detail.
			if (!this.showArchived && ticket.archivedAt) {
				const order = new Map(this.columnOrder)
				order.set(ticket.columnId, (order.get(ticket.columnId) ?? []).filter((id) => id !== ticket.id))
				if (previous !== undefined && previous.columnId !== ticket.columnId) {
					order.set(previous.columnId, (order.get(previous.columnId) ?? []).filter((id) => id !== ticket.id))
				}
				this.columnOrder = order
			}
			// Neue Map statt Mutation: Pinia verfolgt bei einer Map die Identität,
			// nicht die Einträge — ein `set()` allein löste kein Neuzeichnen aus.
			const next = new Map(this.tickets)
			next.set(ticket.id, ticket)
			this.tickets = next

			if (previous !== undefined && previous.columnId !== ticket.columnId && (this.showArchived || !ticket.archivedAt)) {
				const order = new Map(this.columnOrder)
				order.set(previous.columnId, (order.get(previous.columnId) ?? []).filter((id) => id !== ticket.id))
				order.set(ticket.columnId, [...(order.get(ticket.columnId) ?? []), ticket.id])
				this.columnOrder = order
			} else if ((this.showArchived || !ticket.archivedAt) && !(this.columnOrder.get(ticket.columnId) ?? []).includes(ticket.id)) {
				// Zurückgeholt oder wieder geöffnet: Der Vorgang kehrt auf das Board zurück.
				const order = new Map(this.columnOrder)
				order.set(ticket.columnId, [...(order.get(ticket.columnId) ?? []), ticket.id])
				this.columnOrder = order
			}
		},

		/**
		 * Einen neuen Vorgang ans Ende seiner Spalte setzen, wie der Server ihn einsortiert.
		 *
		 * @param ticket Der neue Vorgang.
		 */
		addTicket(ticket: Ticket): void {
			this.epoch++
			if (this.tickets.has(ticket.id)) {
				this.replaceTicket(ticket)
				return
			}
			const next = new Map(this.tickets)
			next.set(ticket.id, ticket)
			this.tickets = next
			if (ticket.archivedAt && !this.showArchived) {
				return
			}
			const order = new Map(this.columnOrder)
			order.set(ticket.columnId, [...(order.get(ticket.columnId) ?? []), ticket.id])
			this.columnOrder = order
		},

		/**
		 * Einen Vorgang samt Zählern aus seiner Detailantwort übernehmen, statt das ganze Board neu zu laden.
		 *
		 * @param detail Die Antwort von `ticket#show`.
		 */
		applyDetail(detail: TicketDetail): void {
			const id = detail.ticket.id
			this.addTicket(detail.ticket)
			if (this.counts !== null) {
				this.counts = {
					comments: { ...this.counts.comments, [id]: detail.comments.length + (detail.hidden?.comments ?? 0) },
					steps: { ...this.counts.steps, [id]: detail.steps.length },
					stepsDone: { ...this.counts.stepsDone, [id]: detail.steps.filter((step) => step.done).length },
					attachments: { ...this.counts.attachments, [id]: detail.attachments.length + (detail.hidden?.attachments ?? 0) },
					collaborators: { ...this.counts.collaborators, [id]: detail.collaborators.length },
				}
			}
			const waiting = { ...this.waiting }
			if (detail.waiting === null) {
				delete waiting[id]
			} else {
				waiting[id] = detail.waiting
			}
			this.waiting = waiting
			this.stepTitles = { ...this.stepTitles, [id]: detail.steps.map((step) => step.title) }
		},

		/**
		 * @param list Tickets und Zähler vom Server.
		 */
		applyTickets(list: TicketList): void {
			this.epoch++
			this.tickets = new Map(list.tickets.map((ticket) => [ticket.id, ticket]))
			this.counts = list.counts
			// Gerechnet, nie gespeichert — kommt mit derselben Antwort wie die
			// Tickets, aus denselben Schritten wie die Zähler.
			this.waiting = list.waiting ?? {}
			// „Seit deinem Blick geändert" (#79) — kommt mit derselben Antwort.
			this.changed = list.changed ?? {}
			this.stepTitles = list.stepTitles ?? {}

			const order = new Map<number, number[]>()
			for (const column of this.columns) {
				order.set(column.id, [])
			}
			for (const ticket of list.tickets) {
				order.get(ticket.columnId)?.push(ticket.id)
			}
			this.columnOrder = order
		},

		/**
		 * Die Tickets einer Spalte, in Serverreihenfolge.
		 *
		 * Der Filter „Nur wartend" greift hier und nicht in einer eigenen
		 * Abfrage: Der Zustand liegt **quer** zu den Spalten, und eine zweite
		 * Abfrage wäre ein zweiter Ort, an dem die Sichtbarkeit stimmen müsste.
		 * Dasselbe gilt für das Ausblenden älterer Erledigter (#59).
		 *
		 * **Die beiden schließen einander aus, und das ist kein Zufall:** Ein
		 * geschlossener Vorgang wartet nie (E8). Ist „Nur wartend" an, ist
		 * ohnehin nichts Geschlossenes übrig, das man ausblenden könnte.
		 *
		 * **Bei aktiver Suche wird ebenfalls nichts eingeklappt** (#373): Wer
		 * einen alten erledigten Vorgang sucht, fände ihn sonst nicht. Suche und
		 * „Nur wartend" gelten zusammen.
		 *
		 * @param columnId Kennung der Spalte.
		 */
		ticketsIn(columnId: number): Ticket[] {
			const inColumn = this.visibleIn(columnId)
			const terms = this.searchTerms

			if (this.onlyWaiting || terms.length > 0) {
				return inColumn.filter((ticket) => (!this.onlyWaiting || this.waiting[ticket.id] !== undefined)
					&& this.matchesSearch(ticket, terms))
			}

			return this.expandedColumns.includes(columnId)
				? inColumn
				: this.withoutOlderClosed(inColumn)
		},

		/**
		 * Ob ein Vorgang alle Suchbegriffe trägt (#373).
		 *
		 * Durchsucht werden Titel, Beschreibung, der Name der zuständigen Person
		 * und die Titel der Arbeitsschritte. Die Nummer zählt nur exakt, mit oder
		 * ohne `#`: „4" soll nicht jeden Vorgang mit einer 4 in der Nummer treffen.
		 *
		 * @param ticket Der Vorgang.
		 * @param terms Die Suchbegriffe aus `searchTerms`.
		 */
		matchesSearch(ticket: Ticket, terms: string[]): boolean {
			if (terms.length === 0) {
				return true
			}

			const text = [
				ticket.title,
				ticket.description ?? '',
				this.nameOf(ticket.responsibleUserId),
				...(this.stepTitles[ticket.id] ?? []),
			].join('\n').toLocaleLowerCase()

			return terms.every((term) => text.includes(term)
				|| term.replace(/^#/, '') === String(ticket.number))
		},

		/**
		 * Alles, was dieser Betrachter in der Spalte sehen darf — ungefiltert
		 * durch die Zustände der Ansicht.
		 *
		 * Grundlage sowohl für `ticketsIn()` als auch für
		 * `hiddenClosedCount()`. „Ungefiltert" heißt hier ausdrücklich
		 * **nicht** „an der Sichtbarkeitsregel vorbei": Die Menge kommt aus
		 * `columnOrder`, und die stammt aus der bereits gefilterten Antwort des
		 * Servers.
		 *
		 * @param columnId Kennung der Spalte.
		 */
		visibleIn(columnId: number): Ticket[] {
			return (this.columnOrder.get(columnId) ?? [])
				.map((id) => this.tickets.get(id))
				.filter((t): t is Ticket => t !== undefined)
		},

		/**
		 * Von den geschlossenen Vorgängen bleiben die zuletzt geschlossenen
		 * `CLOSED_TAIL` stehen — offene sind nie betroffen.
		 *
		 * **Anzahl statt Alter.** Unbedienbar macht ein Board die Menge der
		 * Erledigten, nicht ihr Alter; eine Zeitgrenze verhielte sich
		 * ausgerechnet an den beiden Enden falsch, die sie beheben soll. Auf
		 * einem vielbeschäftigten Board wären zweihundert Vorgänge aus drei
		 * Wochen alle jünger als die Grenze und die Spalte liefe trotzdem über;
		 * auf einem ruhigen verschwänden die drei Erledigten vom Frühjahr,
		 * obwohl sie niemanden stören. Die Anzahl regelt sich von selbst.
		 *
		 * **Gerechnet wird je Betrachter auf der gefilterten Menge** — „die
		 * letzten zehn, *die du siehst*". Das ist bewusst die **umgekehrte**
		 * Entscheidung zu §3.8, wo Positionen aus der ungefilterten Liste
		 * stammen: Positionen müssen für alle gleich sein, sonst sähen zwei
		 * Personen dieselbe Spalte verschieden sortiert. Hier geht es darum, was
		 * **dieser** Betrachter überblickt, und ein Zähler über die ungefilterte
		 * Menge wäre genau das Leck aus §5.8.
		 *
		 * **Ohne den Aufklappzustand.** Die Frage „was würde eingeklappt
		 * wegfallen" muss sich auch dann beantworten lassen, wenn die Spalte
		 * gerade offen steht — sonst weiß niemand, ob der Umschalter überhaupt
		 * etwas zu tun hätte.
		 *
		 * @param inColumn Die sichtbaren Vorgänge der Spalte, in Serverreihenfolge.
		 */
		withoutOlderClosed(inColumn: Ticket[]): Ticket[] {
			// Wer Archivierte einblendet, will sie sehen; sie zählen nicht gegen die zuletzt geschlossenen.
			const closed = inColumn.filter((ticket) => ticket.closedAt !== null && !ticket.archivedAt)
			if (closed.length <= CLOSED_TAIL) {
				return inColumn
			}

			// Nach Schliessdatum, das jüngste zuerst; bei gleichem Datum
			// entscheidet die höhere Kennung. Ohne diesen zweiten Schlüssel
			// wäre die Auswahl bei gleichzeitig geschlossenen Vorgängen von der
			// Sortierstabilität abhängig — und damit vom Browser.
			//
			// **Der Zeitpunkt wird einmal je Vorgang ausgerechnet, nicht bei
			// jedem Vergleich.** Ein Zeichenvergleich auf `closedAt` wäre
			// schneller, aber nur dann chronologisch, wenn alle Werte denselben
			// Zeitzonenversatz tragen: ATOM schreibt ihn mit, und
			// `…T02:30:00+02:00` steht als Zeichenkette vor `…T02:30:00+01:00`,
			// obwohl es später liegt. Nextcloud läuft zwar auf UTC
			// (`base.php`: `date_default_timezone_set('UTC')`), aber eine
			// Sortierung, die an dieser Einstellung hängt, ist eine Kopplung,
			// die niemand sieht. Ein `Date.parse()` je Vorgang ist billiger als
			// ein Vergleich je Paar und braucht die Annahme nicht.
			const geschlossenAm = new Map(closed.map((ticket) => [ticket.id, Date.parse(ticket.closedAt ?? '')]))

			const keep = new Set(closed
				.sort((a, b) => (geschlossenAm.get(b.id) ?? 0) - (geschlossenAm.get(a.id) ?? 0) || b.id - a.id)
				.slice(0, CLOSED_TAIL)
				.map((ticket) => ticket.id))

			// Die Reihenfolge bleibt die der Spalte, nicht die des Schliessens:
			// Ausgewählt wird nach Datum, angezeigt wird nach Position.
			return inColumn.filter((ticket) => ticket.closedAt === null || Boolean(ticket.archivedAt) || keep.has(ticket.id))
		},

		/**
		 * Wie viele Vorgänge das Einklappen zurückhielte — **unabhängig davon,
		 * ob die Spalte gerade offen steht**.
		 *
		 * Das ist die Frage, an der der Umschalter hängt: Gibt es überhaupt
		 * etwas zu klappen? Ohne sie stünde über einer leeren Spalte ein Knopf
		 * „Ältere wieder ausblenden", der nichts tut.
		 *
		 * Als **Differenz** derselben Rechnung, nicht als eigene Bedingung: Ein
		 * Zähler mit eigener Regel wäre der zweite Ort, an dem sie stimmen
		 * müsste — und §5.8 nennt Zähler ausdrücklich.
		 *
		 * @param columnId Kennung der Spalte.
		 */
		collapsibleCount(columnId: number): number {
			// Bei „Nur wartend" ist nichts Geschlossenes in der Menge; ein
			// Angebot „12 ältere anzeigen" führte dann ins Leere. Bei der Suche
			// (#373) sind die älteren schon drin.
			if (this.onlyWaiting || this.searchTerms.length > 0) {
				return 0
			}

			const inColumn = this.visibleIn(columnId)

			return inColumn.length - this.withoutOlderClosed(inColumn).length
		},

		/**
		 * Wie viele Vorgänge die Spalte **gerade** zurückhält — null, solange
		 * sie aufgeklappt ist.
		 *
		 * @param columnId Kennung der Spalte.
		 */
		hiddenClosedCount(columnId: number): number {
			return this.expandedColumns.includes(columnId) ? 0 : this.collapsibleCount(columnId)
		},

		/**
		 * Ältere Erledigte einer Spalte aufklappen oder wieder einklappen.
		 *
		 * Ein Zustand der **Ansicht**, keine zweite Abfrageform: Die Vorgänge
		 * sind längst da, sie werden nur nicht gezeigt.
		 *
		 * @param columnId Kennung der Spalte.
		 */
		toggleOlder(columnId: number): void {
			// Neues Array statt `push`/`splice`: Dieselbe Vorsicht wie bei den
			// Maps oben — sonst bleibt das Neuzeichnen aus.
			this.expandedColumns = this.expandedColumns.includes(columnId)
				? this.expandedColumns.filter((id) => id !== columnId)
				: [...this.expandedColumns, columnId]
		},
	},
})
