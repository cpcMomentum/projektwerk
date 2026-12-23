# KI-Zugang über MCP einrichten

Über den MCP-Endpunkt arbeiten KI-Werkzeuge (Claude Code, Cursor, VS Code, claude.ai und andere
MCP-Clients) im Namen einer Person in ProjektWerk. Sie sehen und dürfen genau das, was die Person
in der Weboberfläche sieht und darf. Der Endpunkt ist **ab Werk aus** und antwortet dann mit 404.

Es gibt zwei Wege, sich anzumelden:

- **Schlüssel** (Standard): Jede Person erzeugt in ProjektWerk einen eigenen Schlüssel und trägt ihn
  im Werkzeug ein. Dafür braucht es keine weitere App und kein `occ`.
- **OAuth** (optional, für claude.ai): Anmeldung mit dem Nextcloud-Konto über die App
  „OpenID Connect Provider“ (`oidc`). Nur nötig für Werkzeuge, die keinen eigenen Schlüssel
  mitschicken können.

## Voraussetzungen

- Nextcloud 33–35, ProjektWerk installiert, **WerkPlus** aktiv (der KI-Zugriff ist Teil von WerkPlus).
- Empfohlen: ein verteilter Cache (`memcache.distributed`), sonst greift die Bremse nach
  fehlgeschlagenen OAuth-Anmeldungen nicht über Anfragen hinweg. Für Schlüssel gibt es keine
  Fehlversuchsbremse: 256 Bit lassen sich nicht erraten.
- Empfohlen: die App „Auditing / Logging“ (`admin_audit`), damit Änderungen über KI-Werkzeuge im
  Audit-Log stehen.

Der Eintrag „ProjektWerk: MCP-Endpunkt für KI-Werkzeuge“ unter **Verwaltung → Übersicht** meldet,
was noch fehlt.

## 1. Einschalten

In ProjektWerk unter **Verwaltung › KI-Zugriff** den Schalter „KI-Zugriff über MCP“ einschalten.
Beim ersten Einschalten setzt ProjektWerk die Server-Adresse, zum Beispiel
`https://cloud.example.com/apps/projektwerk/mcp`. Sie steht dort mit einem Kopieren-Knopf.

Die Adresse danach nicht mehr ändern: OAuth-Clients prüfen sie Byte für Byte. Per `occ`
(`occ config:app:set projektwerk mcp_resource_url --value=…`) nur, wenn die automatisch gesetzte
Adresse nicht stimmt, etwa hinter einem Proxy.

Im selben Bereich stellt der Admin ein, wie lange neue Schlüssel gelten (1 bis 365 Tage,
Standard 90).

## 2. Mit Schlüssel verbinden

Jede Person öffnet **Meine Einstellungen › KI-Werkzeuge**, erzeugt einen Schlüssel (mit
Passwortbestätigung) und kopiert ihn sofort: Er wird nur dieses eine Mal angezeigt. Gespeichert
wird nur ein Hash.

- Höchstens 5 gültige Schlüssel je Person. Abgelaufene zählen nicht mit.
- „Nur lesen“ gibt dem Werkzeug nur die lesenden Werkzeuge.
- Widerrufen wirkt sofort. Wird ein Konto gelöscht, verschwinden dessen Schlüssel.
- Schlüssel erzeugen geht nur mit WerkPlus und eingeschaltetem KI-Zugriff.
- „Nur lesen“ wird beim Erzeugen festgelegt und lässt sich danach nicht ändern.
- Abgelaufene Schlüssel bleiben als „Abgelaufen“ in der Liste und werden abgewiesen. Verlängern
  geht nicht; man erzeugt einen neuen.
- Ein Schlüssel gilt nur, solange das Konto aktiv ist und ProjektWerk für die Person freigegeben
  ist (gleiche Gruppenfreigabe wie im Browser). Gäste (Guests-App) können keine Schlüssel anlegen
  und bekommen keinen Zugang. Vorhandene Schlüssel sehen und widerrufen sie weiterhin selbst unter
  **Meine Einstellungen › KI-Werkzeuge**; der Bereich erscheint für sie nur, solange sie noch
  Schlüssel haben.
- Schlüssel beginnen mit `pwmcp_`. Das hilft Werkzeugen, die nach versehentlich veröffentlichten
  Geheimnissen suchen.

Die Seite zeigt die Einrichtung mit der echten Server-Adresse. Allgemein gilt für jedes Werkzeug:
Transport HTTP („Streamable HTTP“), Server-Adresse aus Schritt 1, Kopfzeile
`Authorization: Bearer <Schlüssel>`.

```bash
# Claude Code
claude mcp add --transport http projektwerk "$URL" --header "Authorization: Bearer <Schlüssel>"
```

```json
// Cursor: ~/.cursor/mcp.json
{ "mcpServers": { "projektwerk": { "url": "<URL>", "headers": { "Authorization": "Bearer <Schlüssel>" } } } }

// VS Code: .vscode/mcp.json
{ "servers": { "projektwerk": { "type": "http", "url": "<URL>", "headers": { "Authorization": "Bearer <Schlüssel>" } } } }
```

## 3. Optional: OAuth für claude.ai

Nur nötig, wenn Personen sich aus claude.ai (Web, Desktop, Mobil) verbinden sollen.

- App **OpenID Connect Provider** (`oidc`, H2CK) ≥ 2.5 aus dem App Store. Sie stellt die Tokens
  aus; ProjektWerk prüft sie nur.
- **Nicht** die Bearer-Prüfung von `user_oidc` einschalten (`oidc_provider_bearer_validation`):
  Dann übernähme der Core die Bearer-Anmeldung, ohne unsere Client- und Endpunkt-Prüfung.

```bash
occ app:install oidc
# Verlängerung 30 Tage statt ab Werk 15 Minuten
occ config:app:set oidc refresh_expire_time --value=2592000

# claude.ai, Desktop, Mobil
occ oidc:create "claude.ai" https://claude.ai/api/mcp/auth_callback \
  -t confidential --token_type=jwt \
  --allowed_scopes="openid profile offline_access" --resource_url="$URL"
```

Die Ausgabe nennt `client_id` und `client_secret`. Die Client-ID unter **Verwaltung › KI-Zugriff**
bei „Zugelassene Client-IDs“ eintragen (eine pro Zeile) und speichern.

In claude.ai (Organisations-Admin): Einstellungen → Connectors → Custom Connector hinzufügen,
Server-Adresse aus Schritt 1, unter „Erweitert“ Client-ID und Client-Secret. Beim ersten Verbinden
öffnet sich die Nextcloud-Anmeldung (mit 2FA) und die Einwilligung von `oidc`.

Firewall / WAF: claude.ai ruft aus `160.79.104.0/21` an. Freigeben für
`POST /apps/projektwerk/mcp`, `GET /apps/projektwerk/mcp/oauth-protected-resource`,
`/.well-known/openid-configuration`, `/apps/oidc/authorize`, `/apps/oidc/token`, `/apps/oidc/jwks`.
Werkzeuge mit Schlüssel rufen vom Rechner der Person an und brauchen nur `POST /apps/projektwerk/mcp`.

## 4. Überblick und Sperren

Unter **Verwaltung › KI-Zugriff › Zugänge** steht jede Verbindung: Person, Schlüssel oder
OAuth-Client, seit wann, zuletzt benutzt. Ein Zugang erscheint nach seinem ersten Aufruf. „Person sperren“ sperrt die ganze Person:
alle ihre Schlüssel und verbundenen Werkzeuge, auch später angelegte; sie verlieren sofort den
Zugriff. Ein Widerruf hebt die Sperre nicht auf, „Person entsperren“ tut es. Alle auf einmal
sperrt man, indem man den KI-Zugriff ausschaltet.

## Was der KI-Zugang darf

Lesen: Boards, Spalten, Mitglieder, Vorgänge mit Schritten, Anhängen und Kommentaren. `search_tickets`
durchsucht Titel, Beschreibung und Nummer über alle sichtbaren Boards, auch abgeschlossene Vorgänge,
damit die KI vor dem Anlegen Doppelte findet. `list_tickets` geht ohne `board_id` über alle Projekte und
filtert nach Verantwortlichen (`me`), Fälligkeit (`due_before`), `overdue` und `changed_since` (ein neuer
Kommentar zählt als Änderung); abgeschlossene nur mit `include_closed`.
`list_activity` listet Kommentare und Änderungen seit einem Zeitpunkt (`since`, Pflicht), eingrenzbar auf
Projekt, Board, Art (`comments`/`changes`), Seite (`internal`/`external`) und Person; mit Herkunft
(`ui`, `mail`, `tool`) und nur für Vorgänge, die man sehen darf.

Schreiben (dieselben Rechte und Regeln wie im Browser, über dieselben Dienste):

| Werkzeug | Was |
|---|---|
| `create_ticket`, `update_ticket` | Vorgang anlegen/ändern, mit Zuständigem, Fälligkeit und Sichtbarkeit. Ein Wechsel von oder nach „Alle Beteiligten“ (`public`) nur mit eingeschaltetem Schalter und Bestätigung; er steht im Verlauf (Herkunft KI-Werkzeug) und im Admin-Log. Zwischen intern und privat ohne Schalter |
| `move_ticket`, `close_ticket` | ans Ende einer Spalte schieben; als erledigt/verworfen abschließen |
| `add_step`, `update_step` | Arbeitsschritt anlegen, zuweisen, Frist, abhaken |
| `add_comment` | Kommentar, `@kennung` benachrichtigt |
| `add_dependency`, `remove_dependency` | Abhängigkeit zwischen zwei Vorgängen desselben Boards setzen oder entfernen |
| `add_attachment` | Datei mitschicken (≤ 1 MB je Anfrage) |
| `attach_file` | Datei aus der eigenen Nextcloud kopieren, **nur an interne und private Vorgänge** |
| `link_file` | Datei oder Ordner aus der eigenen Nextcloud verknüpfen, ohne Kopie; jede Person sieht nur Ziele, die sie selbst öffnen kann. An kundensichtbaren Vorgängen nur mit Bestätigung und eingeschaltetem Schalter |
| `transfer_to_github` | als GitHub-Issue übertragen (nur interne Seite) |

Nicht über den KI-Zugang: löschen, wiederöffnen, Kommentare bearbeiten,
Mitglieder und Board-Einstellungen.

Ein Schlüssel „Nur lesen“ sieht nur die lesenden Werkzeuge; schreibende lehnt der Server ab.

- **Kundensichtbares ab Werk gesperrt:** Solange in ProjektWerk unter Verwaltung › KI-Zugriff der
  Schalter „KI darf in kundensichtbare Vorgänge schreiben“ aus ist (Standard), lehnt der Server jede
  Änderung an einem öffentlichen Vorgang und das Anlegen eines öffentlichen ab, auch mit
  `confirm_public`. Per `occ`: `occ config:app:set projektwerk mcp_public_write --value=yes`.
- **Kundensichtbares nur mit Bestätigung:** Ist der Schalter an, gilt: Jede Änderung an einem öffentlichen Vorgang (und das
  Anlegen eines öffentlichen) lehnt der Server ohne `confirm_public: true` ab; die Ablehnung fordert
  die KI auf, die Person zu fragen. Der Server kann nicht prüfen, ob sie wirklich gefragt hat.
- **Keine Datei aus der Nextcloud an Kundensichtbares:** `attach_file` lehnt öffentliche Vorgänge
  immer ab, auch mit `confirm_public`. Das Werkzeug liest aus dem ganzen Dateibaum der Person; eine
  Bestätigung, die die KI selbst setzt, reicht dafür nicht. Dateien für den Kunden hängt man im
  Browser an.
- **Kennzeichnung:** Kommentare, angelegte Vorgänge, Schritte, Anhänge und die Benachrichtigungen
  tragen „über KI-Werkzeug“ (`created_via` / `actor_via` = `tool`). Verschieben, Zuweisen und
  Abschließen stehen sonst nur im Audit-Log.
- **Audit:** Jede Änderung erzeugt im Audit-Log von Nextcloud (App `admin_audit`) eine Zeile
  `ProjektWerk MCP: <werkzeug> by <user> on board <id> ticket <id> via client <client-id>`,
  ohne Inhalte. Bei Schlüsseln steht dort `key:<id>`. Eigene Zeilen gibt es außerdem für den
  Wechsel der Sichtbarkeit, für erzeugte und widerrufene Schlüssel und für gesperrte und
  entsperrte Zugänge.
- **Grenzen je Person und Stunde:** 60 neue Vorgänge, 120 Kommentare, davon 10 an Kundensichtbares,
  60 Anhänge, 120 sonstige Änderungen; insgesamt 1200 Werkzeugaufrufe.

## Ausschalten

In **Verwaltung › KI-Zugriff** den Schalter „KI-Zugriff über MCP“ ausschalten, oder per `occ`:

```bash
occ config:app:set projektwerk mcp_enabled --value=no
```

Der Endpunkt und die Metadaten antworten sofort (nach Ablauf des App-Config-Caches) mit 404.
Schlüssel und Tokens werden damit wertlos; Schlüssel bleiben gespeichert und gelten nach dem
Wiedereinschalten bis zu ihrem Ablauf wieder.
