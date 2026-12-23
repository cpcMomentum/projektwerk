<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		// Jede GET-Route hier muss in tests/ReadPathRegistry.php stehen —
		// entweder in ROUTE_PATHS mit einer Erwartung je Betrachter in der
		// Leak-Matrix, oder in ROUTES_WITHOUT_DATA mit Begruendung. Der
		// Vollstaendigkeitstest laesst jede nicht registrierte Route fallen.
		['name' => 'board#index', 'url' => '/api/v1/boards', 'verb' => 'GET'],
		['name' => 'board#show', 'url' => '/api/v1/boards/{boardId}', 'verb' => 'GET'],
		['name' => 'board#setPin', 'url' => '/api/v1/boards/{boardId}/pin', 'verb' => 'PUT'],

		// „Meine Aufgaben" — die einzige GET-Route ohne Board im Pfad. Sie
		// gehoert zu allen Projekten, und die Rolle bildet `TicketScope` je
		// Board ueber den Verbund auf `pwerk_members`. Steht in der
		// Leak-Matrix wie jede andere Leseroute.
		['name' => 'task#index', 'url' => '/api/v1/tasks', 'verb' => 'GET'],
		// Der Einstieg (#76). Wie `task#index` ohne Board im Pfad — die Ansicht
		// gehoert zu allen Projekten, nicht zu einem.
		['name' => 'overview#index', 'url' => '/api/v1/overview', 'verb' => 'GET'],
		// Mobile Schnittstelle (docs/mobile-api.md): Suche, Ungelesen-Zähler und
		// Anhang-Download. Alle drei laufen durch die Sichtbarkeitsregel und
		// stehen in der Leak-Matrix.
		['name' => 'search#index', 'url' => '/api/v1/search', 'verb' => 'GET'],
		['name' => 'unread#index', 'url' => '/api/v1/unread', 'verb' => 'GET'],

		['name' => 'ticket#index', 'url' => '/api/v1/boards/{boardId}/tickets', 'verb' => 'GET'],
		['name' => 'ticket#show', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}', 'verb' => 'GET'],
		['name' => 'ticket#create', 'url' => '/api/v1/boards/{boardId}/tickets', 'verb' => 'POST'],
		['name' => 'ticket#update', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}', 'verb' => 'PATCH'],
		['name' => 'ticket#read', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/read', 'verb' => 'POST'],
		['name' => 'ticket#history', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/history', 'verb' => 'GET'],
		// Verschieben und Sichtbarkeit sind eigene Wege, keine Felder im
		// PATCH: Beide haben eigene Regeln (Nachbar-IDs bzw. die besitzende
		// Seite), und ein Sammel-Update waere die Stelle, an der die Regel beim
		// naechsten Feld vergessen wird.
		// Weiches Loeschen: setzt `deleted_at`, das TicketScope aus jeder
		// Abfrage nimmt. Kein Papierkorb in der App — Wiederherstellen per occ.
		['name' => 'ticket#destroy', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}', 'verb' => 'DELETE'],
		// Wiederherstellen (#167, Undo): das Gegenstueck zu destroy. Setzt
		// `deleted_at` zurueck auf null; ohne `version`, weil idempotent.
		['name' => 'ticket#restore', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/restore', 'verb' => 'POST'],
		['name' => 'ticket#move', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/move', 'verb' => 'POST'],
		// Abhängigkeiten (#346): Schreibwege; gelesen werden sie über ticket#show.
		['name' => 'ticket#addDependency', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/dependencies', 'verb' => 'POST'],
		['name' => 'ticket#removeDependency', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/dependencies/{dependsOnId}', 'verb' => 'DELETE'],
		['name' => 'ticket#visibility', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/visibility', 'verb' => 'PUT'],
		// GitHub-Überführung (#12, Stufe 1) — einseitig „Vorgang → Issue". Ein
		// Schreibweg, deshalb POST und nicht in der Leak-Matrix (die faehrt nur
		// GET-Routen).
		['name' => 'ticket#transferToGithub', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/github', 'verb' => 'POST'],

		// Arbeitsschritte. Gelesen werden sie ueber ticket#index und
		// ticket#show, aus derselben gefilterten Ticketmenge — deshalb stehen
		// hier nur Schreibwege. Ausnahme mit Grund: `assignable` beantwortet
		// „wem darf ich hier etwas geben", und diese Frage folgt aus der
		// Sichtbarkeitsregel; sie steht deshalb in der Leak-Matrix.
		['name' => 'step#assignable', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/assignable', 'verb' => 'GET'],
		// Derselbe Picker fuer einen noch nicht angelegten Vorgang (#146): board-,
		// nicht ticketgebunden, `visibility` als Abfrageparameter. Folgt derselben
		// Sichtbarkeitsregel und steht deshalb ebenfalls in der Leak-Matrix.
		['name' => 'step#assignableForNew', 'url' => '/api/v1/boards/{boardId}/assignable-new', 'verb' => 'GET'],
		['name' => 'step#create', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/steps', 'verb' => 'POST'],
		['name' => 'step#update', 'url' => '/api/v1/boards/{boardId}/steps/{stepId}', 'verb' => 'PATCH'],
		['name' => 'step#destroy', 'url' => '/api/v1/boards/{boardId}/steps/{stepId}', 'verb' => 'DELETE'],

		// Kommentare. Wie die Arbeitsschritte nur Schreibwege — gelesen werden
		// sie ueber ticket#show aus der gefilterten Ticketmenge. Sie haben keine
		// eigene Sichtbarkeit, sondern erben die des Tickets vollstaendig.
		// Aendern und Loeschen kann nur die verfassende Person, ohne Ausnahme
		// fuer Eigentuemer oder Verwalter.
		['name' => 'comment#create', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/comments', 'verb' => 'POST'],
		['name' => 'comment#update', 'url' => '/api/v1/boards/{boardId}/comments/{commentId}', 'verb' => 'PATCH'],
		// Hart, kein weiches Loeschen: `pwerk_comments` hat kein `deleted_at`,
		// und ein Verlauf mit unsichtbaren Luecken waere schlechter als einer
		// ohne.
		['name' => 'comment#destroy', 'url' => '/api/v1/boards/{boardId}/comments/{commentId}', 'verb' => 'DELETE'],

		// Anhaenge. Zwei Schreibwege; die Liste kommt ueber ticket#show mit. Die
		// Datei holt der Browser bei Nextcloud, die mobile App ueber den
		// Downloadweg: Er prueft die Sichtbarkeit des Vorgangs und danach den
		// Dateizugriff der Person, beides, nie eines von beiden.
		['name' => 'attachment#create', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/attachments', 'verb' => 'POST'],
		// „destroy" loest die Verknuepfung — die Datei bleibt liegen, die App
		// loescht nie (§5.18).
		['name' => 'attachment#download', 'url' => '/api/v1/boards/{boardId}/attachments/{attachmentId}/download', 'verb' => 'GET'],
		['name' => 'attachment#destroy', 'url' => '/api/v1/boards/{boardId}/attachments/{attachmentId}', 'verb' => 'DELETE'],
		['name' => 'fileLink#create', 'url' => '/api/v1/boards/{boardId}/tickets/{ticketId}/links', 'verb' => 'POST'],
		['name' => 'fileLink#destroy', 'url' => '/api/v1/boards/{boardId}/links/{linkId}', 'verb' => 'DELETE'],

		// **Die eigenen Kanalschalter — ohne Board im Pfad.** Die Grenze ist die
		// Benutzerkennung aus der Sitzung; ein `boardId` davor taeuschte eine
		// Rechtepruefung vor, die es hier nicht braucht.
		['name' => 'notifyPref#index', 'url' => '/api/v1/notify-prefs', 'verb' => 'GET'],
		['name' => 'notifyPref#update', 'url' => '/api/v1/notify-prefs', 'verb' => 'PUT'],
		['name' => 'notifyPref#clearOverrides', 'url' => '/api/v1/notify-prefs/overrides', 'verb' => 'DELETE'],

		// Der eigene Ordner fuer private Anhaenge (#184, Phase B) — ebenfalls
		// user-scoped, ohne Board im Pfad.
		['name' => 'privateFolder#index', 'url' => '/api/v1/my/private-folder', 'verb' => 'GET'],
		['name' => 'privateFolder#update', 'url' => '/api/v1/my/private-folder', 'verb' => 'PUT'],

		// Der eigene GitHub-Token (#12) — ebenfalls user-scoped, ohne Board im
		// Pfad. Der GET liefert nur, OB ein Token hinterlegt ist, nie den Wert;
		// er steht deshalb in der Leak-Matrix mit einer Owner-Scoping-Erwartung.
		['name' => 'githubToken#index', 'url' => '/api/v1/my/github-token', 'verb' => 'GET'],
		['name' => 'githubToken#update', 'url' => '/api/v1/my/github-token', 'verb' => 'PUT'],
		['name' => 'githubToken#destroy', 'url' => '/api/v1/my/github-token', 'verb' => 'DELETE'],
		// Die Repos, auf die der eigene Token Zugriff hat — für die Live-Auswahl
		// des Ziel-Repos (#196). Liefert externe GitHub-Daten (keine
		// ProjektWerk-Daten), token-scoped an die Sitzung → in ROUTES_WITHOUT_DATA.
		['name' => 'githubToken#repos', 'url' => '/api/v1/my/github-repos', 'verb' => 'GET'],

		// Board-Einstellungen. Ausschliesslich Schreibwege — gelesen wird ueber
		// board#show, das Board, Mitglieder und Spalten in einem Zug liefert und
		// in der Leak-Matrix registriert ist.
		['name' => 'settings#createBoard', 'url' => '/api/v1/boards', 'verb' => 'POST'],
		// #246 PR 5: ein weiteres Board im Projekt von {boardId} — erbt Projekt,
		// Mitglieder und Ordner.
		['name' => 'settings#createSiblingBoard', 'url' => '/api/v1/boards/{boardId}/boards', 'verb' => 'POST'],
		['name' => 'settings#updateBoard', 'url' => '/api/v1/boards/{boardId}', 'verb' => 'PATCH'],
		['name' => 'settings#archiveBoard', 'url' => '/api/v1/boards/{boardId}/archived', 'verb' => 'PUT'],
		['name' => 'settings#archiveProject', 'url' => '/api/v1/boards/{boardId}/project-archived', 'verb' => 'PUT'],
		['name' => 'settings#deleteBoard', 'url' => '/api/v1/boards/{boardId}', 'verb' => 'DELETE'],

		['name' => 'settings#createColumn', 'url' => '/api/v1/boards/{boardId}/columns', 'verb' => 'POST'],
		['name' => 'settings#renameColumn', 'url' => '/api/v1/boards/{boardId}/columns/{columnId}', 'verb' => 'PATCH'],
		['name' => 'settings#setColumnOutcome', 'url' => '/api/v1/boards/{boardId}/columns/{columnId}/final-outcome', 'verb' => 'PATCH'],
		['name' => 'settings#reorderColumns', 'url' => '/api/v1/boards/{boardId}/columns/order', 'verb' => 'PUT'],
		// Entfernen heisst hier verschieben: Die Zielspalte ist Pflicht, und
		// alle Vorgaenge wandern dorthin — auch die, die der Loeschende nicht
		// sehen darf. Eine Rueckfrage mit Zahl koennte sonst nur zwischen
		// „verraet Verborgenes" und „loescht mehr als angekuendigt" waehlen.
		['name' => 'settings#deleteColumn', 'url' => '/api/v1/boards/{boardId}/columns/{columnId}', 'verb' => 'DELETE'],

		// Konten suchen, um sie hinzuzufuegen. Eigener Endpunkt statt
		// Nextclouds Personensuche — die liefert in Gast-Sitzungen eine leere
		// Liste, und ein Sucher mit dieser Eigenschaft im Frontend waere
		// irgendwann an eine Stelle kopiert, wo Gaeste hinkommen.
		['name' => 'memberSearch#search', 'url' => '/api/v1/boards/{boardId}/member-search', 'verb' => 'GET'],

		// Personenweise, keine Gruppen (§8): Die Rolle haengt an der
		// Mitgliedschaft, nicht am Nextcloud-Konto.
		['name' => 'settings#addMember', 'url' => '/api/v1/boards/{boardId}/members', 'verb' => 'POST'],
		['name' => 'settings#updateMember', 'url' => '/api/v1/boards/{boardId}/members/{userId}', 'verb' => 'PATCH'],
		['name' => 'settings#projectLog', 'url' => '/api/v1/boards/{boardId}/project-log', 'verb' => 'GET'],
		// Entfernen (§5.29): erst die bezifferte Vorschau (GET), dann das
		// Entfernen selbst (DELETE). Die Vorschau nennt, wie viele private
		// Vorgaenge der Person dabei geloescht wuerden.
		['name' => 'settings#memberRemovalImpact', 'url' => '/api/v1/boards/{boardId}/members/{userId}/removal-impact', 'verb' => 'GET'],
		['name' => 'settings#removeMember', 'url' => '/api/v1/boards/{boardId}/members/{userId}', 'verb' => 'DELETE'],

		// Deep-Links aus E-Mail und Glocke duerfen NIEMALS ein '#' enthalten —
		// ein Fragment erreicht den Server nie und geht beim Login-Umweg
		// verloren, also genau bei den Gaesten, die den Link am dringendsten
		// brauchen. Deshalb diese Route: fragmentfrei, mit der Kennung im
		// **Pfad** (kein '@' in Pfad oder Query, sonst verwirft Nextclouds
		// Login-Controller das Ruecksprungziel stillschweigend).
		//
		// Sie liefert dieselbe Huelle wie page#index und legt das Ziel in den
		// Initial State — kein Redirect auf die Hash-Route, der wuerde die
		// Anmeldung ein zweites Mal durchlaufen und das Fragment am selben
		// Punkt wieder verlieren.
		['name' => 'deepLink#ticket', 'url' => '/t/{ticketId}', 'verb' => 'GET'],

		// Antwort-Postfach (#286) — Instanz-Einstellungen, admin-only (die
		// Controller-Methoden tragen bewusst KEIN #[NoAdminRequired]). Der GET
		// liefert keine Board-/Vorgangsdaten, sondern die IMAP-Konfiguration ohne
		// Passwort; er steht darum in ReadPathRegistry::ROUTES_WITHOUT_DATA.
		['name' => 'replyMailbox#config', 'url' => '/api/v1/reply-mailbox', 'verb' => 'GET'],
		['name' => 'replyMailbox#save', 'url' => '/api/v1/reply-mailbox', 'verb' => 'PUT'],
		['name' => 'replyMailbox#test', 'url' => '/api/v1/reply-mailbox/test', 'verb' => 'POST'],

		// „Was ist neu?"-Fenster (#315). Der GET liest nur die ausgelieferte
		// whatsnew.json und die Nutzer-Marke, keine Board-/Vorgangsdaten — er
		// steht darum in ReadPathRegistry::ROUTES_WITHOUT_DATA. Der Routenname
		// traegt das grosse N (`whatsNew`), damit Nextcloud auf die Klasse
		// `WhatsNewController` abbildet (ucfirst des Routennamens).
		['name' => 'whatsNew#index', 'url' => '/api/v1/whatsnew', 'verb' => 'GET'],
		// Archiv aller bisherigen Neuerungen fuer den Menue-Eintrag (#329) —
		// liest denselben Katalog + Gast-Riegel, keine Board-Daten, darum
		// ebenfalls in ROUTES_WITHOUT_DATA.
		['name' => 'whatsNew#all', 'url' => '/api/v1/whatsnew/all', 'verb' => 'GET'],
		['name' => 'whatsNew#seen', 'url' => '/api/v1/whatsnew/seen', 'verb' => 'POST'],

		// Eigene Firma der Instanz (#352), admin-only. Kein GET: Der Wert kommt als
		// Initial-State mit der Seite, weil ihn jede Person beim Projektanlegen braucht.
		['name' => 'ownCompany#save', 'url' => '/api/v1/admin/own-company', 'verb' => 'PUT'],
		['name' => 'aiAccess#show', 'url' => '/api/v1/admin/ai-access', 'verb' => 'GET'],
		['name' => 'aiAccess#save', 'url' => '/api/v1/admin/ai-access', 'verb' => 'PUT'],
		['name' => 'aiAccess#block', 'url' => '/api/v1/admin/ai-access/accesses/{id}/block', 'verb' => 'POST'],
		['name' => 'aiAccess#unblock', 'url' => '/api/v1/admin/ai-access/accesses/{id}/unblock', 'verb' => 'POST'],
		// Eigene App-Schluessel fuer den MCP-Zugang (nur die eigenen Daten der Person).
		['name' => 'mcpKey#index', 'url' => '/api/v1/mcp/keys', 'verb' => 'GET'],
		['name' => 'mcpKey#create', 'url' => '/api/v1/mcp/keys', 'verb' => 'POST'],
		['name' => 'mcpKey#destroy', 'url' => '/api/v1/mcp/keys/{id}', 'verb' => 'DELETE'],
		['name' => 'license#show', 'url' => '/api/v1/admin/license', 'verb' => 'GET'],
		['name' => 'license#activate', 'url' => '/api/v1/admin/license', 'verb' => 'PUT'],
		['name' => 'license#trial', 'url' => '/api/v1/admin/license/trial', 'verb' => 'POST'],
		['name' => 'license#refresh', 'url' => '/api/v1/admin/license/refresh', 'verb' => 'POST'],
		['name' => 'license#destroy', 'url' => '/api/v1/admin/license', 'verb' => 'DELETE'],
		// Handy-Freigabe je Person (store-entitlement-v1), fuer jede angemeldete Person; die Admin-Routen oben bleiben admin-only.
		['name' => 'mobileLicense#status', 'url' => '/api/v1/license/status', 'verb' => 'GET'],
		['name' => 'mobileLicense#binding', 'url' => '/api/v1/license/store/binding', 'verb' => 'POST'],
		['name' => 'mobileLicense#refresh', 'url' => '/api/v1/license/store/refresh', 'verb' => 'POST'],

		// Inhalte melden und Personen für sich ausblenden.
		['name' => 'report#create', 'url' => '/api/v1/boards/{boardId}/reports', 'verb' => 'POST'],
		['name' => 'report#index', 'url' => '/api/v1/boards/{boardId}/reports', 'verb' => 'GET'],
		['name' => 'report#resolve', 'url' => '/api/v1/boards/{boardId}/reports/{reportId}/resolve', 'verb' => 'POST'],
		['name' => 'block#index', 'url' => '/api/v1/blocks', 'verb' => 'GET'],
		['name' => 'block#create', 'url' => '/api/v1/blocks', 'verb' => 'POST'],
		['name' => 'block#remove', 'url' => '/api/v1/blocks', 'verb' => 'DELETE'],
		// Meldungen, die keine Projektverwaltung sehen darf, und die Wortsperre; admin-only.
		['name' => 'moderation#show', 'url' => '/api/v1/admin/moderation', 'verb' => 'GET'],
		['name' => 'moderation#saveWords', 'url' => '/api/v1/admin/moderation/blocked-words', 'verb' => 'PUT'],
		['name' => 'moderation#resolve', 'url' => '/api/v1/admin/moderation/reports/{reportId}/resolve', 'verb' => 'POST'],

		// MCP-Endpunkt fuer KI-Werkzeuge, Bearer-Token statt Sitzung. Keine OCS-Route:
		// MCP-Clients senden kein `OCS-APIRequest` und bekaemen 412.
		['name' => 'mcp#handle', 'url' => '/mcp', 'verb' => 'POST'],
		['name' => 'mcp#methodNotAllowed', 'url' => '/mcp', 'verb' => 'GET'],
		['name' => 'mcp#methodNotAllowed', 'url' => '/mcp', 'verb' => 'DELETE', 'postfix' => 'delete'],
		['name' => 'mcpMetadata#protectedResource', 'url' => '/mcp/oauth-protected-resource', 'verb' => 'GET'],
	],
];
