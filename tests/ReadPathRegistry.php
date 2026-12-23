<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests;

/**
 * Das Verzeichnis aller Lesepfade — die gemeinsame Sprache von Leak-Matrix und
 * Vollstaendigkeitstest.
 *
 * Die Liste ist **von Hand gepflegt**, und das ist der Punkt. Wuerde sie per
 * Reflexion erzeugt, waere sie immer vollstaendig und wuerde nie zubeissen: Ein
 * neuer Lesepfad stuende sofort drin, ohne dass jemand eine Erwartung dazu
 * formuliert haette. Stattdessen erzeugt der Vollstaendigkeitstest die Liste
 * mechanisch und **vergleicht** sie mit dieser — ein nicht eingetragener
 * Lesepfad laesst ihn fallen.
 *
 * Diese Datei haengt bewusst an **keiner** OCP-Klasse. Sie wird sowohl von der
 * containerfreien Unit-Suite als auch von der DB-gestuetzten Integrationssuite
 * geladen.
 */
final class ReadPathRegistry {

	/**
	 * Jede oeffentliche Lesemethode in `lib/Db/`, die die Leak-Matrix faehrt.
	 *
	 * Schluessel ist `KurzerKlassenname::methode` der **konkreten** Klasse, auch
	 * wenn die Methode geerbt ist: Jeder der vier Kinder-Mapper muss einzeln in
	 * der Matrix stehen. Eine Erwartung an `TicketChildMapper` waere eine
	 * Erwartung an niemanden.
	 *
	 * @var string[]
	 */
	public const MAPPER_PATHS = [
		// Die vier Ticket-Lesepfade. Jeder beginnt mit dem Kontext und laeuft
		// ueber TicketScope (§3.1).
		'TicketMapper::findVisibleInBoard',
		'TicketMapper::findVisible',
		// Dieselbe Einzelabfrage über die Vorgangsnummer (MCP `get_ticket`).
		'TicketMapper::findVisibleByNumber',
		// Abhaengigkeiten (#346): der Partner laeuft durch dieselbe Sichtbarkeitsregel, nicht das Paar.
		'TicketMapper::findVisibleDependencies',
		'TicketMapper::findVisibleDependents',
		'TicketMapper::findVisibleAcrossBoards',
		// Der Ueberblick (#76) — **alles Sichtbare** ueber alle Boards, nicht
		// nur das eigene. Die breiteste Menge der Matrix: Jeder andere Pfad
		// engt zusaetzlich ein, dieser allein ueber die Sichtbarkeitsregel.
		// Die Erwartung dazu ist `testOverviewEndpointMatchesTheVisibleSetAcrossBoards`.
		'TicketMapper::findVisibleAcrossBoardsAll',
		// „Meine Arbeitsschritte" — dieselbe Regel, andere Menge als
		// `findVisibleAcrossBoards`: Ein Schritt kann mir an einem Vorgang
		// gehoeren, an dem ich weder verantwortlich noch mitarbeitend bin.
		// Die Erwartung dazu ist `testMyStepsNeverWidensBeyondTheVisibleSet`.
		'TicketMapper::findVisibleWithMyOpenSteps',
		// Der Deep-Link kennt nur die Ticketnummer, kein Board — deshalb ohne
		// Board-Einschraenkung, aber ueber dieselbe Regel.
		'TicketMapper::findVisibleAnywhere',
		// Dieselbe Regel, auch für gelöschte Vorgänge; nur für Meldungen.
		'TicketMapper::findVisibleForReport',
		// Suche und Smart Picker (#419): boardübergreifend wie der Deep-Link, über dieselbe Regel.
		'TicketMapper::findVisibleMatching',
		'TicketMapper::countVisibleMatching',
		// Der Wiederherstell-Abruf (#167). Der **einzige** Ticket-Lesepfad, der
		// bewusst am Sichtbarkeits-Scope vorbeigeht: Er joint nicht auf die
		// Mitgliedschaft — sonst faende er das Geloeschte nie wieder — und filtert
		// das Deleted-Flag nicht. Statt der Sichtbarkeitsregel traegt er eine
		// engere, andere Bedingung: **Board + eigene Rolle**. Eine interne Person
		// stellt jeden intern erzeugten Vorgang ihres Boards wieder her, die
		// Kundenseite nur ihre eigenen. Die Mitgliedschaftsgrenze sitzt eine
		// Schicht hoeher (BoardAccess), nicht in diesem Finder. Die Erwartung
		// dazu ist `testRestoreLookupIsScopedToBoardAndOwningRole`.
		'TicketMapper::findForRestore',
		'TicketMapper::countVisibleInBoard',
		// Liest ungefiltert (§3.8) und ist deshalb der einzige Pfad, dessen
		// Erwartung lautet: fuer jeden Betrachter derselbe Wert.
		'TicketMapper::findLastPositionInColumn',
		// Ungefiltert wie die Position: Erwartung ist derselbe Wert fuer jeden Betrachter.
		'TicketMapper::countLiveInBoard',
		// Erledigt-Zaehler je Board fuers Dashboard (#226), sichtbarkeits-
		// gefiltert ueber dieselbe `scopedQuery` wie jede andere Ticketmenge und
		// auf die uebergebenen (aktiven) Boards eingeschraenkt. Die Erwartung
		// dazu ist `testOverviewEndpointMatchesTheVisibleSetAcrossBoards`.
		'TicketMapper::countClosedByBoard',
		// Durchsatz-Zaehler je Zeitfenster fuers Dashboard (#226) — dieselbe
		// `scopedQuery`, auf die aktiven Boards beschraenkt; zaehlt nur, was der
		// Betrachter sehen darf. Erwartung: derselbe Overview-Test.
		'TicketMapper::countInWindow',
		// Die Tages-Zeitreihe fuer die Verlaufs-Kurven (#232) — die sichtbaren
		// Zeitstempel im Fenster, roh; dieselbe `scopedQuery` wie countInWindow,
		// inklusive Ausschluss verworfener bei closed_at. Fuer ein Nichtmitglied
		// leer; die Erwartung ist derselbe Overview-Test (die Reihen dort sind
		// eine flache Null-Reihe).
		'TicketMapper::findTimestampsInWindow',
		// Neu je Board seit einem Zeitpunkt (#232) — die Marke „N diese Woche"
		// an der Kachel. Sichtbarkeits-gefiltert und nach Board gruppiert; ein
		// Nichtmitglied bekommt eine leere Zuordnung. Erwartung: der Overview-Test.
		'TicketMapper::countNewByBoard',

		// Board, Mitglieder, Spalten. Nicht ticketgefiltert, aber
		// betrachterabhaengig — und damit ebenso eine Frage, die die Matrix
		// beantworten muss: Was sieht ein externes Mitglied hier?
		'BoardMapper::findForViewer',
		'BoardMapper::findAllForUser',
		// Die Projekt-Stammdaten (#246) — Org, Owner, Ordner, Chat. Wie
		// `BoardMapper::findForViewer` vertraut der Pfad dem Kontext allein; die
		// Mitgliedschaftsgrenze sitzt eine Schicht hoeher in `BoardAccess`. Die
		// Erwartung ist dieselbe: `testBoardMetadataPathsTrustTheContextAlone`.
		'ProjectMapper::findForViewer',
		// Projektname und Archiv-Stand fuer die Projektliste; folgt der Mitgliedschaft wie die Boardliste.
		'ProjectMapper::findAllForUser',
		'MemberMapper::findForBoard',
		// Dieselbe Frage ueber alle Projekte des Betrachters (#76). Der
		// Ueberblick loest Anzeigenamen auf, und bei ueber zwanzig Projekten
		// waere ein Aufruf je Board keine Loesung. Die Erwartung ist dieselbe
		// wie bei `findForBoard`, nur breiter: **nur die eigenen Projekte** —
		// eine Namensliste, die ein fremdes mitbringt, verriete dessen
		// Mitglieder namentlich.
		'MemberMapper::findForUserBoards',
		'ColumnMapper::findForBoard',
		// Die erste Spalte je Board fuers Dashboard (#226) — nicht
		// sichtbarkeits-gefiltert wie `findForBoard` (§5.1), aber ebenso auf die
		// uebergebenen Boards des Betrachters eingeschraenkt. Die Erwartung ist
		// dieselbe wie oben bei `countClosedByBoard`.
		'ColumnMapper::findFirstColumnByBoard',

		// Die Kinder — je Mapper Liste und Zaehler. Der Zaehler steht hier
		// gleichberechtigt neben der Liste, weil §5.8 ihn ausdruecklich
		// einschliesst: Ein Zaehler, der Verborgenes mitzaehlt, verraet dessen
		// Existenz genauso wie eine Zeile.
		'CommentMapper::findForTickets',
		'CommentMapper::countForTickets',
		// Der jüngste Kommentar je Vorgang (#79) — Grundlage für „geändert seit
		// deinem Blick". Wie die beiden darüber über die gefilterte Menge, und
		// mit derselben Erwartung: keine Zeile zu einem verborgenen Vorgang.
		'CommentMapper::findNewestForTickets',
		'CommentMapper::findForTicketsSince',
		'TicketLogMapper::findForTicketsSince',
		'StepMapper::findForTickets',
		'StepMapper::countForTickets',
		'AttachmentMapper::findForTickets',
		'AttachmentMapper::countForTickets',
		'FileLinkMapper::findForTickets',
		'FileLinkMapper::countForTickets',
		'TicketUserMapper::findForTickets',
		'TicketUserMapper::countForTickets',
		'TicketLogMapper::findForTickets',
		'TicketLogMapper::countForTickets',
		// Das Projekt-Protokoll: nur das Projekt des Betrachters; das Verwaltungsrecht prüft der Dienst.
		'ProjectLogMapper::findForProject',

		// **Zwei Lesepfade ohne Betrachter — und das ist die Erwartung.**
		//
		// Sie stehen hier wie jeder andere, aber die Matrix beantwortet fuer sie
		// eine andere Frage. „Was sieht die Kundenseite hier?" hat keinen Sinn:
		// Am Ende des Ausgangskorbs steht ein Hintergrundjob, am Ende der
		// Kanalschalter die Person selbst. Kein Board, keine Rolle, keine
		// Sichtbarkeit.
		//
		// Statt sie freizustellen, traegt die Matrix eine **Behauptung**:
		// `testTheseMappersNeverTakeAViewer` prueft, dass keine ihrer Methoden
		// einen ViewerContext annimmt. Wer spaeter eine betrachterabhaengige
		// Abfrage nachtraegt, macht den Test rot — und muss dann eine echte
		// Erwartung formulieren.
		//
		// Der Unterschied zu einer Ausnahmeliste: Eine Ausnahme sagt „hier gilt
		// die Regel nicht". Das hier sagt „hier gilt sie, und zwar so".
		'MailOutboxMapper::findRetryable',
		// Der Antwort-Anker (#287): findet die Ausgangszeile zu einem Token, für
		// den Einlese-Job. Kein Betrachter (Token statt ViewerContext) — die
		// Deckung ist wie bei findRetryable strukturell über VIEWERLESS_MAPPERS.
		'MailOutboxMapper::findByReplyToken',
		// Die Stundengrenze zählt Zeilen eines Paars aus Auslöser und Empfänger, ohne Betrachter.
		'MailOutboxMapper::countFromActorToRecipientSince',
		// `NotifyPrefMapper::isEnabled()` steht hier bewusst **nicht**: Es fragt
		// die Datenbank nicht selbst, sondern ruft `findForUser()` auf. Der
		// Lesepfad ist der eine darunter; ein zweiter Eintrag waere eine
		// Erwartung an eine Abfrage, die es nicht gibt.
		'NotifyPrefMapper::findForUser',
		// Der Lesestand je Person (#79) — dieselbe Art Pfad wie die Kanalschalter:
		// Der erste Parameter ist eine Benutzerkennung, und die ist die Grenze.
		// Eine Person liest nur ihre eigenen Stände. Deshalb ebenfalls in
		// VIEWERLESS_MAPPERS; die Erwartung ist `testReadStateIsScopedToItsOwner`.
		'TicketReadMapper::findSeenForTickets',
		// Die Kennung je Anlage (#400): Grenze ist die Benutzerkennung wie beim Lesestand.
		'IdemKeyMapper::findForUser',
		// Die eigene Blockierliste: Grenze ist die Benutzerkennung.
		'BlockMapper::findForUser',
		// Meldungen: Der Mapper grenzt auf das Projekt ein, das Recht prüft der ReportService. Die Erwartungen
		// stehen in der Matrix und in ModerationTest (Verwaltung, Administration, fremdes Projekt, Kundenseite).
		'ReportMapper::findForManagers',
		'ReportMapper::findOneForManagers',
		'ReportMapper::findForAdmins',
		'ReportMapper::findOpenForAnyManager',
		'ReportMapper::findOpenDuplicate',
		'ReportMapper::findReportedBy',
	];

	/**
	 * Die Mapper aus {@see MAPPER_PATHS}, deren Erwartung strukturell ist statt
	 * datenbezogen.
	 *
	 * Siehe die Begruendung bei den Eintraegen selbst. Diese Liste ist der
	 * Eingang fuer `testTheseMappersNeverTakeAViewer`.
	 *
	 * @var string[] Kurze Klassennamen aus `lib/Db/`
	 */
	public const VIEWERLESS_MAPPERS = [
		'MailOutboxMapper',
		'NotifyPrefMapper',
		// Der Lesestand (#79): Seine Methoden nehmen eine Benutzerkennung, nie
		// einen ViewerContext — genau das ist die Grenze. `findSeenForTickets`
		// liefert nur die eigenen Stände.
		'TicketReadMapper',
		'IdemKeyMapper',
		'BlockMapper',
	];

	/**
	 * Lese-Routen aus `appinfo/routes.php`, die die Matrix faehrt.
	 *
	 * Jede GET-Route steht hier oder in {@see ROUTES_WITHOUT_DATA}; der
	 * Vollstaendigkeitstest laesst jede andere fallen. Was hier steht, wird von
	 * der Leak-Matrix mit **jedem** Betrachter gefahren.
	 *
	 * Der Unterschied zu {@see MAPPER_PATHS} ist nicht bloss die Ebene: Am
	 * Endpunkt greift zusaetzlich `BoardAccess`. Ein Nichtmitglied bekommt hier
	 * 404 — und nicht bloss eine leere Menge wie beim Mapper mit selbst
	 * gebautem Kontext.
	 *
	 * @var string[] Routennamen in der Schreibweise aus routes.php
	 */
	public const ROUTE_PATHS = [
		'board#index',
		'board#show',
		// Die einzige Leseroute ohne Board im Pfad. Gerade deshalb steht sie
		// hier: Wo kein `BoardAccess` davor haengt, traegt die Regel im JOIN
		// allein — und ein Nichtmitglied bekommt kein 404, sondern zwei leere
		// Listen. Der Unterschied gehoert belegt.
		'task#index',
		// Der zweite Lesepfad ohne Board im Pfad, und der breiteste ueberhaupt:
		// Der Ueberblick liefert **alles Sichtbare** ueber alle Projekte, nicht
		// nur das eigene. Gerade deshalb gehoert er in die Matrix — was hier
		// durchscheint, scheint auf der Startseite durch.
		'overview#index',
		// Mobile Schnittstelle: Suche, Ungelesen-Zähler und Anhang-Download laufen durch
		// dieselbe Sichtbarkeitsregel; die Erwartungen stehen in der Matrix.
		'search#index',
		'unread#index',
		'attachment#download',
		'ticket#index',
		'ticket#show',
		'ticket#history',
		// Liefert zwar nur die Vue-Huelle, aber der Initial State darin
		// beantwortet die Frage „darfst du diesen Vorgang sehen" — und damit
		// gehoert die Route in die Matrix und nicht unter ROUTES_WITHOUT_DATA.
		'deepLink#ticket',
		// Liefert keine Schritte, sondern die Antwort auf „wem darf ich hier
		// etwas geben" — und die folgt aus der Sichtbarkeitsregel.
		'step#assignable',
		// Dieselbe Frage fuer einen noch nicht angelegten Vorgang (#146): „wem
		// darf ich hier gleich die Zustaendigkeit geben". Folgt derselben
		// Sichtbarkeitsregel, gegen einen gedachten Vorgang des Betrachters.
		'step#assignableForNew',
		// Liefert Nextcloud-Konten, keine Projektdaten — aber es ist ein
		// Lesepfad mit Rechtepruefung, und die gehoert in die Matrix.
		'memberSearch#search',
		// Die bezifferte Vorschau vorm Entfernen eines Mitglieds (§5.29). Zaehlt
		// nur die privaten Vorgaenge der Zielperson und steht nur Verwaltern
		// offen — dieselbe Rechtegrenze wie die Kontensuche, deshalb ebenfalls in
		// der Matrix. Erwartung: `testRemovalImpactRefusesEveryoneWithoutManagementRights`.
		'settings#memberRemovalImpact',
		'settings#projectLog',
		// **Kein Board im Pfad — und trotzdem in der Matrix.** Die Route
		// liefert keine Projektdaten, sondern die eigenen Kanalschalter. Die
		// Erwartung ist deshalb eine andere als sonst und trotzdem eine echte:
		// Jeder Betrachter sieht **nur seine eigenen** Schalter, nie fremde.
		// Sie hier wegzulassen hiesse, eine Leseroute ohne Erwartung zu haben —
		// genau das, was der Vollstaendigkeitstest verhindert.
		'notifyPref#index',
		// Derselbe Fall (#184): der eigene Ordner fuer private Anhaenge, kein
		// Board im Pfad. Die Grenze ist die Benutzerkennung aus der Sitzung —
		// jeder sieht nur seinen eigenen Pfad. Erwartung:
		// `testThePrivateFolderPathIsScopedToItsOwner`.
		'privateFolder#index',
		// Und derselbe Fall (#12): ob die eigene Person einen GitHub-Token
		// hinterlegt hat. Kein Board im Pfad, die Grenze ist die Sitzung — und
		// der Endpunkt liefert nie den Token, nur das `present`-Flag der eigenen
		// Person. Erwartung: `testTheGithubTokenPresenceIsScopedToItsOwner`.
		'githubToken#index',
		// Nur die eigene Blockierliste, und Meldungen nur für die Projektverwaltung.
		'block#index',
		'report#index',
	];

	/**
	 * GET-Routen, die **keine** fachlichen Daten ausliefern und deshalb nicht in
	 * der Matrix stehen.
	 *
	 * Eine Ausnahme braucht einen Grund, und der Grund steht hier — nicht in
	 * einem Commit-Kommentar. Wer eine Route hier eintraegt, ohne dass der Grund
	 * traegt, tut das sichtbar.
	 *
	 * @var array<string, string> Routenname => Begruendung
	 */
	public const ROUTES_WITHOUT_DATA = [
		'page#index' => 'Liefert die Vue-Huelle aus, keine Ticketdaten. '
			. 'Alle Daten kommen ueber die API-Routen, die einzeln registriert sind.',
		// Die Repo-Auswahl (#196) liefert **externe GitHub-Repo-Namen**, keine
		// ProjektWerk-Daten — Board, Rolle und Sichtbarkeit spielen hier keine
		// Rolle. Die Grenze ist der Token der Sitzung (jeder sieht nur, was sein
		// eigener Token freigibt, kein userId im Pfad); ein Leak-Vektor auf
		// fremde Projekt-/Vorgangsdaten existiert nicht. Gegen echtes GitHub
		// laesst sich die Route zudem nicht integrationstesten.
		'githubToken#repos' => 'Liefert externe GitHub-Repo-Namen (keine ProjektWerk-Daten), '
			. 'token-scoped an die Sitzung. Kein Zugriff auf Board-/Vorgangsdaten.',
		// Das Antwort-Postfach (#286) ist Instanz-Konfiguration, kein Lesepfad auf
		// Projektdaten: Die Route ist admin-only (kein #[NoAdminRequired]) und
		// gibt die IMAP-Einstellungen OHNE Passwort heraus. Board, Rolle und
		// Sichtbarkeit spielen keine Rolle; ein Leak-Vektor auf Vorgangsdaten
		// existiert nicht.
		'replyMailbox#config' => 'Instanz-weite IMAP-Einstellungen (admin-only, ohne Passwort), '
			. 'keine Board-/Vorgangsdaten.',
		'aiAccess#show' => 'Instanz-weite KI-Einstellungen und Zugriffsliste (admin-only), keine Board-/Vorgangsdaten.',
		'mcpKey#index' => 'Liefert nur die eigenen App-Schlüssel der Person (ohne Hash) und Instanz-Schalter, '
			. 'keine Board-/Vorgangsdaten.',
		'moderation#show' => 'Admin-only: Grund, Anmerkung und Personen der Meldungen ohne zuständige Projektverwaltung, '
			. 'ohne Vorgang und Inhalt, und die Wortsperre. Die Erwartung steht in ModerationTest.',
		'license#show' => 'Lizenzstand der Instanz (admin-only), keine Board-/Vorgangsdaten.',
		'mobileLicense#status' => 'Liefert nur den eigenen Handy-Freigabestand der angemeldeten Person (Zustand, Ablauf), '
			. 'kein userId im Pfad, keine Board-/Vorgangsdaten.',
		// Das „Was ist neu?"-Fenster (#315) liest allein die ausgelieferte
		// whatsnew.json und die Nutzer-Marke (`whatsnew_last_seen`). Kein Mapper,
		// kein Board im Pfad, keine Rolle: Ein Leak-Vektor auf Vorgangsdaten
		// existiert nicht. Der Gast-Riegel sitzt im WhatsNewService.
		'whatsNew#index' => 'Liest nur die ausgelieferte whatsnew.json und die Nutzer-Marke, '
			. 'keine Board-/Vorgangsdaten.',
		// Das Archiv (#329) liest denselben Katalog wie #index, nur ungefiltert
		// und ohne die Marke zu beruehren — derselbe Leak-freie Pfad.
		'whatsNew#all' => 'Liest nur die ausgelieferte whatsnew.json (alle Versionen), '
			. 'keine Board-/Vorgangsdaten.',
		// Der MCP-Endpunkt liest per POST; seine Lesepfade stehen in MCP_TOOLS.
		'mcp#methodNotAllowed' => 'Antwortet nur 404/405 (GET/DELETE gibt es am MCP-Endpunkt nicht), '
			. 'keine Board-/Vorgangsdaten.',
		'mcpMetadata#protectedResource' => 'RFC-9728-Metadaten (Endpunkt-URL, Autorisierungsserver), '
			. 'instanzweit und ohne Board-/Vorgangsdaten.',
	];

	/**
	 * Die lesenden MCP-Werkzeuge. Sie laufen per POST und entgehen damit dem Routen-Waechter;
	 * die Leak-Matrix vergleicht jedes mit seinem REST-Zwilling.
	 *
	 * @var string[]
	 */
	public const MCP_TOOLS = [
		'list_boards',
		'list_columns',
		'list_tickets',
		'get_ticket',
		'list_members',
		'search_tickets',
		'list_activity',
	];

	/**
	 * Namenspraefixe, an denen der Vollstaendigkeitstest eine Lesemethode
	 * erkennt.
	 *
	 * Bewusst grosszuegig: Lieber eine Schreibmethode faelschlich als Lesepfad
	 * einsortieren — dann muss jemand sie eintragen oder ausnehmen — als einen
	 * Lesepfad uebersehen. Der teure Fehler ist die Luecke, nicht der Fehlalarm.
	 *
	 * @var string[]
	 */
	public const READ_METHOD_PREFIXES = ['find', 'count', 'get', 'search', 'list', 'fetch'];
}
