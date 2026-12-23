<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\Access\TicketScope;
use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Db\CommentMapper;
use OCA\Projektwerk\Db\MailOutbox;
use OCA\Projektwerk\Db\NotifyPref;
use OCA\Projektwerk\Db\NotifyPrefMapper;
use OCA\Projektwerk\Db\Report;
use OCA\Projektwerk\Db\StepMapper;
use OCA\Projektwerk\Db\Ticket;
use OCA\Projektwerk\Db\TicketMapper;
use OCA\Projektwerk\Notification\Notifier;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/**
 * Wer wovon erfährt — und wer ausdrücklich nicht.
 *
 * Diese Klasse ist die **einzige** Stelle, an der eine Benachrichtigung
 * entsteht. Sie führt Glocke und Mail zusammen, hält beide auseinander (jede
 * hat ihren eigenen Schalter) und trägt die drei Regeln, die §5.21 aufstellt:
 *
 * 1. **Zu `private`-Vorgängen wird nichts versendet.** Nicht „an niemanden
 *    ausser dem Ersteller", sondern gar nichts — es gibt niemanden, der sie
 *    sehen darf ausser ihm, und er löst sie selbst aus.
 * 2. **Niemand wird über die eigene Handlung benachrichtigt.** Wer sich selbst
 *    einen Vorgang zuweist, braucht keine Mail darüber.
 * 3. **Jede Benachrichtigung durchläuft dieselbe Sichtbarkeitsprüfung wie eine
 *    Ticket-Abfrage.** Bei der Glocke geschieht das erst beim Anzeigen
 *    ({@see Notifier}); bei der Mail hier, beim Auslösen.
 *
 * **Was NICHT auslöst:** Verschieben und das Abhaken einzelner Schritte. Das
 * ist eine Produktentscheidung und keine Auslassung — ein Board, das bei jeder
 * Bewegung mailt, wird nach zwei Tagen stummgeschaltet, und danach kommt auch
 * das an, was gezählt hätte.
 *
 * **Kommentare lösen seit #98 aus**, und das Schliessen ebenfalls. §21 hatte
 * beides ausgeschlossen; die Folge im Einsatz war, dass einen nach dem Rundruf
 * beim Anlegen nichts mehr erreichte, ausser man bekam etwas zugewiesen — die
 * Kundenseite schrieb, und niemand erfuhr es.
 */
class NotificationService {

	public function __construct(
		private MailDispatcher $mail,
		private NotifyPrefMapper $prefs,
		private IManager $notifications,
		private IFactory $l10nFactory,
		private IURLGenerator $urls,
		private LoggerInterface $logger,
		// **Hinten angehaengt, nicht eingeschoben.** Die Reihenfolge der
		// Konstruktorargumente ist hier Teil der Schnittstelle: Tests bauen den
		// Dienst von Hand. Ein Einschub in der Mitte laesst sie mit einer
		// Typfehlermeldung auflaufen, die auf die falsche Stelle zeigt.
		private StepMapper $steps,
		private CommentMapper $comments,
		// Hinten angehängt (siehe oben): baut Betreff, Satz und Metazeile und
		// wird vom Nachversand geteilt (#248, Teil 2).
		private MailComposer $composer,
		// Hinten angehängt (siehe oben): beantwortet „sieht diese Person den
		// Vorgang" über die eine Sichtbarkeitsregel.
		private TicketMapper $tickets,
		private BlockService $blocks,
	) {
	}

	/**
	 * Eine Zuweisung ankündigen — Glocke sofort, Mail vorgemerkt.
	 *
	 * **Gibt die vorgemerkten Zeilen zurück, statt selbst zu senden.** Der
	 * Aufrufer steckt in einer Transaktion; gesendet wird erst danach, über
	 * {@see deliver()}. Diese Trennung ist der Grund, warum ein toter
	 * Mailserver das Speichern nicht mitreisst.
	 *
	 * @param Ticket $ticket Der Vorgang, um den es geht.
	 * @param string $recipientUid Wer benachrichtigt wird.
	 * @param string $actorUid Wer die Handlung ausgelöst hat.
	 * @param string $event Einer der `EVENT_*`-Werte aus {@see MailOutbox}.
	 * @param string|null $stepTitle Bei einer Schritt-Zuweisung der Schritt-Titel, sonst null.
	 * @return MailOutbox[] Was nach dem Commit zu senden ist.
	 */
	public function announce(Ticket $ticket, string $recipientUid, string $actorUid, string $event, ?string $stepTitle = null, ?string $actorVia = null): array {
		if (!$this->greift($ticket, $recipientUid, $actorUid, $event)) {
			return [];
		}

		return $this->zustellen($ticket, $recipientUid, $actorUid, $event, $stepTitle, $actorVia);
	}

	/**
	 * Zustellen, **nachdem** {@see greift()} schon ja gesagt hat — Glocke und
	 * vorgemerkte Mail-Zeile.
	 *
	 * Von {@see announce()} getrennt, damit {@see announceComment()} den Anlass
	 * genau einmal prüfen kann: Dort wird `greift()` für die Vorrang-Entscheidung
	 * ohnehin gebraucht, und ein zweites Mal durch `announce()` wäre eine
	 * doppelte Auswertung derselben Frage.
	 *
	 * @param string $event Einer der `EVENT_*`-Werte aus {@see MailOutbox}.
	 * @return MailOutbox[] Die Mail-Zeile, falls eine entsteht; sonst leer.
	 */
	private function zustellen(Ticket $ticket, string $recipientUid, string $actorUid, string $event, ?string $stepTitle = null, ?string $actorVia = null): array {
		$this->bell($ticket, $recipientUid, $event);

		$zeile = $this->mail->queue($recipientUid, (int)$ticket->getId(), $event, (int)$ticket->getBoardId(), $actorUid, $stepTitle, $actorVia);

		return $zeile === null ? [] : [$zeile];
	}

	/**
	 * Greift dieser Anlass für diese Person überhaupt?
	 *
	 * Die zwei Bedingungen, die **vor** jedem Kanal stehen: die Regeln aus §5.21
	 * (privat / eigene Handlung / gültiger Empfänger) und der Projekt-Schalter
	 * für genau diesen Anlass. Sind beide erfüllt, entsteht mindestens auf einem
	 * Kanal etwas — sonst gar nichts.
	 *
	 * **Warum das eine eigene Methode ist** (#347): Ob eine Erwähnung eine Person
	 * erreicht, lässt sich am Rückgabewert von {@see announce()} nicht ablesen —
	 * der führt nur die Mail-Zeile, nicht die Glocke, und ist bei abgeschaltetem
	 * Mail-Kanal oder gedrosselter Mail leer, obwohl die Glocke lief. Wer daran
	 * entscheidet, ob die allgemeine Kommentar-Nachricht entfällt, träfe die
	 * „nur Glocke"-Person doppelt. Die Vorrang-Entscheidung in
	 * {@see announceComment()} fragt deshalb diesen Anlass, nicht die Zeile.
	 *
	 * @param string $event Einer der `EVENT_*`-Werte aus {@see MailOutbox}.
	 */
	private function greift(Ticket $ticket, string $recipientUid, string $actorUid, string $event): bool {
		if (!$this->darfBenachrichtigtWerden($ticket, $recipientUid, $actorUid)) {
			return false;
		}

		// Wer die schreibende Person blockiert hat, hört von deren Kommentaren und Erwähnungen nichts;
		// Zuweisungen kommen weiter an, sonst bliebe Arbeit liegen.
		if (in_array($event, [MailOutbox::EVENT_COMMENT_ADDED, MailOutbox::EVENT_COMMENT_MENTION], true)
			&& isset($this->blocks->blockedBy($recipientUid)[$actorUid])) {
			return false;
		}

		// **Wovon** — je Projekt, mit globaler Vorgabe. Der Anlass entscheidet
		// zuerst; wer diesen Anlass in diesem Projekt nicht will, bekommt auf
		// keinem Kanal etwas.
		return $this->prefs->isEnabled($recipientUid, $event, (int)$ticket->getBoardId());
	}

	/**
	 * Ein Kommentar: der Rundruf an die Beteiligten und die @-Erwähnungen, mit
	 * **Vorrang für die Erwähnung** (#347).
	 *
	 * Wer erwähnt wird **und von der Erwähnung erreicht wird**, bekommt nur diese
	 * — nicht zusätzlich die allgemeine `comment_added`-Nachricht; sonst zwei
	 * Mails und zwei Glocken für ein und dieselbe Handlung. Entscheidend ist
	 * „erreicht die Erwähnung" ({@see greift()}), **nicht** „hat die Erwähnung
	 * eine Mail-Zeile ergeben": Wer `comment_mention` abgeschaltet hat, wird von
	 * ihr nicht erreicht und bleibt deshalb im Rundruf — seine `comment_added`
	 * geht normal raus.
	 *
	 * Die sichtbar geschnittene Erwähntenliste reicht der Aufrufer herein: Welche
	 * Kennung den Vorgang sehen darf, beantwortet dort `assignableFor()` — die
	 * eine Stelle dafür.
	 *
	 * @param Ticket $ticket Der Vorgang.
	 * @param string $actorUid Wer kommentiert hat.
	 * @param string[] $mentionUids Die erwähnten, sichtberechtigten Kennungen.
	 * @return MailOutbox[] Was nach dem Commit zu senden ist.
	 */
	public function announceComment(Ticket $ticket, string $actorUid, array $mentionUids, ?string $actorVia = null): array {
		// Erst die Erwähnungen — und zugleich merken, wen sie tatsächlich
		// erreichen. Nur diese fallen aus dem Rundruf. `greift()` wird je Person
		// genau einmal ausgewertet: Es entscheidet den Ausschluss und schaltet
		// zugleich die Zustellung frei.
		$erwaehnt = [];
		$erreicht = [];
		foreach (array_values(array_unique($mentionUids)) as $uid) {
			if (!$this->greift($ticket, $uid, $actorUid, MailOutbox::EVENT_COMMENT_MENTION)) {
				continue;
			}
			$erreicht[] = $uid;
			$erwaehnt = [...$erwaehnt, ...$this->zustellen($ticket, $uid, $actorUid, MailOutbox::EVENT_COMMENT_MENTION, null, $actorVia)];
		}

		$vorgemerkt = $this->announceToInvolved($ticket, $actorUid, MailOutbox::EVENT_COMMENT_ADDED, $erreicht, $actorVia);

		return [...$vorgemerkt, ...$erwaehnt];
	}

	/**
	 * Einen Anlass an **alle Beteiligten** ankündigen.
	 *
	 * **Das Abo entsteht aus dem Handeln, nicht aus einer Liste** (#98).
	 * Beteiligt ist, wer den Vorgang angelegt hat, wer für ihn verantwortlich
	 * ist, wer einen Arbeitsschritt daran hat oder wer kommentiert hat. Vier
	 * Quellen, eine Menge — kein Schreibpfad, keine Tabelle, nichts, was
	 * veralten kann. Wer nachträglich einen Schritt bekommt, ist ab dann dabei;
	 * wer nie etwas tut, ist nie dabei.
	 *
	 * Eine Beteiligtenliste zum Pflegen wurde ausdrücklich verworfen: Sie
	 * funktioniert erst, wenn jemand sie gefüllt hat, und veraltet danach.
	 *
	 * **Bei den Arbeitsschritten zählt jeder je zugewiesene, auch der
	 * abgehakte.** Wer beim Erledigen aus dem Abo fiele, verpasste die Antwort
	 * auf den eigenen Kommentar — der falsche Moment zum Stummschalten.
	 *
	 * Die Kinder kommen über `findForTickets([...])` und damit über den einzigen
	 * Lesepfad, den {@see \OCA\Projektwerk\Db\TicketChildMapper} anbietet. Eine
	 * Methode „die Schritte zu Vorgang 42" gibt es dort bewusst nicht, und dieser
	 * Dienst ist kein Grund, sie einzuführen: Der Vorgang, dessen Kennung hier
	 * hineingeht, wurde vom Aufrufer bereits über den gefilterten Weg geladen.
	 *
	 * Jeder einzelne Empfänger läuft danach durch {@see announce()} — dort
	 * sitzen die Sichtbarkeitsregel, der Ausschluss der auslösenden Person und
	 * der Schalter je Projekt. Diese Methode entscheidet nichts davon neu.
	 *
	 * **`$exclude` verhindert die Doppelzustellung** (#347): Wer für dieselbe
	 * Handlung schon aus einem spezifischeren Anlass benachrichtigt wird — eine
	 * @-Erwähnung im Kommentar —, soll nicht zusätzlich die allgemeine
	 * Beteiligten-Nachricht bekommen. Der Aufrufer, der beide Anlässe kennt,
	 * reicht die bereits bedienten Kennungen hier herein; die Vorrang-Entscheidung
	 * (Erwähnung schlägt Kommentar) trifft er, nicht diese Methode.
	 *
	 * @param Ticket $ticket Der Vorgang, um den es geht.
	 * @param string $actorUid Wer die Handlung ausgelöst hat.
	 * @param string $event Einer der `EVENT_*`-Werte aus {@see MailOutbox}.
	 * @param string[] $exclude Kennungen, die bereits anderweitig bedient werden und deshalb übersprungen werden.
	 * @return MailOutbox[] Was nach dem Commit zu senden ist.
	 */
	public function announceToInvolved(Ticket $ticket, string $actorUid, string $event, array $exclude = [], ?string $actorVia = null): array {
		$ticketId = (int)$ticket->getId();

		$beteiligte = [
			(string)$ticket->getCreatorUserId(),
			(string)($ticket->getResponsibleUserId() ?? ''),
		];

		foreach ($this->steps->findForTickets([$ticketId]) as $schritt) {
			$beteiligte[] = (string)($schritt->getAssignedUserId() ?? '');
		}

		foreach ($this->comments->findForTickets([$ticketId]) as $kommentar) {
			$beteiligte[] = (string)$kommentar->getAuthorUserId();
		}

		$vorgemerkt = [];
		foreach (array_unique(array_filter($beteiligte)) as $uid) {
			if (in_array($uid, $exclude, true)) {
				continue;
			}
			$vorgemerkt = [...$vorgemerkt, ...$this->announce($ticket, $uid, $actorUid, $event, null, $actorVia)];
		}

		return $vorgemerkt;
	}

	/**
	 * Eine Meldung ankündigen, nur über die Glocke und ohne jeden Inhalt.
	 *
	 * Der Glocken-Schalter gilt hier nicht: Eine Meldung, die niemanden erreicht, wäre keine.
	 *
	 * @param list<string> $recipientUids
	 */
	public function announceReport(Report $report, int $boardId, array $recipientUids): void {
		foreach ($recipientUids as $uid) {
			try {
				$eintrag = $this->notifications->createNotification();
				$eintrag->setApp(Application::APP_ID)
					->setUser($uid)
					->setDateTime(new \DateTime())
					->setObject(Notifier::OBJECT_REPORT, (string)$report->getId())
					->setSubject(Notifier::SUBJECT_REPORT, ['boardId' => $report->getAudience() === Report::AUDIENCE_ADMINS ? 0 : $boardId]);
				$this->notifications->notify($eintrag);
			} catch (\Throwable $e) {
				$this->logger->warning('ProjektWerk: Hinweis auf eine Meldung fehlgeschlagen', ['exception' => $e]);
			}
		}
	}

	/** Bearbeitet: Der Hinweis verschwindet bei allen, die ihn bekommen haben. */
	public function withdrawReport(int $reportId): void {
		try {
			$eintrag = $this->notifications->createNotification();
			$eintrag->setApp(Application::APP_ID)->setObject(Notifier::OBJECT_REPORT, (string)$reportId);
			$this->notifications->markProcessed($eintrag);
		} catch (\Throwable $e) {
			$this->logger->warning('ProjektWerk: Hinweis auf eine Meldung nicht zurückgezogen', ['exception' => $e]);
		}
	}

	/**
	 * Die vorgemerkten Mails senden — **nach** dem Commit.
	 *
	 * @param MailOutbox[] $zeilen Was {@see announce()} zurückgegeben hat.
	 * @param Ticket $ticket Für Betreff und Text.
	 */
	public function deliver(array $zeilen, Ticket $ticket): void {
		foreach ($zeilen as $zeile) {
			$l = $this->l10nFactory->get(Application::APP_ID, (string)$zeile->getLang());
			// **Betreff, Satz und Metazeile an EINER Stelle** (#248, Teil 2):
			// derselbe {@see MailComposer}, den auch der Nachversand nutzt, damit
			// eine nachgereichte Mail nicht schlechter aussieht als die erste.
			$text = $this->composer->compose($zeile, $ticket, $l);

			$this->mail->flush(
				$zeile,
				$text['betreff'],
				$text['einleitung'],
				$this->linkZu((int)$ticket->getId()),
				$text['meta'],
				$text['projekt'],
			);
		}
	}

	/**
	 * Die Regeln aus §5.21, an einer Stelle.
	 *
	 * @param Ticket $ticket Der Vorgang.
	 * @param string $recipientUid Wer benachrichtigt würde.
	 * @param string $actorUid Wer ausgelöst hat.
	 */
	private function darfBenachrichtigtWerden(Ticket $ticket, string $recipientUid, string $actorUid): bool {
		// (1) **Zu einem privaten Vorgang geht nichts raus.** Er ist für genau
		// eine Person sichtbar, und die ist die auslösende. Eine
		// Benachrichtigung hätte keinen gültigen Empfänger — und eine an den
		// Ersteller wäre eine über seine eigene Handlung.
		if ((string)$ticket->getVisibility() === TicketScope::VISIBILITY_PRIVATE) {
			return false;
		}

		// (2) Nicht über die eigene Handlung.
		if ($recipientUid === $actorUid) {
			return false;
		}

		if ($recipientUid === '') {
			return false;
		}

		// (3) **Nur an Personen, die den Vorgang jetzt sehen.** Beteiligt ist,
		// wer einmal gehandelt hat — das bleibt, auch wenn die Person das
		// Projekt verlässt oder der Vorgang herabgestuft wird. Ohne diese
		// Prüfung ginge der Titel eines internen Vorgangs an die Kundenseite,
		// die früher daran kommentiert hat. Dieselbe Frage stellt der
		// Nachversand vor jeder Mail; hier gilt sie schon für die erste und
		// für die Glocke.
		try {
			$this->tickets->findVisibleAnywhere($recipientUid, (int)$ticket->getId());
		} catch (DoesNotExistException) {
			return false;
		}

		return true;
	}

	/**
	 * Der Glockeneintrag — **nur die Kennung, kein Text**.
	 *
	 * Aufgelöst wird erst beim Anzeigen (siehe {@see Notifier}). Ein
	 * fehlgeschlagener Eintrag darf den Vorgang nicht mitreissen: Die Glocke ist
	 * die Zugabe, die Mail der Weg, auf den sich ein Gast verlässt.
	 *
	 * @param Ticket $ticket Der Vorgang.
	 * @param string $recipientUid Wer den Eintrag bekommt.
	 * @param string $event Einer der `EVENT_*`-Werte.
	 */
	private function bell(Ticket $ticket, string $recipientUid, string $event): void {
		if (!$this->prefs->isEnabled($recipientUid, NotifyPref::CHANNEL_BELL)) {
			return;
		}

		try {
			$eintrag = $this->notifications->createNotification();
			$eintrag->setApp(Application::APP_ID)
				->setUser($recipientUid)
				->setDateTime(new \DateTime())
				->setObject('ticket', (string)$ticket->getId())
				->setSubject($this->betreffFuer($event));

			$this->notifications->notify($eintrag);
		} catch (\Throwable $e) {
			$this->logger->warning('ProjektWerk: Glockeneintrag fehlgeschlagen', ['exception' => $e]);
		}
	}

	/**
	 * @param string $event Einer der `EVENT_*`-Werte aus {@see MailOutbox}.
	 */
	private function betreffFuer(string $event): string {
		return match ($event) {
			MailOutbox::EVENT_TICKET_ASSIGNED => Notifier::SUBJECT_TICKET_ASSIGNED,
			MailOutbox::EVENT_STEP_ASSIGNED => Notifier::SUBJECT_STEP_ASSIGNED,
			MailOutbox::EVENT_COMMENT_ADDED => Notifier::SUBJECT_COMMENT_ADDED,
			MailOutbox::EVENT_COMMENT_MENTION => Notifier::SUBJECT_COMMENT_MENTION,
			MailOutbox::EVENT_TICKET_CLOSED => Notifier::SUBJECT_TICKET_CLOSED,
			default => Notifier::SUBJECT_TICKET_CREATED,
		};
	}

	/**
	 * Fragmentfreier Deep-Link, mit derselben Gegenprobe wie im {@see Notifier}.
	 *
	 * @param int $ticketId Kennung des Vorgangs.
	 */
	private function linkZu(int $ticketId): string {
		$link = $this->urls->linkToRouteAbsolute(
			Application::APP_ID . '.deepLink.ticket',
			['ticketId' => $ticketId],
		);

		return str_contains($link, '/t/' . $ticketId)
			? $link
			: $this->urls->getAbsoluteURL('/index.php/apps/' . Application::APP_ID . '/t/' . $ticketId);
	}
}
