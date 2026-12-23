<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\Db\Attachment;
use OCA\Projektwerk\Db\AttachmentMapper;
use OCA\Projektwerk\Db\Comment;
use OCA\Projektwerk\Db\CommentMapper;
use OCA\Projektwerk\Db\MemberMapper;
use OCA\Projektwerk\Db\Report;
use OCA\Projektwerk\Db\ReportMapper;
use OCA\Projektwerk\Db\Ticket;
use OCA\Projektwerk\Db\TicketLog;
use OCA\Projektwerk\Db\TicketMapper;
use OCA\Projektwerk\Db\TicketReadMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * Inhalte und Personen melden, und die Meldungen bearbeiten.
 *
 * Eine Meldung bleibt in dieser Nextcloud. Sie geht an die Projektverwaltung, soweit die den Vorgang selbst sieht
 * und nicht selbst gemeint ist. Gibt es dort niemanden (etwa bei einem internen Vorgang der Kundenseite), geht sie
 * an die Administration der Nextcloud: Ein Hinweis an die Projektverwaltung verriete ihr einen Vorgang, den sie
 * nicht sehen darf.
 *
 * Auch die Administration bekommt weder Vorgang noch Inhalt zu sehen, nur Grund, Anmerkung und Personen. Entfernen
 * kann sie den Inhalt trotzdem, auf die Meldung hin: Gesucht wird er nur in der Sicht eines Mitglieds, das ihn sieht.
 */
class ReportService {

	public const MAX_NOTE = 1000;

	public const ACTION_REMOVE = 'remove';
	public const ACTION_DISMISS = 'dismiss';
	public const ACTION_DONE = 'done';

	private const EXCERPT = 2000;

	public function __construct(
		private ReportMapper $reports,
		private TicketMapper $tickets,
		private CommentMapper $comments,
		private AttachmentMapper $attachments,
		private MemberMapper $members,
		private TicketReadMapper $reads,
		private TicketLogService $log,
		private NotificationService $notifications,
		private AdminRecipients $admins,
		private BoardAccess $access,
		private IUserManager $users,
		private IDBConnection $db,
		private IL10N $l10n,
	) {
	}

	/**
	 * @throws DoesNotExistException     Vorgang, Inhalt oder Person für diese Person nicht da
	 * @throws \InvalidArgumentException unbekannte Art oder Begründung, eigener Inhalt
	 */
	public function create(ViewerContext $viewer, string $type, ?int $ticketId, ?int $targetId, ?string $targetUserId, string $reason, ?string $note): Report {
		$report = new Report();
		if ($type === Report::TYPE_USER) {
			$report->setTargetUserId($this->memberOf($viewer, (string)$targetUserId));
		} else {
			$ticket = $this->tickets->findVisible($viewer, (int)$ticketId);
			$report->setTicketId((int)$ticket->getId());
			$this->aim($report, $ticket, $type, (int)$targetId);
		}

		if (!in_array($reason, Report::REASONS, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannter Grund für die Meldung.'));
		}
		$note = trim((string)$note);
		if (mb_strlen($note) > self::MAX_NOTE) {
			throw new \InvalidArgumentException($this->l10n->t('Die Anmerkung darf höchstens %s Zeichen lang sein.', [self::MAX_NOTE]));
		}
		if ($report->getTargetUserId() === $viewer->userId) {
			throw new \InvalidArgumentException($this->l10n->t('Eigene Inhalte kannst du nicht melden.'));
		}

		$report->setProjectId($viewer->projectId);
		$report->setTargetType($type);
		$report->setReporterUserId($viewer->userId);
		$report->setReason($reason);
		$report->setNote($note === '' ? null : $note);
		$report->setState(Report::STATE_OPEN);
		$report->setCreatedAt(new \DateTime());

		$open = $this->reports->findOpenDuplicate($report);
		if ($open !== null) {
			return $open;
		}

		$managers = $this->managersFor($report);
		$report->setAudience($managers === [] ? Report::AUDIENCE_ADMINS : Report::AUDIENCE_MANAGERS);
		$saved = $this->reports->insert($report);
		$this->notifications->announceReport($saved, $viewer->boardId, $managers === [] ? $this->adminsFor($saved) : $managers);

		return $saved;
	}

	/**
	 * Offene Meldungen, die in der Projektverwaltung niemand mehr bearbeiten kann, der Administration geben: Der
	 * Vorgang wurde umgestuft, oder die einzige zuständige Person ist gegangen.
	 */
	public function handOverOrphans(?int $ticketId = null): void {
		foreach ($this->reports->findOpenForAnyManager($ticketId === null ? [] : [$ticketId]) as $report) {
			if ($this->managersFor($report) !== []) {
				continue;
			}
			$report->setAudience(Report::AUDIENCE_ADMINS);
			$this->reports->update($report);
			$this->notifications->withdrawReport((int)$report->getId());
			$this->notifications->announceReport($report, 0, $this->adminsFor($report));
		}
	}

	/**
	 * @return list<array<string, mixed>>
	 * @throws NotManagerException
	 */
	public function listForManager(ViewerContext $viewer): array {
		$this->requireManager($viewer);

		return array_map(
			fn (Report $report): array => $this->describe($report, $viewer->userId),
			array_values(array_filter(
				$this->reports->findForManagers($viewer),
				fn (Report $report): bool => $this->managerMayHandle($report, $viewer->userId),
			)),
		);
	}

	/** @return list<array<string, mixed>> der Aufrufer stellt sicher, dass die Person zur Administration gehört */
	public function listForAdmin(string $adminUid): array {
		$this->handOverOrphans();

		return array_map(
			fn (Report $report): array => $this->describe($report, null),
			array_values(array_filter(
				$this->reports->findForAdmins(),
				fn (Report $report): bool => in_array($adminUid, $this->adminsFor($report), true),
			)),
		);
	}

	/**
	 * @throws NotManagerException
	 * @throws DoesNotExistException
	 * @throws ReportClosedException
	 * @throws \InvalidArgumentException
	 */
	public function resolveAsManager(ViewerContext $viewer, int $reportId, string $action): array {
		$this->requireManager($viewer);
		$report = $this->reports->findOneForManagers($viewer, $reportId);
		if (!$this->managerMayHandle($report, $viewer->userId)) {
			throw new DoesNotExistException($this->l10n->t('Meldung nicht gefunden.'));
		}

		return $this->describe($this->resolve($report, $viewer->userId, [$viewer->userId], $action), $viewer->userId);
	}

	/**
	 * @throws DoesNotExistException
	 * @throws ReportClosedException
	 * @throws \InvalidArgumentException
	 */
	public function resolveAsAdmin(string $adminUid, int $reportId, string $action): array {
		$report = $this->reports->findForAdmins([$reportId])[0] ?? null;
		if ($report === null || !in_array($adminUid, $this->adminsFor($report), true)) {
			throw new DoesNotExistException($this->l10n->t('Meldung nicht gefunden.'));
		}
		// Ist die meldende Person nicht mehr dabei, reicht die Sicht eines anderen Mitglieds.
		$readers = [(string)$report->getReporterUserId(), (string)$report->getTargetUserId(), ...array_map(strval(...), array_keys($this->reports->membersOfProject($report)))];

		return $this->describe($this->resolve($report, $adminUid, $readers, $action), null);
	}

	/** @param list<string> $readers in wessen Sicht der Inhalt gesucht wird; die erste, die ihn sieht, gilt */
	private function resolve(Report $report, string $actorUid, array $readers, string $action): Report {
		if ($report->getState() !== Report::STATE_OPEN) {
			throw new ReportClosedException($this->l10n->t('Diese Meldung ist schon bearbeitet.'));
		}
		$state = match ($action) {
			self::ACTION_REMOVE => Report::STATE_REMOVED,
			self::ACTION_DISMISS => Report::STATE_DISMISSED,
			self::ACTION_DONE => Report::STATE_DONE,
			default => throw new \InvalidArgumentException($this->l10n->t('Unbekannte Aktion.')),
		};
		if ($action === self::ACTION_REMOVE && $report->getTargetType() === Report::TYPE_USER) {
			throw new \InvalidArgumentException($this->l10n->t('Eine Person entfernst du unter Mitglieder.'));
		}
		// Sonst löschte die einzige Administration allein, was sie direkt nicht löschen darf.
		if ($action === self::ACTION_REMOVE && $report->getReporterUserId() === $actorUid) {
			throw new \InvalidArgumentException($this->l10n->t('Auf deine eigene Meldung hin kannst du nichts entfernen.'));
		}

		$closed = null;
		$this->db->beginTransaction();
		try {
			// Zuerst schließen: Von zwei gleichzeitigen Bearbeitungen kommt so nur eine bis zum Entfernen.
			$now = new \DateTime(); // tz-ok: Zeitstempel
			if (!$this->reports->close((int)$report->getId(), $state, $actorUid, $now)) {
				throw new ReportClosedException($this->l10n->t('Diese Meldung ist schon bearbeitet.'));
			}
			if ($action === self::ACTION_REMOVE) {
				$closed = $this->remove($report, $actorUid, $readers);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();

			throw $e;
		}
		$this->notifications->withdrawReport((int)$report->getId());
		if ($closed !== null) {
			$this->push(...$closed);
		}
		$report->setState($state);
		$report->setHandledBy($actorUid);
		$report->setHandledAt($now);

		return $report;
	}

	/** Offene Boards laden nach, wie bei jedem anderen Löschen. */
	private function push(string $readerUid, Ticket $ticket): void {
		try {
			$this->log->touched($this->access->contextFor($readerUid, (int)$ticket->getBoardId()), $ticket);
		} catch (\Throwable) {
			// Ohne den Hinweis laden offene Boards im Takt nach.
		}
	}

	/**
	 * Den Inhalt für alle entfernen: Kommentar und Verknüpfung endgültig, den Vorgang weich wie beim Löschen.
	 * Die Datei eines Anhangs bleibt im Projektordner liegen, wie überall in der App.
	 *
	 * @param list<string> $readers
	 * @return array{string, Ticket} in wessen Sicht entfernt wurde, und der Vorgang
	 * @throws ReportClosedException
	 */
	private function remove(Report $report, string $actorUid, array $readers): array {
		$ticket = $target = null;
		$readerUid = '';
		foreach (array_unique($readers) as $readerUid) {
			[$ticket, $target] = $this->locate($report, $readerUid);
			if ($target !== null) {
				break;
			}
		}
		if ($ticket === null || $target === null) {
			throw new ReportClosedException($this->l10n->t('Der gemeldete Inhalt ist nicht mehr zu finden.'));
		}

		$action = TicketLog::DELETED;
		$subject = null;
		if ($target instanceof Comment) {
			$this->comments->delete($target);
			$action = TicketLog::COMMENT_DELETED;
		} elseif ($target instanceof Attachment) {
			$this->attachments->delete($target);
			$action = TicketLog::ATTACHMENT_REMOVED;
			$subject = (string)$target->getFileName();
		} else {
			$now = new \DateTime(); // tz-ok: Zeitstempel
			$ticket->setDeletedAt($ticket->getDeletedAt() ?? $now);
			$ticket->setModeratedAt($now);
			$ticket->setVersion((int)$ticket->getVersion() + 1);
			$ticket->setLastEditorUserId($actorUid);
			$ticket->setUpdatedAt($now);
			$this->tickets->update($ticket);
			$this->reads->deleteForTicket((int)$ticket->getId());
		}
		$this->log->recordFor($actorUid, (int)$ticket->getId(), (string)$ticket->getVisibility(), $action, $subject);

		return [$readerUid, $ticket];
	}

	/** @return array{?Ticket, Ticket|Comment|Attachment|null} */
	private function locate(Report $report, string $readerUid): array {
		if ($report->getTicketId() === null || $readerUid === '') {
			return [null, null];
		}
		$ticketId = (int)$report->getTicketId();
		try {
			$ticket = $this->tickets->findVisibleForReport($readerUid, $ticketId);
		} catch (DoesNotExistException) {
			return [null, null];
		}

		return [$ticket, match ($report->getTargetType()) {
			Report::TYPE_COMMENT => self::byId($this->comments->findForTickets([$ticketId]), (int)$report->getTargetId()),
			Report::TYPE_ATTACHMENT => self::byId($this->attachments->findForTickets([$ticketId]), (int)$report->getTargetId()),
			default => $ticket,
		}];
	}

	/** @throws DoesNotExistException */
	private function aim(Report $report, Ticket $ticket, string $type, int $targetId): void {
		$ticketId = (int)$ticket->getId();
		$target = match ($type) {
			Report::TYPE_TICKET => $ticket,
			Report::TYPE_COMMENT => self::byId($this->comments->findForTickets([$ticketId]), $targetId),
			Report::TYPE_ATTACHMENT => self::byId($this->attachments->findForTickets([$ticketId]), $targetId),
			default => throw new \InvalidArgumentException($this->l10n->t('Das lässt sich nicht melden.')),
		};
		if ($target === null) {
			throw new DoesNotExistException($this->l10n->t('Der gemeldete Inhalt ist nicht mehr zu finden.'));
		}
		$report->setTargetId((int)$target->getId());
		$report->setTargetUserId((string)match (true) {
			$target instanceof Comment => $target->getAuthorUserId(),
			$target instanceof Attachment => $target->getUploadedBy(),
			default => $target->getCreatorUserId(),
		});
	}

	/**
	 * @template T of Comment|Attachment
	 * @param T[] $rows
	 * @return T|null
	 */
	private static function byId(array $rows, int $id): Comment|Attachment|null {
		foreach ($rows as $row) {
			if ((int)$row->getId() === $id) {
				return $row;
			}
		}

		return null;
	}

	/** @throws DoesNotExistException */
	private function memberOf(ViewerContext $viewer, string $userId): string {
		foreach ($this->members->findForBoard($viewer) as $member) {
			if ((string)$member->getUserId() === $userId) {
				return $userId;
			}
		}

		throw new DoesNotExistException($this->l10n->t('Person nicht gefunden.'));
	}

	/** @return list<string> Projektverwaltung, die den Vorgang selbst sieht und weder gemeint ist noch selbst gemeldet hat */
	private function managersFor(Report $report): array {
		$managers = array_map(strval(...), array_keys(array_filter($this->reports->membersOfProject($report))));

		return array_values(array_filter($managers, fn (string $uid): bool => $this->managerMayHandle($report, $uid)));
	}

	private function managerMayHandle(Report $report, string $uid): bool {
		if ($uid === $report->getTargetUserId() || $uid === $report->getReporterUserId()) {
			return false;
		}
		if ($report->getTicketId() === null) {
			return true;
		}
		try {
			$this->tickets->findVisibleForReport($uid, (int)$report->getTicketId());

			return true;
		} catch (DoesNotExistException) {
			return false;
		}
	}

	/** @return list<string> */
	private function adminsFor(Report $report): array {
		return $this->admins->handlers((string)$report->getTargetUserId(), (string)$report->getReporterUserId());
	}

	/** @throws NotManagerException */
	private function requireManager(ViewerContext $viewer): void {
		if (!$viewer->isManager) {
			throw new NotManagerException($this->l10n->t('Meldungen sieht nur, wer das Projekt verwaltet.'));
		}
	}

	/**
	 * @param ?string $readerUid in wessen Sicht der Inhalt gezeigt wird; null zeigt ihn nicht
	 * @return array<string, mixed>
	 */
	private function describe(Report $report, ?string $readerUid): array {
		[$ticket, $target] = $readerUid === null ? [null, null] : $this->locate($report, $readerUid);

		return [
			'id' => (int)$report->getId(),
			'type' => $report->getTargetType(),
			'reason' => $report->getReason(),
			'note' => $report->getNote(),
			'state' => $report->getState(),
			'createdAt' => $report->getCreatedAt()?->format(\DateTime::ATOM),
			'handledAt' => $report->getHandledAt()?->format(\DateTime::ATOM),
			'handledBy' => $this->person($report->getHandledBy()),
			'reporter' => $this->person($report->getReporterUserId()),
			'person' => $this->person($report->getTargetUserId()),
			'ticket' => $ticket === null || $ticket->getDeletedAt() !== null ? null : [
				'id' => (int)$ticket->getId(),
				'number' => (int)$ticket->getNumber(),
				'title' => (string)$ticket->getTitle(),
			],
			'content' => match (true) {
				$target instanceof Comment => mb_substr((string)$target->getBody(), 0, self::EXCERPT),
				$target instanceof Attachment => (string)$target->getFileName(),
				$target instanceof Ticket && $target->getModeratedAt() === null => mb_substr(trim($target->getTitle() . "\n\n" . $target->getDescription()), 0, self::EXCERPT),
				default => null,
			},
		];
	}

	/** @return array{userId: string, displayName: string}|null */
	private function person(?string $userId): ?array {
		return $userId === null || $userId === '' ? null : [
			'userId' => $userId,
			'displayName' => $this->users->getDisplayName($userId) ?? $userId,
		];
	}
}
