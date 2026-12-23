# Changelog

Alle nennenswerten Änderungen an ProjektWerk werden hier dokumentiert.
Format nach [Keep a Changelog](https://keepachangelog.com/de/1.1.0/),
Versionierung nach [Semantic Versioning](https://semver.org/lang/de/).

## [Unreleased]

## [0.9.0] - unveröffentlicht

### Added
- **Abo in der Handy-App**: Die Server-App unterstützt das Abo „WerkPlus für ProjektWerk“ der iPhone- und iPad-App. Mit
  einer WerkPlus-Lizenz, in der Testphase oder mit einem Gastkonto braucht niemand ein Abo, und im Browser ändert sich
  nichts. Für das Abo speichert ProjektWerk je Person zufällige Kennungen und ein Zugangs-Token und fragt den
  WerkPlus-Server; Namen und Vorgänge gehen nicht dorthin. Der Befehl `occ projektwerk:seat:reset <user>` setzt einen
  unlesbaren Zugang zurück.
- **Schnittstelle für eine mobile App** (`docs/mobile-api.md`): dokumentierter Vertrag der genutzten Routen,
  Fähigkeiten unter `projektwerk` in den Nextcloud-Capabilities, Seiten und Filter an „Meine Aufgaben"
  (`limit`, `offset`, `boardId`, `includeClosed`), eine Suche (`GET /api/v1/search`), ein Zähler für Ungelesenes
  (`GET /api/v1/unread`) und ein Download für Anhänge. Der Download prüft erst die Sichtbarkeit des Vorgangs und
  dann den Dateizugriff der Person; ohne `limit` antworten die bestehenden Routen wie bisher.

- **Inhalte melden**: In der Handy-App lassen sich Vorgänge, Kommentare, Anhänge und Personen mit einem Grund melden.
  Meldungen bleiben in der eigenen Nextcloud und gehen an die Projektverwaltung (Einstellungen des Boards, „Meldungen“).
  Kann sie dort niemand bearbeiten, gehen sie ohne Titel und Inhalt an die Administration. Bearbeitete Meldungen
  löscht ProjektWerk nach 180 Tagen.
- **Personen blockieren**: Kommentare und Erwähnungen einer blockierten Person sind nur für die blockierende Person
  ausgeblendet, Vorgänge und Zuweisungen bleiben. Aufheben geht in der App und unter „Meine Einstellungen“.
- **Wortsperre**: Die Administration kann Wörter festlegen, die ProjektWerk in Vorgängen, Kommentaren, Arbeitsschritten
  und Dateinamen nicht annimmt. Ohne Einträge ändert sich nichts.

### Changed
- Wartung: nc-app-tooling 1.31.0, MCP-Kern auf Kit 1.31.0.
- Wartung: nc-app-tooling 1.30.0, MCP-Kern auf Kit 1.30.0 (Werkzeug-Schemas können Listen mit `items`, `minItems`, `maxItems` beschreiben)

## [0.8.0] - 2026-12-06

### Added

- **Board aktualisiert sich selbst** (#18): Ein offenes Board lädt beim Zurückkommen ins Fenster und alle
  60 Sekunden still nach, ohne Ladeanzeige und ohne laufendes Ziehen zu stören. Ist auf der Instanz die
  Nextcloud-App „Client Push" (notify_push) eingerichtet, erscheinen geänderte Vorgänge sofort. Den Hinweis
  bekommt nur, wer den geänderten Vorgang sehen darf. Ohne die App bleibt es beim Nachladen im Takt.
- **Ende von WerkPlus wird gemeldet** (#564): Endet ein bezahltes WerkPlus, ohne dass verlängert wird, bekommen
  die Administratoren einmal eine Benachrichtigung. Sie nennt die Funktionen, die jetzt aus sind, und verlinkt
  die Verlängerung. Die gespeicherten Daten bleiben erhalten. Geprüft wird höchstens einmal am Tag; ein
  Testzeitraum und eine freie Lizenz lösen die Meldung nicht aus (#566, #568).

## [0.7.0] - 2026-12-05

### Added

- **KI-Werkzeuge (MCP)**: Eigene Schlüssel für KI-Werkzeuge neben OAuth (#390). In der Datenbank liegt nur
  der Hash. Schlüssel laufen ab (Standard 90 Tage, einstellbar von 1 bis 365), jede Person hat höchstens 5,
  wahlweise nur lesend. Der Admin schaltet den MCP ohne `occ` ein, trägt OAuth-Clients ein, stellt die Frist
  ein und sperrt einzelne Zugänge. Beim Löschen eines Kontos verschwinden dessen Schlüssel. Jede Person
  erzeugt und widerruft ihre Schlüssel unter Einstellungen › KI-Werkzeuge, mit Anleitungen für Claude
  Code, Cursor und VS Code; der Admin verwaltet alles unter Verwaltung › KI-Zugriff.

### Changed

- **Firmenmodell**: Die alte Spalte `org_external` an Projekten und Boards entfällt; der Kunde steht seit 0.4.16
  im Feld Kunde. Vorher füllt das Update leere Kunden und eigene Firmen aus den Boards eines Projekts nach,
  sofern sie dort eindeutig sind. Widersprüchliche Boards bleiben leer und erscheinen als Warnung im Update.
- **KI-Werkzeuge (MCP)**: Texte nennen KI-Werkzeuge allgemein statt nur Claude (Verwaltung, Setup-Check).
  Die Anleitung `docs/mcp-setup.md` beschreibt Schlüssel als Standardweg und OAuth nur noch für claude.ai.
  Werkzeuge mit Nur-Lese-Schlüssel erfahren in den Server-Hinweisen, dass sie nur lesen können (#390).
- **KI-Werkzeuge (MCP)**: Der MCP-Kern kommt jetzt aus dem gemeinsamen Kit in nc-app-tooling
  (`lib/Mcp/Core/`, per `nc-mcp-sync`, in der CI per `mcp:check` geprüft). Werkzeuge, Antworten und
  Fehlermeldungen sind unverändert (#547). Einzige Abweichung: Ein Gastkonto, das gesperrt ist
  oder die App nicht freigegeben hat, bekommt wie jedes solche Konto 401 statt 403.
- **Kommentare**: Ändern und Löschen sind jetzt Stift und Papierkorb oben rechts am eigenen Kommentar statt
  Textknöpfe unter jedem Kommentar. Mit Maus erscheinen sie beim Überfahren, auf Touch-Geräten immer (#545).
- **Mitglieder**: Einrichtungsassistent und Board-Einstellungen nutzen dieselbe Personensuche (#151).
  Nach Zurück und Weiter im Assistenten ist die Suche leer und die Rolle steht wieder auf Kundenseite.
- **App Store**: Die Kontaktadresse beim Autor ist jetzt support@werkwolke.de (#548).

### Fixed

- **KI-Werkzeuge (MCP)**: Der Setup-Check warnt nicht mehr vor einer kurzen oidc-Verlängerung, wenn
  nur Schlüssel und kein OAuth genutzt werden (Kit v1.27.1, nc-app-tooling#62).
- **Kommentare**: Direkt nach dem Absenden eines Kommentars ging der erste Klick daneben, weil die
  Eingabezeile beim Drücken zuklappte und der Inhalt unter der Maus verrutschte (#545).

### Security

- **Abhängigkeiten**: fast-xml-parser 5.12.1 (ReDoS im XML-Validator) und DOMPurify 3.5.1
  (Umgehung bei `SAFE_FOR_TEMPLATES`, von ProjektWerk nicht genutzt).

## [0.6.2] - 2026-11-24

### Fixed

- **KI-Werkzeuge (MCP)**: Clients mit Protokollversion 2026-07-28 (z. B. opencode) lehnten die
  Werkzeugliste ab. `tools/list` und `server/discover` liefern jetzt die Pflichtfelder `ttlMs` und
  `cacheScope` (`0` bzw. `private`). Ältere Protokollversionen sind unverändert (#540).

## [0.6.1] - 2026-11-23

### Added

- **Verknüpfungen**: Dateien und Ordner aus der eigenen Nextcloud lassen sich mit einem Vorgang
  verknüpfen, ohne Kopie. Angezeigt wird die Verknüpfung nur Personen, die die Datei selbst öffnen
  können (#519).
- **Dateiablage**: Der Knopf „Anlegen“ erzeugt die Standardordner `90_Austausch` und
  `91_Tickets_intern` im Projektordner und trägt sie ein (#518).
- **Suche**: Die Nextcloud-Suche und der Smart Picker finden Vorgänge auch über die Beschreibung (#520).
- **KI-Werkzeuge (MCP)**: `search_tickets` durchsucht Titel, Beschreibung und Nummer (#520),
  `list_activity` liefert Kommentare und Änderungen seit einem Zeitpunkt (#523), `link_file`
  verknüpft Dateien (#519). `list_tickets` filtert nach Verantwortlichen, Fälligkeit und Änderung,
  auch über alle Projekte (#521). `update_ticket` ändert die Sichtbarkeit; bei kundensichtbaren
  Vorgängen nur mit dem Admin-Schalter (#524).

### Changed

- **Antwort-Postfach**: Übernommene Antworten wandern gelesen nach „ProjektWerk/Verarbeitet“, alle
  anderen Mails ungelesen nach „ProjektWerk/Nicht zugeordnet“. Die Grenze gegen Mail-Fluten gilt pro
  Konto und Stunde (20) statt pro Abruf (#287).
- **KI-Werkzeuge (MCP)**: `list_tickets` liefert abgeschlossene Vorgänge nur noch mit
  `include_closed: true` (#521).

### Fixed

- **Navigation**: „Neuerungen“ springt nicht mehr auf die Startseite (#501).
- **Oberfläche**: Name und Version der App werden aus `info.xml` gelesen, statt fest auf 0.1.0 zu
  stehen (#336).

## [0.6.0] - 2026-11-18

### Added

- **WerkPlus**: Die Einstellungen zeigen den Testzeitraum mit Enddatum und Resttagen sowie die
  Laufzeit der Lizenz. Ohne Schlüssel, im Test und nach Ablauf führt ein Knopf zum Kauf.
  Erinnerungen an die Administratoren 7 Tage und 1 Tag vor dem Testende und danach.
- **Grenzmeldungen**: Stößt eine Aktion an den freien Umfang, enthält die Meldung den Link
  „Mit WerkPlus freischalten“.
- **Verlauf**: Hinzugefügte und entfernte Abhängigkeiten stehen im Verlauf des Vorgangs. Änderungen
  am Antwort-Postfach und am eigenen GitHub-Token werden vermerkt (wer und welche Felder, ohne Werte).

### Changed

- **Antwort-Postfach**: Antworten auf Benachrichtigungen werden zuerst verarbeitet. Speichern und
  Testen verlangen die Bestätigung des eigenen Passworts.
- **Einstellungen**: Chat-Adresse und Ziel-Repository werden schon beim Speichern geprüft.
- **Board löschen**: Gelöschte Vorgänge ziehen auf das verbleibende Board um, statt zu verschwinden.

### Fixed

- **Installation auf MariaDB und MySQL**: brach mit „Row size too large“ ab (#510).
- **Board**: Wartehinweis, Zähler und Frist in der Kartenfußzeile überlagern sich nicht mehr (#513).
- **Aufräumen**: Kontolöschung und Entfernen aus einem Projekt räumen Lesemarken, vorgemerkte Mails
  und Verknüpfungen vollständig ab.

## [0.5.1] - 2026-11-17

### Changed

- **Einstellungen und Verwaltung**: Die Punkte stehen in Gruppen mit Symbolen, die Inhalte in
  Karten. „Meine Einstellungen“ heißt jetzt „Einstellungen“ und liegt unten in der Seitenleiste,
  neben „Neuerungen“ und „Verwaltung“. Die Verwaltung sehen nur Administratoren.
- **Anrede**: Mit „Deutsch (Persönlich: Du)“ duzt ProjektWerk, mit „Deutsch (Förmlich: Sie)“ siezt es, auch in E-Mails und
  Benachrichtigungen. Neu ist außerdem „English (British English)“.

### Fixed

- **WerkPlus**: Ein Prüffehler wird nicht mehr angezeigt, wenn eine andere Werk-App die Lizenz
  inzwischen erfolgreich geprüft hat.

### Security

- **WerkPlus**: Lizenzschlüssel und Lizenz-Token gelangen nicht mehr in Fehlerprotokolle.

## [0.5.0] - 2026-11-16

### Added

- **WerkPlus** (Verwaltung › WerkPlus, nur Administratoren): Lizenzschlüssel eintragen, prüfen und
  entfernen, 30 Tage testen. Ein Schlüssel gilt für alle Werk-Apps einer Nextcloud; hat eine andere
  Werk-App schon einen hinterlegt, ist WerkPlus hier ohne Eingabe aktiv.
- **Freier Umfang ohne WerkPlus**: bis 10 aktive Projekte, 1 Kundenprojekt, 1 Board je Projekt.
  Antworten per E-Mail und der KI-Zugriff (MCP) brauchen WerkPlus. Bestand über einer Grenze bleibt
  unangetastet, gesperrt ist nur das Anlegen.
- **Projekt-Protokoll**: Kontolöschung und `occ projektwerk:project:set-manager` werden vermerkt.

### Changed

- **Archiv**: Archivierte Projekte und Boards zählen bei keiner Grenze und sind nur lesbar, auch über
  den KI-Zugriff und Antworten per E-Mail.
- **Vorgang**: „Hängt ab von“ steht in den Eckdaten neben „Fällig bis“. Bei abgeschlossenen
  Vorgängen wird die Fälligkeit ausgeblendet. Die Fußzeile des Vorgangs ist niedriger und mittig.

### Fixed

- **Arbeitsschritte**: Der Fokus bleibt nach dem Bearbeiten und nach einem gescheiterten Löschen bei
  den Arbeitsschritten.

### Notes

- **Nach dem Update**: Ohne aktive WerkPlus-Lizenz gilt der freie Umfang. Wer Antworten per E-Mail
  oder den KI-Zugriff nutzt, trägt unter Verwaltung › WerkPlus den Schlüssel ein.
- Keine neue Migration. Die Lizenz liegt in der gemeinsamen Ablage `werkwolke` der App-Konfiguration.

## [0.4.26] - 2026-11-13

### Added

- **Projekt-Protokoll** (Einstellungen › Projekt › Protokoll): Wer Mitglieder hinzugefügt oder
  entfernt, Rollen und Verwaltungsrechte geändert und Boards angelegt, archiviert oder gelöscht hat,
  mit Zeit und „über KI-Werkzeug“. Sichtbar nur für interne Mitglieder mit Verwaltungsrecht; jeder
  Eintrag geht zusätzlich ins Nextcloud-Admin-Log (App „Auditing / Logging“).
- **KI-Zugriff in der Verwaltung**: Schalter „KI darf in kundensichtbare Vorgänge schreiben“, ab Werk
  aus. Ist er aus, ändert der KI-Zugang (MCP) nur interne und private Vorgänge.
- **`occ projektwerk:project:set-manager <projekt> <konto>`**: setzt ein internes Mitglied als
  Verwalter ein und, wenn das Projekt keinen Eigentümer mehr hat, als Eigentümer.

### Changed

- **Antworten per E-Mail**: Kommentare aus dem Antwort-Postfach tragen „per E-Mail“. Eine Antwort
  wird nur bis 7 Tage nach der Benachrichtigung übernommen.
- **Vorgangsverlauf**: „hat einen Kommentar geändert/gelöscht“ wird vermerkt, ohne den Text.
- **Mitglieder hinzufügen**: Die Kontensuche folgt den Nextcloud-Einstellungen zur Nutzerauflistung;
  ist sie eingeschränkt, finden der volle Name, die Kennung oder die E-Mail-Adresse. Deaktivierte
  Konten erscheinen nicht mehr.
- **Konto gelöscht**: Projekte gehen an das dienstälteste interne Mitglied mit Verwaltungsrecht.
  Scheitert das Aufräumen, wiederholt es ein Hintergrundjob.
- **Grenzen**: Titel bis 255 Zeichen, Vorgangsbeschreibung bis 50.000, Beschreibung und Ergebnis eines
  Arbeitsschritts bis je 10.000, höchstens 100 Arbeitsschritte je Vorgang.

### Security

- Härtungen aus einer internen Prüfung (Drosselung, Grenzen, Protokollierung, Rechteprüfungen).

### Notes

- **Nach dem Update**: Soll Claude weiter in kundensichtbare Vorgänge schreiben, unter Verwaltung ›
  KI-Zugriff einschalten. Migration 30 legt die Tabelle `pwerk_project_log` an.

## [0.4.25] - 2026-11-12

### Added

- **Abgeschlossene Vorgänge archivieren** (#376): Erledigte und verworfene Vorgänge lassen sich über das
  ⋯-Menü der Karte oder im Vorgang archivieren und verschwinden vom Board. Der Schalter „Archivierte
  zeigen“ blendet sie gedämpft ein; darüber holt man sie zurück. Wieder öffnen hebt das Archiv auf.
  Schritte, Kommentare und Anhänge archivierter Vorgänge bleiben bedienbar; Überblick und Kennzahlen
  zählen sie weiter mit.

- **Projekt archivieren** (#379): Unter Einstellungen › Projekt › Archiv lässt sich das ganze Projekt
  mit allen Boards archivieren und zurückholen; vorher einzeln archivierte Boards bleiben dabei
  archiviert. Beide Archiv-Aktionen fragen mit dem Namen nach. Ein archiviertes Kundenprojekt zählt
  weiter gegen den freien Umfang.

### Fixed

- **„Als verworfen abschließen“ im Karten-Menü** schloss den Vorgang als erledigt ab, weil das gewählte
  Ergebnis auf dem Weg zum Board verloren ging.
- **Fehlermeldungen des Servers übersetzt** (#446): Rund 50 Meldungen, etwa „Eine Spalte braucht einen
  Namen.“, kamen bisher immer auf Deutsch. Ein Test wacht darüber, dass neue Meldungen übersetzt werden.
- **Überfällig nach dem eigenen Kalendertag**: Ob eine Frist überschritten ist, entscheidet jetzt der
  Tag in der Zeitzone der Person. Bisher galt in den ersten Stunden nach Mitternacht noch der Vortag
  (UTC).

### Changed

- **Überblick mit einer Kachel je Projekt** (#441): Auch der Überblick zeigt jedes Projekt einmal mit
  Projektnamen und summierten Zahlen; „Steht still“ in den Kennzahlen zählt Projekte. Ein Projekt steht
  erst still, wenn sich auf keinem Board mit offenen Vorgängen etwas bewegt. Projektliste, Überblick und
  Seitenleiste öffnen dasselbe Board: zuletzt genutzt, sonst angepinnt, sonst das erste.
- **Eine Kachel je Projekt** (#380): Die Projektliste zeigt jedes Projekt genau einmal mit dem
  Projektnamen und den über alle Boards summierten Zahlen. Ein Klick öffnet das zuletzt genutzte Board
  (im Browser gemerkt), sonst das erste. Der Schalter „Archivierte zeigen“ blendet archivierte Projekte
  markiert ein; in einem archivierten Projekt bleiben die Board-Reiter erhalten. Angepinnte Projekte
  stehen in der Seitenleiste einmal mit dem Projektnamen.
- **Einstellungen in zwei Gruppen „Projekt“ und „Board“** (#379): Projektname und -beschreibung sind
  jetzt änderbar und stehen im Board-Kopf. Ab zwei Boards gibt es eine Board-Auswahl (archivierte mit
  Zusatz „(archiviert)“, darüber zurückholbar), einen eigenen Boardnamen und ein Board-Archiv. Ein
  Board-Ersteller ohne Verwaltungsrecht sieht nur die Gruppe „Board“. Das Zahnrad führt aus dem Board
  zu den Spalten, aus der Übersicht zum Projekt.
- **Bestandsdaten abgeglichen** (#379): Beim Update übernehmen Projekte mit einem Board dessen Namen,
  Beschreibung und Archiv-Stand; Projekte mit mehreren Boards sind nicht archiviert.

- **Projekt öffnet direkt im Board** (#388): Ein Klick auf die Projektkachel führt ohne Zwischenseite
  ins Board. Der Umschalter „Board | Übersicht“ zeigt an derselben Stelle die Kennzahlen, den
  Fortschritt, die Phasen und die offenen und zuletzt bearbeiteten Vorgänge; Kopf, „Neuer Vorgang“
  und Board-Reiter bleiben stehen. Gespeicherte Links auf das frühere Projekt-Dashboard landen auf
  der Übersicht.
- **Arbeitsschritte klarer gegliedert** (#436): Jeder Schritt steht als eigener Block mit Trennlinie;
  Beschreibung und Ergebnis beginnen bündig am Titel, die Avatare von Zuständigen und Fristen stehen
  untereinander. Bearbeiten und Löschen erscheinen bei Maus und Tastatur erst am Schritt selbst, auf
  Touch-Geräten und schmalen Breiten bleiben sie sichtbar.
- **„Löschen“ im Vorgang wie „Verworfen“ und „Erledigt“** (#435): helle rote Fläche statt Kontur.
- **Persönlicher Ordner für private Anhänge**: Er muss der Person allein gehören und darf nicht
  freigegeben sein. Ist er freigegeben, erscheint beim nächsten privaten Anhang ein Hinweis.
- **Antwort-Postfach**: Wer Server, Port, Verschlüsselung oder Konto ändert, gibt das Passwort neu ein.
- **Claude (MCP)**: `attach_file` hängt keine Nextcloud-Dateien mehr an kundensichtbare Vorgänge.

### Security

- **Abhängigkeiten aktualisiert** (#438): Bekannte kritische und hohe Schwachstellen in den
  npm-Paketen (u. a. `dompurify`, `axios`, `vue`, `vite`) sind behoben.
- **Ergebnisse einer internen Sicherheitsprüfung behoben** (#453 bis #462): Wiederherstellen gelöschter
  Vorgänge, Entfernen von Mitgliedern, Benachrichtigungen und das Lesen eingehender Antwort-Mails folgen
  strenger der Sichtbarkeitsregel; Zugangsdaten erscheinen nicht mehr in Fehlerprotokollen.

## [0.4.24] - 2026-11-09

### Added

- **Verlauf je Vorgang** (#397): Im Vorgang schaltet „Kommentare | Verlauf“ auf die Liste der
  Änderungen um: wer wann angelegt, verschoben, umbenannt, die Beschreibung geändert, Zuständigkeit,
  Fälligkeit, Sichtbarkeit oder Abschluss gesetzt, Arbeitsschritte und Anhänge bearbeitet, gelöscht oder
  wiederhergestellt hat, jeweils mit Herkunft Browser oder KI-Werkzeug. Jeder Eintrag trägt die
  Sichtbarkeit des Vorgangs zum Zeitpunkt der Änderung; ein Kunde sieht den internen Vorlauf nicht. Der
  KI-Zugang liefert den Verlauf in `get_ticket` mit. Migration 27 ergänzt `pwerk_ticket_log`.
- **Link zum Vorgang kopieren** (#419): Ein Knopf im Kopf des Vorgangs legt den Direktlink in die
  Zwischenablage, etwa zum Teilen in Talk. Der Link trägt die interne Kennung, nicht die angezeigte
  Nummer, die nur je Projekt eindeutig ist; wer den Vorgang nicht sehen darf, landet auf dem Board.
- **Vorschaukarte in Talk und Text, Vorgänge im Smart Picker** (#419): Ein Link auf einen Vorgang erscheint
  als Karte im Stil des Boards (Nummer, Projekt, Titel, Spalte bzw. Abschluss, Zuständige, Frist). Wer
  den Vorgang nicht sehen darf, bekommt nur die URL. Im Smart Picker („/“ in Talk) und in der
  Nextcloud-Suche lassen sich Vorgänge nach Titel oder Nummer finden, nur aus der sichtbaren Menge.
- **Plus im Spaltenkopf** (#387): Jede Spalte außer den Endspalten hat rechts im Kopf ein Plus. Es öffnet
  „Neuer Vorgang“ mit dieser Spalte voreingestellt; der Knopf oben bleibt und startet wie bisher in der
  ersten Spalte.
- **Vorgang im neuen Tab öffnen** (#385): Mittelklick oder Strg-/Cmd-Klick auf eine Karte öffnet den
  Vorgang in einem neuen Browser-Tab, über denselben Direktlink wie Mails und Benachrichtigungen.

### Changed

- **Person bei neuen Arbeitsschritten gilt nur noch für einen Schritt** (#418): Nach dem Anlegen springt
  der Personen-Knopf wieder auf „Niemand“. Eine stehengebliebene Auswahl war leicht zu übersehen und
  landete unbemerkt auch am nächsten Schritt.

### Fixed

- **Verlauf lückenlos** (#416): Auch Spalte entfernen (Vorgänge wandern mit), Mitglied entfernen
  (Zuständigkeit und Schritt-Zuweisungen fallen weg), erneuter Abschluss mit anderem Ergebnis und die
  Wiederherstellung per `occ` schreiben jetzt einen Eintrag. Ohne handelnde Person steht dort „System“.
  Ein Architekturtest stellt sicher, dass der Verlauf nur über den Eintragsfilter gelesen wird.
- **„Löschen“ im Vorgang als Knopf erkennbar** (#428): Der Knopf hat jetzt eine rote Kontur wie seine
  umrandeten Nachbarn „Verworfen“ und „Erledigt“; die Fläche erscheint erst beim Darüberfahren.
- **Dialog „Neuer Vorgang“ auf dem Handy** (#424): Bei schmaler Breite waren alle drei Knöpfe
  abgeschnitten („Abbrec…“). Die Knopfleiste bricht jetzt um, „Anlegen“ steht darunter über die volle
  Breite.
- **Aktiver Board-Reiter deutlich erkennbar** (#422): Die Reiter der Boards eines Projekts zeigen das
  offene Board jetzt mit dunkler Schrift und Unterstrich in der Primärfarbe, wie der Umschalter
  „Kommentare | Verlauf“. Vorher hob es sich nur als weiße Kachel auf blassgrauem Grund ab.

## [0.4.23] - 2026-11-07

### Added

- **Arbeiten bei schlechter Verbindung** (#400): Neue Vorgänge, Arbeitsschritte, Kommentare und Haken
  erscheinen sofort mit „Wird gespeichert …“ und gehen der Reihe nach im Hintergrund raus. Die
  Warteschlange liegt je Konto im Browser und übersteht Funklöcher und das Neuladen der Seite. Ein noch
  nicht gespeicherter Vorgang lässt sich gleich öffnen; Schritte und Kommentare reihen sich hinter ihm
  ein. Vom Server Abgelehntes bleibt mit Grund, „Erneut versuchen“ und „Verwerfen“ stehen; eine Leiste
  über dem Board zeigt, was noch aussteht.
- **Person gleich beim Anlegen eines Arbeitsschritts** (#386): Neben „Neuer Arbeitsschritt“ wählt ein
  Personen-Knopf, wem neue Schritte gehören. Die Auswahl bleibt stehen, so lassen sich mehrere Schritte
  für dieselbe Person nacheinander mit Enter anlegen; „Niemand“ hebt sie auf.
- **Abhängigkeiten zwischen Vorgängen** (#346): Im Vorgang hält „Hängt ab von“ fest, auf welche anderen
  Vorgänge desselben Boards er wartet; die Gegenseite zeigt „Wird gebraucht für“. Erledigtes und Verworfenes
  steht durchgestrichen mit Status, ein Klick öffnet den Vorgang. Ein Kunde sieht nur Verknüpfungen zu
  Vorgängen, die er auch sonst sieht, weder Titel noch Anzahl der übrigen. Der KI-Zugang liest die
  Abhängigkeiten in `get_ticket` und setzt sie mit `add_dependency`/`remove_dependency`, bei
  kundensichtbaren Vorgängen erst nach Rückfrage. Migration 26 ergänzt `pwerk_ticket_deps`.
- **Link-Vorschau in Beschreibung und Kommentaren** (#406): Ein Link erscheint wie in Deck als
  Vorschaukarte (Titel, Seite, Bild). In der Beschreibung steht die Karte unter dem gekürzten Text und
  bleibt so auch bei langen Beschreibungen sichtbar. Aufgelöst wird über Nextclouds Reference-Mechanismus
  als der angemeldete Nutzer: Eine Datei zeigt sich nur, wenn der Betrachter sie sehen darf, sonst bleibt
  es beim Link. Interaktive Widgets fremder Apps (Deck, Talk) sind bewusst aus.

### Changed

- **Formulare wie VertragsWerk** (#408): Jedes Feld der App hat denselben Rahmen (34 px wie Nextclouds Klickfläche, 1 px Rand, blauer
  Fokus), auch die Nextcloud-Felder für Text, Personen, Datum und Kommentare. Beschriftungen stehen klein und
  grau über dem Feld statt doppelt im Feld; Abschnittsköpfe der Einstellungen in Versalien. „Neuer Vorgang“,
  die Projekteinstellungen und das Antwort-Postfach ordnen Felder in Zweierreihen (auf dem Handy einspaltig),
  die Spalten- und Mitgliederzeilen stehen einzeilig. Der Sichtbarkeitsschalter im Anlegen-Dialog ist
  einzeilig und so hoch wie die Felder.

### Fixed

- **Doppelt angelegte Vorgänge bei langsamer Verbindung** (#400): Jede Anlage (Vorgang, Arbeitsschritt,
  Kommentar, Anhang) trägt eine Kennung (`Idempotency-Key`); eine Wiederholung mit derselben Kennung legt
  nicht neu an, sondern liefert das schon Angelegte. Migration 25 ergänzt dafür `pwerk_idem`, ein
  Hintergrundjob räumt nach 180 Tagen auf. Anfragen haben eine Zeitgrenze statt endlos zu hängen, und nach
  dem Speichern wird nur der betroffene Vorgang nachgeladen statt des ganzen Boards.
- **Zuständigen und Beschreibung im Browser leeren** (#399): Ein abgewählter Zuständiger und eine geleerte
  Beschreibung blieben gespeichert, weil der Server ein gesendetes `null` als „nicht geschickt“ verwarf.
- **Geleerte Felder der Projekteinstellungen** (#410): Leerte man Beschreibung, eigene Firma, Kunde,
  Projektchat oder die Firma eines Mitglieds, blieb nach dem Speichern der alte Wert stehen. Jetzt wird
  geleert; eine geleerte Projektchat-Adresse blendet den Knopf „Zum Projektchat“ aus.

## [0.4.22] - 2026-11-03

### Added

- **Schreiben über den KI-Zugang (MCP)** (#389): Claude kann Vorgänge anlegen und ändern (Zuständige,
  Fälligkeit), verschieben, abschließen, Arbeitsschritte anlegen, zuweisen und abhaken, kommentieren
  und Dateien anhängen (direkt mitgeschickt oder aus der eigenen Nextcloud), dazu Vorgänge nach GitHub
  übertragen und die Board-Mitglieder lesen. Es gelten dieselben Rechte wie im Browser, Gäste bleiben
  ausgeschlossen. Änderungen an kundensichtbaren Vorgängen lehnt der Server ohne ausdrückliche
  Bestätigung ab. Kommentare, Vorgänge, Schritte, Anhänge und Benachrichtigungen tragen „über
  KI-Werkzeug“; jede Änderung landet im Audit-Log von Nextcloud. Migration 24 ergänzt die Herkunft.

## [0.4.21] - 2026-11-01

### Fixed

- **Endspalten auf bestehenden Boards** (#393): Boards ohne Endspalte bekommen beim Update
  „Erledigt“ und „Verworfen“ als Endspalten, damit Abschließen auch dort in die Endspalte
  verschiebt. Boards mit selbst gesetzter Endspalte und umbenannte Spalten bleiben unverändert.

## [0.4.20] - 2026-10-23

### Added

- **Suche im Board** (#373): Ein Suchfeld über den Spalten grenzt die Vorgänge schon beim Tippen
  ein.
- **Leeres Board löschen** (#381): Das ⋯-Menü neben dem „+“ an den Board-Reitern löscht ein Board,
  sobald es leer ist. Es erscheint ab zwei Boards, für Verwalter und den Ersteller des Boards.
  Danach öffnet sich ein verbleibendes Board.

### Changed

- **Abschließen verschiebt in die Endspalte** (#375): Ein erledigter Vorgang wandert in die
  Spalte, die als „Erledigt“ markiert ist, ein verworfener in die Spalte „Verworfen“. Gibt es
  keine passende Endspalte, bleibt er stehen. Neue Boards legen beide Endspalten gleich an,
  bestehende Boards bleiben unverändert.

### Internal

- **MCP-Endpunkt, nur lesend** (#343): Grundlage für die Anbindung von KI-Werkzeugen. Ab Werk
  ausgeschaltet; ohne ausdrückliche Einrichtung antwortet er nicht.

## [0.4.19] - 2026-10-10

### Added

- **Projektordner** (#351): Im Projektkopf lässt sich ein Ordner aus den eigenen Dateien
  hinterlegen und mit einem Klick öffnen. Beim Anhängen von Dateien startet die Auswahl dort.
- **Eigene Firma einmal je Instanz** (#352): Die Verwaltung legt die eigene Firma zentral in den
  Verwaltungs-Einstellungen fest, neue Projekte übernehmen sie.

### Changed

- **Vorgang zum Lesen öffnen** (#345): Ein Vorgang öffnet sich als Ansicht. Bearbeitet wird je
  Abschnitt über den Stift, das Abhak-Kästchen der Arbeitsschritte bleibt direkt bedienbar.
- **Neue Fußzeile im Vorgang** (#368): Löschen, Verworfen und Erledigt stehen links, rechts
  abgesetzt führt „Zum Board" aus dem Vorgang heraus, ohne etwas abzuschließen.
- **Projektname als Titel, Boards als Reiter** (#350): Hat ein Projekt mehrere Boards, stehen sie
  als Reiter unter dem Projektnamen; das aktive Board ist erkennbar.
- **Breiteres Feld „Zuständig"** (#367): Zuständig und Fälligkeit stehen nebeneinander auf gleicher
  Höhe.

### Fixed

- **Eingaben gehen beim Schließen nicht mehr verloren** (#367): Was in einem Vorgang oder
  Arbeitsschritt getippt wurde, wird beim Schließen, beim Öffnen eines anderen Schritts und beim
  Wechsel des Vorgangs gespeichert. Esc in einem Feld nimmt die Änderung zurück. Ein angefangener
  Kommentar bleibt als Entwurf im Browser stehen und wird nie von selbst gesendet.
- **Handy: Karten heben sich beim Scrollen nicht mehr an** (#244): Eine Karte lässt sich erst nach
  kurzem Halten ziehen.
- **Gäste auf deutscher Oberfläche** (#328): Die Absage für Gäste wird auch auf Deutsch erkannt,
  statt als „Server-Fehler" zu erscheinen.
- **Eigene Rolle in weiteren Boards** (#357): Für das zweite und dritte Board eines Projekts lieferte
  der Server die eigene Rolle nicht mit.

## [0.4.18] - 2026-10-04

### Changed

- **Arbeitsschritte: Titel öffnet, Kästchen hakt ab** (#344, #327): Ein Klick auf den Titel öffnet
  den Arbeitsschritt zum Bearbeiten, das Kästchen davor hakt ihn ab. Bisher hakte jeder Klick auf
  den Titel den Schritt ab. Im geöffneten Schritt steht der Titel nur noch im Eingabefeld.
  Beschreibung und Ergebnis starten einzeilig und wachsen mit dem Text, das Kommentarfeld ruht
  einzeilig, und das Vorgangsfenster springt beim Aufklappen nicht mehr.
- **Schlankerer Vorgangskopf** (#341): Der Sichtbarkeitsschalter kommt ohne Hinweistext aus,
  die Aktions-Fußzeile ist kompakter.

### Fixed

- **Frist nach Zuweisung ging verloren**: Wer einem Arbeitsschritt eine Person zuwies und direkt
  danach eine Frist setzte, verlor die Frist ohne Meldung. Änderungen werden jetzt nacheinander
  gespeichert.
- **Keine doppelte Benachrichtigung bei Erwähnung** (#347): Wer an einem Vorgang beteiligt ist und
  in einem Kommentar erwähnt wird, bekommt jetzt genau eine Mail und eine Glocke statt zwei.

### Internal

- AGPLv3-Lizenztext als `LICENSE` beigelegt.
- E2E-CI installiert mit `npm ci` (nc-app-tooling#34).

## [0.4.17] - 2026-09-28

### Added

- **„Neuerungen"-Menü mit Archiv** (#329): Ein dauerhafter Eintrag „Neuerungen" links unten öffnet
  das „Was ist neu?"-Fenster jederzeit — mit allen bisherigen Punkten, nach Version gruppiert, nicht
  nur den neuesten. So lässt sich Verpasstes jederzeit nachlesen; Gäste sehen den Eintrag nicht.
- **Arbeitsschritt-Titel änderbar** (#308): Ein Tippfehler im Titel eines Arbeitsschritts lässt sich
  jetzt über den Stift korrigieren, ohne den Schritt löschen und neu anlegen zu müssen. Die
  Anlege-Zeile wurde zugleich auf ein einzelnes Feld verschlankt; Zuständigkeit und Frist werden
  danach über den Stift nachgetragen.

### Changed

- **Aktionen im Vorgang beschriftet in fester Fußzeile** (#331): Erledigt, Verworfen und Löschen
  stehen jetzt als beschriftete Knöpfe in einer feststehenden Leiste am unteren Rand des Vorgangs —
  immer sichtbar und leichter zu treffen als die früheren Symbole; Löschen ist rot und abgesetzt.
  Der Sichtbarkeitsschalter rückt im Kopf nach rechts.
- **Firmenmodell auf alle Projekt-Boards** (#309, Phase 5): Firma und Kunde eines Projekts gelten
  jetzt einheitlich für alle Boards des Projekts.

### Fixed

- **Serverfehler nicht mehr als Gast-Problem gemeldet** (#307): Ein echter HTTP-500-Serverfehler
  wird nicht länger als „nicht für Gäste freigeschaltet" ausgegeben, was die Fehlersuche in die
  Irre schickte; die Meldung unterscheidet jetzt am Inhalt.

### Internal

- Schema-Prüfung des „Was ist neu?"-Fensters auf das zentrale `nc-whatsnew-check` umgestellt (#322).

## [0.4.16] - 2026-09-22

### Added

- **Firma an der Person, Kunde am Projekt** (#309): Jedes Mitglied trägt jetzt seine Firma, und
  jedes Projekt hält seinen Kunden fest. In den Vorgängen steht damit sichtbar, wer zu wem gehört,
  und der Überblick lässt sich nach Kunde filtern. Firma je Mitglied und Kunde je Projekt sind im
  Anlege-Assistenten und in den Projekteinstellungen pflegbar; bestehende Projekte werden bei der
  Aktualisierung automatisch aus der bisherigen Organisationsangabe befüllt (Migration 021).
- **„Was ist neu?"-Fenster** (#315): Nach einem Update zeigt ProjektWerk einmal je Version kurz,
  was sich geändert hat — wegklickbar, danach kommt es nicht wieder. Gast- und Kundennutzer sehen
  das Fenster nie.

### Changed

- **Personensuche zeigt die E-Mail-Adresse** (#313): Beim Zuweisen von Mitgliedern und
  Arbeitsschritten erscheint statt einer kryptischen Kennung die E-Mail-Adresse; Gastkonten sind
  als „Gast" gekennzeichnet. So trifft man die richtige Person auf Anhieb.
- **Freigegeben für Nextcloud 35**: Die App läuft jetzt auch auf Nextcloud 35; das
  Plattformfenster ist auf 33–35 erweitert. Administratoren können ihre Nextcloud auf Version 35
  aktualisieren, ohne dass die App deaktiviert wird.

## [0.4.15] - 2026-09-17

### Fixed

- **Antwort-Postfach ließ sich nicht speichern** (#303): Das Laden und Speichern der Einstellungen
  unter „Antworten per E-Mail" scheiterte mit einem internen Serverfehler (HTTP 500), den die
  Oberfläche irreführend als „für Gastkonten nicht freigeschaltet" meldete. Ursache war ein
  Typkonflikt in Nextclouds App-Konfiguration: Der IMAP-Port wurde als Text gespeichert, aber als
  Zahl gelesen — was in Nextclouds typisiertem AppConfig eine Ausnahme wirft. Der Port wird jetzt
  typkonsistent gelesen; bestehende Einstellungen funktionieren ohne Eingriff. Der Verbindungstest
  war nie betroffen.

## [0.4.14] - 2026-09-15

### Added

- **Antworten per E-Mail** (#284–#287): Kundinnen und Kunden können direkt auf eine
  Benachrichtigungs-E-Mail antworten — die Antwort erscheint als Kommentar am Vorgang, und die
  Gegenseite wird wie gewohnt benachrichtigt. Der Deep-Link „Zum Vorgang" bleibt der Hauptweg, die
  Mail-Antwort ist der Bequemweg.
  - **Absender & Betreff** (#284): Mails tragen jetzt den Anzeigenamen „ProjektWerk – {Projekt}"
    (Adresse unverändert) und den Betreff-Präfix „[{Projekt}]".
  - **Antwort-Postfach (IMAP)** (#286): Neue Admin-Einstellung „Antworten per E-Mail" mit eigenem
    Postfach des Betreibers und „Verbindung testen"-Knopf. Es verlässt nichts die Instanz; das
    Passwort wird verschlüsselt gespeichert.
  - **Sichere Zuordnung** (#287): Antworten werden über einen Betreff-Token dem Vorgang zugeordnet,
    mit doppelter Absender-Gegenprüfung (Adresse **und** Mitgliedschaft) sowie Schutz gegen
    Automaten- und Schleifen-Mails.
- **Setup-Check „E-Mail-Server"** (#284): Die Administrationsübersicht warnt, wenn die Instanz
  keine E-Mails versenden kann — Kunden-Benachrichtigungen bleiben sonst still liegen.
- **WerkPlus-Grundlage** (#288): Stub für zwei Grenzen (Kundenprojekte, Boards je Projekt).
  **Standardmäßig ohne Wirkung** — die Grenzen greifen erst, wenn das künftige Entitlement-Backend
  sie setzt.

## [0.4.13] - 2026-09-14

### Added

- **„Meine Aufgaben" und „Projekte" in neuer Optik** (#276): beide Seiten in der einheitlichen
  Karten-Optik der App. „Projekte" ist jetzt ein vollständiges Verzeichnis mit denselben Kacheln
  wie der Überblick (Statusbalken, Zustand, „N diese Woche"); „Meine Aufgaben" zeigt gerahmte
  Karten-Listen mit Art-Pille und Fälligkeit.
- **Mitglieder dürfen Boards im Projekt anlegen** (#281): Ein neuer Projekt-Schalter erlaubt
  Mitgliedern (auch externen), ein weiteres Board im Projekt anzulegen und dessen Spalten und Titel
  selbst zu pflegen. Standardmäßig aus; die Sichtbarkeit bleibt unverändert (alle Projektmitglieder
  sehen alle Boards).

### Changed

- **Gäste können keine eigenständigen Projekte mehr anlegen** (#280): Nur vollwertige Konten legen
  Projekte an; für Gäste ist der Knopf ausgeblendet und die Anlage serverseitig gesperrt.

### Fixed

- **Favoritenstern auf der Projekte-Seite**: dezenter Icon-Toggle (gold, sonst Umriss) statt eines
  blau gefüllten Blocks (#276).
- **„Board hinzufügen"-Feld** übernahm den getippten Titel nicht (veraltete `:value`-Bindung), der
  Knopf blieb deaktiviert — auf `v-model` umgestellt.
- **Vorbereitung auf die kommende Nextcloud-Version** (#275): Test-Mocks für `getUserFolder()`
  plattformabhängig an den neuen `IUserFolder`-Rückgabetyp angepasst.

## [0.4.12] - 2026-09-12

### Fixed

- **Favoritenstern in der Projektkachel** stand bei angepinnten Projekten zentriert auf eigener
  Zeile über dem Namen und drückte ihn nach unten; jetzt wieder inline vor dem Namen („★ Projekt").
  Ursache und App-weiter Scan in `docs/rca/favoritenstern-projektkachel.md`.

### Removed

- **„Seit deinem letzten Blick" im Überblick** (#249) wieder entfernt. Nach dem Live-Test auf
  Produktiv: Das Dashboard ist eine Zustandsfläche („wo steht es"), der Abschnitt beantwortete eine
  Verlaufsfrage („was ist passiert, seit ich zuletzt schaute") — das passte weder ins Layout noch
  trug die persönliche Ebene genug gegenüber Kartenmarke im Board, Glocke und der Bewegung, die die
  Projektkacheln ohnehin schon zeigen.

## [0.4.11] - 2026-09-08

### Added

- **„Seit deinem letzten Blick" im Überblick** (#249). Ganz oben im Dashboard zeigt ein neuer
  Abschnitt projektübergreifend, welche Vorgänge seit dem eigenen letzten Blick neu angelegt oder
  geändert wurden — dieselbe Regel wie die Kartenmarke am Board (#79/#175), jüngste Änderung zuerst.

## [0.4.10] - 2026-09-02

### Added

- **Mehrere Boards pro Projekt** (#246). Ein Projekt kann jetzt mehr als ein Kanban-Board tragen:
  In der Board-Kopfzeile wählt ein Boards-Menü zwischen den Boards des Projekts, und Verwalter legen
  über „Board hinzufügen" weitere an. Mitglieder, Rollen, die beiden Projektordner, der Chat-Link und
  der fortlaufende Nummernkreis gelten projektweit und werden über alle Boards eines Projekts geteilt.
- **Beschreibung und Ergebnis am Arbeitsschritt** (#247). Ein Arbeitsschritt trägt neben der Aufgabe
  jetzt eine Beschreibungszeile und ein mehrzeiliges Ergebnis.
- **Mehr Kontext in Benachrichtigungs-Mails** (#248). Auslöser, Projekt und betroffener Arbeitsschritt
  stehen jetzt in der Mail.

### Changed

- **Einheitlicher Kopf** von Ticket-Board und Projekt-Dashboard (#245).

### Fixed

- **Deep-Links öffnen auch geschlossene Vorgänge** (#248). Ein per Mail verlinkter, bereits
  geschlossener Vorgang lässt sich jetzt direkt öffnen statt ins Leere zu führen.

### Security

- **Sichtbarkeit strukturell auf Projektebene verankert** (#246). Die Sichtbarkeitsregel
  (öffentlich/intern/privat) verbindet die Mitgliedschaft jetzt über das Projekt statt das einzelne
  Board — eine Datenbank-Invariante statt einer Zusage im Code, mit eindeutigen Indizes auf
  `(project_id, user_id)` und `(project_id, number)`. Ein Schreibwächter verhindert Vorgänge ohne
  gültige Projektzuordnung. Verhaltensneutral bei einem Board pro Projekt, durch die Leak-Matrix
  (180 Integrationstests) belegt.

## [0.4.9] - 2026-08-30

### Added

- **Überblick als Kennzahlen-Dashboard** (#226). Der Überblick zeigt die Projekte jetzt als
  Kacheln mit einer Kennzahlen-Karte darüber — Durchsatz (neu/erledigt je Woche mit Delta) und
  Projektzustand auf einen Blick, im WorkTime-KPI-Look.
- **Durchsatz-Verlauf als Sparklines** (#232). Neben den Durchsatz-Zahlen zeichnet eine
  30-Tage-Kurve (neu/erledigt) den Trend, dazu „▲ N diese Woche" je Projekt-Kachel.
- **Projekt-Dashboard als zweite Ebene** (#227). Ein Klick auf eine Projekt-Kachel öffnet ein
  Projekt-Dashboard (Status-Kacheln mit Überfällig-Zahl, Fortschritt, Phasen-Verteilung aus den
  echten Board-Spalten) statt direkt das Board; von dort führt „Board öffnen" weiter aufs Kanban.
- **`occ projektwerk:attachments:verify`** (#11). Meldet fehlplatzierte Anhänge mit Ist- und
  Soll-Ablageort, ohne eine Datei zu bewegen — der lesende Zwilling zu `attachments:relocate`,
  für den Blick vor dem Eingriff. Exit 0, wenn alles am richtigen Ort liegt, sonst 1.

### Changed

- **Gäste landen auf ihrem Board** (#234). Wer in allen Projekten Kundenseite ist, wird beim
  App-Start auf sein Board (bei mehreren auf die Projektliste) geleitet statt auf den internen
  Überblick. Der Überblick bleibt ein internes Werkzeug; die Zahlen darin waren ohnehin
  sichtbarkeitssicher, das ist Verteidigung in der Tiefe.
- **Durchsatz zählt verworfene Vorgänge nicht als erledigt** (#226). Ein mit „verworfen"
  abgeschlossener Vorgang erhöht die „Erledigt"-Zahl nicht mehr.

## [0.4.8] - 2026-08-25

### Added

- **@-Erwähnungen mit Autovervollständigung** (#202). Beim Tippen von `@` im Kommentarfeld
  erscheint eine Vorschlagsliste der Projektmitglieder; ein Klick oder die Eingabetaste
  fügt die Person ein. Die Liste kommt aus den ohnehin geladenen Projektdaten, nicht aus
  Nextclouds Personensuche, und funktioniert damit auch in Gast-Sitzungen.
- **Abschluss mit Ergebnis: erledigt oder verworfen** (#171). Ein Vorgang wird nicht mehr nur
  „geschlossen", sondern mit einem Ergebnis abgeschlossen. Karte und Detailansicht zeigen, ob
  er erledigt oder verworfen wurde.
- **„Auch abschließen?" beim Verschieben in eine Endspalte** (#172). Eine Spalte lässt sich in
  den Projekteinstellungen als Endspalte mit Ergebnis („erledigt"/„verworfen") markieren. Wird
  ein Vorgang dorthin verschoben, bietet die App an, ihn gleich mit diesem Ergebnis
  abzuschließen. Verschieben und Abschließen bleiben getrennte Handlungen; automatisch schließt
  die App nie.
- **„Verschieben nach …" im Karten-Menü** (#176). Neben Ziehen gibt es jetzt einen Menüweg, um
  einen Vorgang in eine andere Spalte zu verschieben. Tastatur und Screenreader kommen damit
  ohne Zieh-Geste aus.
- **Markdown-Werkzeugleiste über dem Beschreibungs-Editor** (#161). Fett, kursiv, Listen und
  Links per Knopf, statt die Zeichen von Hand zu setzen.
- **Reparaturschritt für abgebrochene Anhang-Umzüge** (#188). Blieb bei einem
  Sichtbarkeitswechsel ein Anhang im alten Ordner zurück (etwa weil er zwischenzeitlich
  gesperrt war), räumt ein Reparaturlauf das nach — automatisch beim App-Update und von Hand
  über `occ projektwerk:attachments:relocate`.

### Changed

- **Sichtbarkeits-Schalter im Segment-Look** (#219). Der Umschalter „Alle/Intern/Nur ich" im
  Vorgang folgt jetzt dem Segment-Stil aus WorkTime (graue Schiene, weiß hervorgehobenes
  aktives Feld). Erster Schritt der schrittweisen Annäherung an das WorkTime-Design.
- **Kopf des Vorgangs aufgeräumt** (#182). Die Aktions-Symbole (abschließen, löschen) sitzen
  jetzt in der Sichtbarkeits-Zeile; die Titelzeile trägt nur noch Titel und Stift.
- **Beschreibungs-Editor wächst mit dem Inhalt** (#160). Das Feld dehnt sich beim Tippen aus,
  statt in einem kleinen Kasten zu scrollen.

### Fixed

- **Eigene Bewegungen leuchten nicht mehr** (#175). Die Hervorhebung „seit deinem letzten Blick
  geändert" reagiert nicht mehr auf eigene Änderungen und Kommentare; neue, noch ungesehene
  fremde Vorgänge werden weiterhin markiert.


## [0.4.7] - 2026-08-20

### Added

- **GitHub-Überführung** (#12). Ein Vorgang lässt sich als GitHub-Issue anlegen („Nach GitHub
  überführen"); Nummer und Link bleiben am Vorgang. Der persönliche GitHub-Token wird verschlüsselt
  in „Meine Einstellungen" hinterlegt, das Ziel-Repository je Projekt in den Projekteinstellungen —
  dort per **Live-Suche** aus den zugänglichen Repositorys. Einseitig, kein Inhalts- oder
  Kommentar-Sync.
- **@-Erwähnungen in Kommentaren** (#202). Wer in einem Kommentar erwähnt wird, wird benachrichtigt
  — auch ohne vorherige Beteiligung, aber nur, wenn er den Vorgang sehen darf. Eigener, getrennt
  schaltbarer Anlass „Erwähnung" in „Meine Einstellungen".
- **Arbeitsschritte löschen** (#203). Ein Arbeitsschritt lässt sich über einen Papierkorb mit
  kurzer Rückfrage entfernen.
- **Anhänge ziehen mit der Sichtbarkeit um** (#185, #184). Beim Sichtbarkeitswechsel wandern die
  Anhänge in den passenden Ordner mit, statt den Wechsel zu blockieren; „Nur ich"-Vorgänge bekommen
  Anhänge im persönlichen Files-Bereich, dessen Ordner sich in „Meine Einstellungen" wählen lässt (#191).

### Changed

- **Einstellungsseiten mit linker Bereichs-Navigation** (#195, #196). „Meine Einstellungen" und die
  Projekteinstellungen sind in Bereiche gegliedert (gemeinsames Bauteil), statt alles in einer
  langen Spalte zu stapeln.
- **Benachrichtigungs-Mails aufgewertet** (#189). NC-gestyltes HTML mit Überschrift, Kontext und
  „Zum Vorgang"-Knopf; in der Empfängerzeile steht der Anzeigename statt der rohen Kennung.
- **Bearbeit-Ergonomie im Vorgang** (#200). Der Titel öffnet mit einem Klick; der
  Beschreibungs-Editor ist größer, setzt den Cursor ans Textende und scrollt ans untere Ende; der
  Stift steht rechts neben dem Text.

## [0.4.6] - 2026-08-18

### Added

- **Titel eines Vorgangs im Detail bearbeiten** (#169). Der Titel lässt sich jetzt direkt im Detail
  ändern, per Stift-Symbol oder Doppelklick. Er bleibt Pflichtfeld: ein leerer Titel wird nicht
  gespeichert.
- **Vorgänge abschließen und wieder öffnen** (#168). Ein Knopf im Detail-Kopf und im Karten-Menü
  schließt einen Vorgang ab. Abgeschlossene Vorgänge liegen unter „Ältere anzeigen" und lassen sich
  von dort wieder öffnen. Abschließen ist die Ablage, kein zusätzlicher Status.
- **Löschen mit Rückgängig** (#167). Vorgänge lassen sich im Detail und im Karten-Menü löschen.
  Direkt danach erscheint ein kurzer Hinweis mit „Rückgängig", der den Vorgang wiederherstellt.

### Changed

- **Nach dem Anlegen wählt man selbst, ob das Detail aufgeht** (#165). Bisher sprang die
  Oberfläche automatisch ins Detail (#146) — das las sich als überraschendes zweites Modal. Der
  Anlege-Dialog hat jetzt zwei Abschlüsse: „Anlegen" bleibt auf dem Board und hebt die neue Karte
  kurz hervor, „Anlegen und öffnen" führt wie bisher direkt ins Detail.

### Fixed

- **Der Verlauf am unteren Rand der Beschreibung erschien auch bei vollständig sichtbarem Text**
  (#163). Der Fade-Deckel hing an keiner Bedingung und blendete so die letzte Zeile kurzer
  Beschreibungen grundlos aus, ohne dass ein „Mehr anzeigen"-Knopf zum Aufklappen da war. Der
  Deckel folgt jetzt derselben Bedingung wie der Knopf (`textZuHoch`): Beides nur, wenn wirklich
  etwas verborgen ist.

## [0.4.5] - 2026-08-16

### Added

- **Zuständige Person schon beim Anlegen wählen** (#146) — der Anlege-Dialog bekommt ein Feld
  „Zuständige Person". Die Auswahl folgt der gewählten Sichtbarkeit: bei einem öffentlichen Vorgang
  alle Mitglieder, bei einem internen nur die eigene Seite, bei einem Entwurf nur man selbst. Nach
  dem Anlegen öffnet sich direkt die Detailansicht, wo Anhänge und Arbeitsschritte möglich sind.
- **Dateien per Drag-and-drop anhängen** (#150) — Dateien lassen sich auf den Anhang-Bereich eines
  Vorgangs ziehen, statt über den Auswahl-Dialog zu gehen. Mehrere Dateien auf einmal sind möglich;
  der Auswahl-Knopf bleibt daneben bestehen.
- **Tickets per Drag & Drop zwischen Spalten ziehen** (#11) — Karten lassen sich mit der Maus oder
  per Langdruck am Touchgerät von Spalte zu Spalte ziehen. Das Menü „Verschieben nach …" und die
  Tastatur bleiben der gleichwertige, barrierefreie Weg.

### Changed

- **Die Wartemarke hängt ihre Intensität an die Fälligkeit** (#144) — solange die vereinbarte Frist
  läuft (oder keine gesetzt ist), bleibt die Marke ruhig und informativ; erst wenn die Fälligkeit
  gerissen ist, wird sie zur kräftigen Warn-Marke. Beidseitig gleich: Der Kunde sieht dieselben zwei
  Stufen. Weiterhin gerechnet, nichts gespeichert.

## [0.4.4] - 2026-08-16

### Added

- **Einrichtungsassistent beim Anlegen eines Projekts** (#63) — der Ein-Schritt-Dialog wird durch
  einen mehrschrittigen Assistenten ersetzt: Projekt (Titel, Beschreibung), die zwei Seiten (beide
  Firmennamen), Mitglieder (Personensuche mit Rolle), Spalten (die angelegten Standardspalten) und
  Projektchat. Das Projekt entsteht nach dem ersten Schritt; die weiteren Schritte konfigurieren es
  und lassen sich überspringen, indem man sie leer lässt und weitergeht. „Rest später" speichert den
  aktuellen Schritt und springt ins Projekt.
- **Hinweis auf die Herkunft von Gastkonten im Mitglieder-Schritt** (#74) — beim Hinzufügen einer
  Person, die noch kein Nextcloud-Konto hat, führt ein Komfort-Link in die Dateien-App, wo eine
  Freigabe an eine E-Mail-Adresse ein Gastkonto entstehen lässt. Die App legt dabei selbst keine
  Freigabe und kein Konto an.

## [0.4.3] - 2026-08-15

### Added

- **Mitglied aus einem Projekt entfernen** (#143) — in den Projekteinstellungen mit einem
  Entfernen-Knopf je Person; der Eigentümer lässt sich nicht entfernen. Eine bezifferte Rückfrage
  nennt vorab, wie viele **private** Vorgänge dieser Person dabei gelöscht werden (§5.29); interne
  und öffentliche Vorgänge bleiben dem Projekt erhalten, offene Zuweisungen werden aufgehoben. Der
  Aufräumweg ist board-begrenzt und lässt andere Projekte der Person unangetastet.

### Fixed

- **Gast-Konten zeigten in der Mitgliederliste ihren rohen 64-Zeichen-Hash** als Unterzeile (#143).
  Die technische Kennung wird für Gäste jetzt ausgeblendet; der aufgelöste Name trägt die Zeile.
- **Der „Ordner anlegen"-Knopf im Ordner-Wähler war abgeschnitten** („Ordner an…", #145). Das
  Eingabefeld schrumpft jetzt, der Knopf behält seine volle Beschriftung.

## [0.4.2] - 2026-08-15

### Added

- **Ordner-Wähler für die Dateiablage** (#139) — beide Projektordner lassen sich jetzt über einen
  Wähler **auswählen und anlegen**, statt nur einen Pfad einzutippen. Der Wähler steigt durch die
  eigenen Nextcloud-Ordner, legt mit „Neuer Ordner" einen an und übernimmt die Auswahl direkt. Er
  ist selbst gebaut (über WebDAV), weil Nextclouds nativer FilePicker sich nicht ins IIFE-Bundle
  ziehen lässt (dynamischer Import vs. Vite 8/Rolldown) — dieselbe Werkzeuggrenze wie beim
  Personen-Picker. Das Textfeld bleibt als Anzeige und Rückfallweg.

## [0.4.1] - 2026-08-15

### Fixed

- **Ein Projekt liess sich über die Oberfläche gar nicht anlegen** (#135). Der
  `createBoard`-Endpunkt war im Frontend nie verdrahtet — kein Knopf, keine Route, kein
  Aufrufer; Boards entstanden bis dahin nur über den Test-API-Helfer. Auf der frisch
  ausgelieferten Produktivinstanz (erster echter Nutzer, null Boards) war die App damit ohne
  Weg nach vorn. Jetzt trägt die Projekte-Ansicht einen „Neues Projekt"-Knopf in der Kopfzeile
  und im Leerzustand; nach dem Anlegen wird gleich ins neue Board gewechselt. Ein E2E-Test legt
  ein Projekt aus dem Leerzustand über die UI an — der Weg, den bisher kein Test ging.

## [0.4.0] - 2026-08-15

Erste Auslieferung auf die Produktivinstanz. MVP-Stand: mit dieser Version lassen sich
echte Kundenprojekte führen. Deklarierte PHP-Untergrenze ist 8.3 — die AIO-Instanz läuft
auf NC 34 mit PHP 8.3, anders als die offiziellen Images.

### Added

- **Der Überblick ist der Einstieg** (#76, #119, #120, #116, #115) — die Startseite zeigt in
  einer Zeilenform, was **auf die Kundenseite wartet**, **meine eigenen Vorgänge** und was
  **bei niemandem liegt**; Projekte lassen sich in die Seitenleiste **anpinnen**, und eine
  Stillstand-Marke zeigt ruhende Projekte. Die Frage ist eine andere als bei „Meine Aufgaben":
  dort geht es um *was ich zu tun habe*, hier um *woran das Projekt hängt*.
- **„Seit deinem letzten Blick geändert"** (#79) — ein neutraler Punkt an der Karte, sobald
  sich ein Vorgang seit dem letzten Öffnen verändert hat (Feld oder Kommentar); er geht beim
  Öffnen aus. Nie geöffnet heißt kein Punkt — der Lesestand wird je Person geführt und läuft
  durch dieselbe Sichtbarkeitsprüfung wie jede Ticket-Abfrage.
- **Fälligkeit am Vorgang** (#72) — ein Fälligkeitsdatum am Ticket selbst, nicht nur am
  einzelnen Arbeitsschritt; überfällige Vorgänge stehen in „Meine Aufgaben" und im Überblick
  oben.
- **Kommentar und Abschluss benachrichtigen** (#98) — bis dahin erreichte einen nach dem
  einmaligen Rundruf beim Anlegen nichts mehr, außer man bekam etwas zugewiesen: Die Kundenseite
  schrieb, und niemand erfuhr es. Wer benachrichtigt wird, folgt aus dem **Handeln** und nicht aus
  einer gepflegten Liste — beteiligt ist, wer den Vorgang angelegt hat, wer verantwortlich ist, wer
  einen Arbeitsschritt daran hat oder wer kommentiert hat. Vier Quellen, eine Menge, keine neue
  Tabelle.
- **Bündelung durch Unterdrücken** — die erste Kommentar-Mail geht sofort raus, jede weitere an
  dieselbe Person zum selben Vorgang bleibt 30 Minuten aus; die Glocke läuft weiter. Zuweisungen
  werden nie unterdrückt. Ein Digest wurde verworfen: Er machte cron für den Normalfall tragend,
  und für einen Gast ist die Mail der einzige Kanal, der ankommt.

- **Anhänge am Vorgang** (Phase 5 Teil B) — eine Datei landet in dem Projektordner, der zur
  Sichtbarkeit ihres Vorgangs gehört. Flache Ablage mit Vorgangsnummer davor
  (`0042_angebot.pdf`), bei Namensgleichheit wird gezählt statt überschrieben: Zwei Personen,
  die am selben Tag „scan.pdf" anhängen, dürfen einander nicht die Datei wegnehmen. Gespeichert
  wird die **Datei-ID**; der Verweis führt in Nextclouds eigene Dateiansicht, es gibt **keinen
  eigenen Downloadweg** — wer die Datei sehen darf, entscheidet Nextcloud.

  **Für Vorgänge ohne Ablageort gibt es keine Anhänge.** Ein interner Vorgang der Kundenseite
  und ein „Nur ich"-Vorgang haben keinen Ordner, in dem die Datei genauso eng läge; einen der
  beiden vorhandenen zu nehmen hieße, sie jemandem hinzulegen, der den Vorgang nicht sehen
  darf. Die App lehnt dann ab, statt einen Ort zu raten.

  **Lösen löst nur die Verknüpfung.** Die Datei bleibt liegen, wo sie liegt — die App löscht
  nie (§5.18). Der Rückfragedialog sagt das ausdrücklich, damit niemand „lösen" für
  „wegräumen" hält.

  Eine gesperrte Datei und ein vollgelaufenes Konto antworten mit einer eigenen Meldung statt
  mit einem 500: `LockedException` und `NotEnoughSpaceException` erben **nicht** von
  `NotPermittedException` — beide hängen direkt an `\Exception`, und ohne eigenen Fang schlägt
  ein paralleler Zugriff als „Antwort war kein JSON" durch.
- **Die Sichtbarkeit eines Vorgangs mit Anhängen lässt sich nicht ändern** (§3.10 Stufe 1).
  Das ist der einzige Punkt, an dem ein Leck **physisch** würde: Läge die Datei erst in
  `90_Austausch`, hätte die Kundenseite sie gesehen, und keine spätere Codekorrektur nähme das
  zurück. Ein Umzug der Dateien ist nicht transaktional zur Datenbank, und §11.3 ist
  unbeantwortet — bis Spike S2 das klärt, wird gar nicht erst verschoben. Die Absage steht
  **vor** der Bestätigung: `visibility-impact` liefert die Zahl längst mit, und eine Warnung zu
  bestätigen, die ohnehin abgewiesen würde, wäre ein Handgriff ohne Wirkung.
- **Dateiablage in den Projekteinstellungen** — die beiden Projektordner lassen sich am Board
  hinterlegen. Die Spalten dafür stehen seit Migration 1, gesetzt hat sie bisher nichts; ohne
  sie hätte ein Anhang keinen Ort, an den er gehört. Eingetragen wird ein **Pfad**, gespeichert
  wird die **Datei-ID** — wer den Ordner später umbenennt, lässt eine Beschriftung veralten und
  keine Verknüpfung reißen. Der Server löst auf und antwortet mit dem kanonischen Pfad; ein
  Ordner, der nicht existiert, keiner ist oder nicht beschreibbar ist, wird beim Eintragen
  abgewiesen und nicht erst beim ersten Anhang. Ein leeres Feld entfernt die Zuordnung — der
  Ordner selbst bleibt unangetastet, die App löscht nicht (§5.18).

  Welcher der beiden Ordner für einen Vorgang zuständig ist, folgt aus seiner Sichtbarkeit und
  steht an **einer** Stelle (`ProjectFolderService::locationFor`). Ein interner Vorgang der
  Kundenseite und ein „Nur ich"-Vorgang bekommen ausdrücklich **keinen** — für sie gibt es
  folgerichtig auch keine Anhänge (§3.10).

  **Ohne Nextclouds Dateiwähler, und das ist eine Werkzeuggrenze, keine Entwurfsentscheidung:**
  `@nextcloud/dialogs` lädt die Auswahl über `import()` nach, und ein IIFE-Bundle verträgt
  keine Codeaufteilung. Mit Vite 8/Rolldown bricht der Build daran ab — `codeSplitting: false`,
  die Option, die die Fehlermeldung selbst vorschlägt, greift bei einem gewöhnlichen `import()`,
  bei diesem Paket nicht. Ein Wähler lässt sich später davorsetzen, ohne ein gespeichertes Feld
  anzufassen.
- **Board-Oberfläche**: Projektliste, Board mit Spalten und Karten, Ticket-Detail als Overlay.
  „Verschieben nach …" im Kartenmenü ist der einzige Verschiebeweg — Drag & Drop kommt in
  Phase 7, die Alternative ohne Ziehen war zuerst da
- **Sichtbarkeit ändern** samt Rückfrage mit konkreten Namen und Zahlen. Ob zurückgefragt wird,
  entscheidet der Server über `visibility-impact`: Das Frontend kennt die Rangfolge der drei
  Stufen nicht, sonst stünde die Sichtbarkeitsregel ein zweites Mal im Code. Hochstufen läuft
  ohne Rückfrage durch und bleibt kurz widerrufbar
- **Deep-Link `/t/{id}`**, fragmentfrei und mit Rechteprüfung. Ticket unbekannt, verborgen und
  fremdes Projekt ergeben dieselbe Antwort — wer eine Zahl im Link hochzählt, lernt nichts.
  Aus abgemeldetem Zustand in einer Gast-Sitzung nachgewiesen
- **Projekteinstellungen**: Projekt, Spalten, Mitglieder und Archiv. Spaltenreihenfolge über
  Hoch/Runter statt Ziehen
- **Spalte entfernen — immer mit Zielspalte, nie mit Ticketverlust.** Eine Spalte enthält
  womöglich Vorgänge, die der Löschende nicht sehen darf; eine Rückfrage könnte dann nur
  zwischen zwei Fehlern wählen — eine Zahl über alle verriete Verborgenes, eine Zahl über die
  sichtbaren löschte ungefragt mehr, als sie ankündigt. Deshalb wird nicht gelöscht, sondern
  verschoben: Die Zielspalte ist Pflicht und ohne Vorbelegung, alle Vorgänge wandern dorthin
  (auch die verborgenen und die weich gelöschten), erst dann fällt die leere Spalte weg.
  Verschieben und Wegfallen stehen in einer Transaktion. **Nur der Board-Eigentümer**, nicht
  jeder mit Verwaltungsrecht — und ausdrücklich keine Admin-Ausnahme
- **Kontensuche** für das Hinzufügen von Mitgliedern — eigener Endpunkt statt Nextclouds
  Personensuche, die in Gast-Sitzungen prinzipbedingt leer bliebe. Achtet
  `shareapi_allow_share_dialog_user_enumeration`
- **Kommentare** in Markdown, mit der Sichtbarkeit des Vorgangs. Sie haben keine eigene —
  gelesen werden sie weiter über `ticket#show` aus der gefilterten Ticketmenge, neu sind nur
  Schreibwege. **Ändern und Löschen kann nur die verfassende Person**, ohne Ausnahme für
  Verwaltungsrecht oder Board-Eigentum; der Preis dafür ist benannt: Ein Versehen bleibt
  stehen, wenn die Person das Board verlassen hat. Gelöscht wird hart, es gibt keinen
  Papierkorb. Ein hineinkopierter Dateilink wird **nicht** in eine Vorschau aufgelöst
  (`interactive` bleibt aus) — was hinter ihm steckt, entscheiden Nextclouds Freigaben und
  nicht die Sichtbarkeit des Vorgangs. Das ist einem Kunden gegenüber zu benennen, bevor
  Phase 5 vorgeführt wird. Markdown mit `remark-gfm`: Tabellen, Aufgabenlisten und
  Durchstreichen rendern, statt als Striche im Text zu landen
- **Arbeitsschritt anlegen mit Zuständiger und Fälligkeit in einem Zug.** Vorher legte man an
  und wies danach zu; die Fälligkeit ließ sich über die Oberfläche **gar nicht** setzen, nur
  anzeigen. Der schnelle Weg bleibt: Beide Felder sind leer vorbelegt, Enter sendet ab.
  Nebeneffekt, erwünscht — die Uhr „wartet seit" beginnt jetzt beim Anlegen statt beim
  Zuweisen. Auf schmalen Bildschirmen teilen sich Zuständige und Fälligkeit **eine** Zeile:
  gestapelt wäre aus jedem Schritt ein Block von drei Zeilen geworden, und der Großteil davon
  wären leere Felder gewesen
- **Arbeitsschritte** mit Titel, Zuweisung, Fälligkeit und erledigt. Wer einen Schritt bekommen
  darf, folgt aus der Sichtbarkeitsregel und kommt vom Server; bei einem öffentlichen Vorgang
  stehen beide Seiten gemeinsam und ohne Warnung in der Liste
- **„Wartet auf Kunde"** — gerechnet, nie gespeichert. Marke über dem Titel, im Detail als Satz
  mit Namen, Filterschalter „Nur wartend" mit Zählanzeige. In der Kundenansicht neutral
  formuliert (`wartet auf euch`, `liegt bei`)
- **„Meine Aufgaben"** — projektübergreifend, laut §9 die Startseite des Kunden. Zwei Abschnitte:
  *Meine Arbeitsschritte* (mir zugewiesen, offen) und *Meine Vorgänge* (verantwortlich oder
  mitarbeitend), jede Zeile mit Vorgang und Projekt als Herkunft. Ein Kästchen erledigt einen
  Schritt, ohne die Ansicht zu verlassen. Sortiert nach Fälligkeit, Überfälliges dadurch oben;
  ohne Fälligkeit ans Ende. Beide Abschnitte kommen aus **einer** Antwort, und die Rolle bildet
  `TicketScope` je Board — dieselbe Person kann in einem Projekt intern und im anderen extern
  sein
- **Ältere Erledigte als Sicht, nicht als Ablageort.** `closed_at` bleibt die einzige Wahrheit;
  ein Archiv als dritter Zustand hätte die Verdopplung von „erledigt" verdreifacht. Je Spalte
  bleiben die zuletzt geschlossenen zehn stehen, der Rest steht hinter „N ältere Vorgänge
  anzeigen". **Anzahl statt Alter** — unbedienbar macht ein Board die Menge der Erledigten, nicht
  ihr Alter, und eine Zeitgrenze verhielte sich ausgerechnet an beiden Enden falsch. Kein neues
  Feld, keine Migration, keine Einstellung
- **Weiches Löschen**: `deleted_at`, ausgewertet allein in `TicketScope::apply()`. Kein
  Papierkorb in der App — der wäre ein zweiter Ort, an dem Tickets leben. Wiederhergestellt
  wird per `occ projektwerk:ticket:restore`
- Anzeigename kommt vom Server (`resolvedName`): Übersteuern an der Mitgliedschaft, sonst der
  Name aus Nextcloud, sonst die Kennung
- Projektgerüst: Vue 3 + Vite + TypeScript + @nextcloud/vue 9, PHP 8.4+ mit OCP-APIs
- CI: `node` (Typecheck, vitest, Build) und `phpunit` (PHP 8.4/8.5 gegen alle in
  `info.xml` deklarierten ocp-Versionen), dazu `canary`, `claude` und `claude-code-review`
- Datenmodell: Migration 1 mit allen zehn Tabellen (Präfix `pwerk_`) und sechzehn Indizes.
  Läuft auf SQLite, MySQL 8.4 und PostgreSQL 16 durch
- Zugriffsschicht: `ViewerContext`, `BoardAccess`, `TicketScope`. Die Sichtbarkeitsregel
  steht als JOIN an genau einer Stelle; `TicketMapper` hat keine kontextfreie Lesemethode,
  die vier Kinder-Mapper nur `findForTickets()` und `countForTickets()`
- Leak-Matrix: DB-gestützter CI-Wächter über fünf Betrachter und alle sechzehn Lesepfade,
  einschließlich Zählern. Ein Vollständigkeitstest lässt jeden nicht registrierten Lesepfad
  und jede nicht registrierte GET-Route fallen
- Setup-Checks: `InstanceConfigCheck` (Cron-Modus, `overwrite.cli.url`, `mail_smtptimeout`)
  und `GuestsWhitelistCheck` (ProjektWerk und Viewer auf der Freigabeliste der Guests-App).
  Beide melden nur und schreiben nicht

### Fixed

- **Verwaiste Anhänge (#9).** Eine Datei, die jemand im Dateibaum gelöscht oder weggeschoben
  hatte, stand in der Anhangliste weiter mit ihrem Namen und einem toten Link. Ein Anhang, dessen
  Datei nicht mehr auffindbar ist, zeigt jetzt „Datei nicht mehr vorhanden" statt eines Links; die
  übrigen Dateioperationen — allen voran das Lösen zum Aufräumen — bleiben unberührt
- **Eine Fälligkeit ließ sich setzen, aber nie wieder löschen.** `StepController::update` baute
  seine Änderungsliste aus allem, was `!== null` war — und verwarf damit genau das ausdrückliche
  „Frist entfernen". Dieselbe Falle war für die Zuweisung schon einmal behoben worden; für die
  Fälligkeit fiel sie erst auf, als das Feld überhaupt aus der Oberfläche heraus zu bedienen war.
  Beide Felder laufen jetzt über dieselbe `array_key_exists`-Prüfung, und ein Controller-Test hält
  fest, dass ein ausdrückliches `null` durchkommt
- **Ein Verbindungsabbruch meldete sich auf Englisch.** Axios legt bei fehlender Antwort
  `Network Error` bei, und das stand wörtlich vor dem Nutzer — beim häufigsten aller Fehler und in
  einer durchgehend deutschen Oberfläche. Betraf jeden Aufruf der App, aufgefallen an der
  Aufgabenansicht. Die Meldung des Servers behält Vorrang, wo es eine gibt
- **Auf dem Handy verdeckte der Navigations-Umschalter jede Überschrift** — aus „Projekte" wurde
  sichtbar „ojekte". Betraf alle vier Ansichten; jetzt macht ihm die Kopfzeile Platz, ohne dass die
  Liste darunter Breite verliert
- Teleportierter Dialoginhalt trug die App-Klasse nicht in sich. `NcModal` und `NcDialog`
  hängen ihren Inhalt an den `body`, wo `.app-projektwerk` kein Vorfahr mehr ist — im Overlay
  griff dadurch keine einzige CSS-Regel. Ein Wächter prüft das jetzt über den Quelltext
- Versionskonflikt (409) bekommt überall dieselbe Antwort; das Board lädt nach, statt zum
  Neuladen aufzufordern
- Spaltenname wird beim Verlassen des Feldes gespeichert statt bei jedem Tastendruck
- Zuweisung eines Arbeitsschritts liess sich nicht mehr entfernen: `getParam()` prüft mit
  `isset()` und kann ein ausdrückliches `null` nicht von „nicht genannt" unterscheiden

### Changed

- **`notify_prefs.channel` heißt `pref_key`** (#98, Migrationen 3 und 4) — die Spalte trug Kanäle
  *und* Anlässe; mit fünf Anlässen gegen zwei Kanäle verdeckte der Name mehr, als er benannte.
  Vor dem ersten Release, danach wäre es eine Migration auf fremden Installationen.

- Plattformfenster auf Nextcloud 33–34 und PHP 8.3 festgelegt (#132). Nextcloud 32 erreicht im
  September 2026 sein Lebensende; eine Untergrenze, die vor dem ersten Release stirbt, ist keine.
  Die PHP-Grenze lag zwischenzeitlich bei 8.4, ist aber auf 8.3 gesenkt: Die AIO-Produktivinstanz
  liefert auf NC 34 PHP 8.3, und mit 8.4 verweigerte sie die Aktivierung

### Notes

- Ohne UI: Phase 1 liefert Fundament und Wächter, nichts Vorführbares
