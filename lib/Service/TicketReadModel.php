<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\Access\ChangeHighlighter;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\Access\WaitStateCalculator;
use OCA\Projektwerk\Db\AttachmentMapper;
use OCA\Projektwerk\Db\CommentMapper;
use OCA\Projektwerk\Db\FileLinkMapper;
use OCA\Projektwerk\Db\StepMapper;
use OCA\Projektwerk\Db\TaskFilter;
use OCA\Projektwerk\Db\Ticket;
use OCA\Projektwerk\Db\TicketMapper;
use OCA\Projektwerk\Db\TicketReadMapper;
use OCA\Projektwerk\Db\TicketUserMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Der eine Lesepfad auf Vorgänge, den REST und MCP gemeinsam nutzen.
 *
 * Keine Berechtigungslogik: Jede Menge kommt aus einem `TicketMapper`-Pfad mit
 * `ViewerContext`, Kinder nur über die bereits gefilterte ID-Menge.
 */
class TicketReadModel {

	public function __construct(
		private TicketMapper $tickets,
		private CommentMapper $comments,
		private StepMapper $steps,
		private AttachmentMapper $attachments,
		private TicketUserMapper $ticketUsers,
		private TicketReadMapper $reads,
		private AttachmentService $attachmentService,
		private WaitStateCalculator $waitState,
		private ChangeHighlighter $highlighter,
		private TicketLogService $log,
		private FileLinkMapper $fileLinks,
		private FileLinkService $fileLinkService,
		private HiddenContent $hidden,
	) {
	}

	/**
	 * Die sichtbaren Tickets eines Boards; Zähler aus derselben gefilterten ID-Menge.
	 *
	 * @return array{tickets: Ticket[], waiting: array<int, mixed>, counts: array<string, array<int, int>>, stepTitles: array<int, string[]>, changed: array<int, true>}
	 */
	public function index(ViewerContext $viewer, ?int $columnId = null, bool $includeArchived = false): array {
		return $this->indexOf($viewer->userId, $this->tickets->findVisibleInBoard($viewer, $columnId, !$includeArchived));
	}

	/** Dieselbe Form wie index(), über die übergebenen aktiven Boards; Archiviertes bleibt wie im Überblick draußen. */
	public function indexAcrossBoards(string $userId, bool $includeClosed, array $activeBoardIds): array {
		return $this->indexOf($userId, $this->activeVisible($userId, $includeClosed, $activeBoardIds));
	}

	/**
	 * Wie viele offene Vorgänge „neu oder seit deinem Blick geändert" sind, je Board.
	 *
	 * Dieselbe Menge und dieselbe Regel wie der Punkt an der Karte ({@see changedSince()}),
	 * nur gezählt: Archiviertes und Geschlossenes bleibt wie im Überblick draußen.
	 *
	 * @param int[] $activeBoardIds
	 * @return array<int, int> boardId => Anzahl, nur Boards mit mindestens einem
	 */
	public function unreadByBoard(string $userId, array $activeBoardIds): array {
		$tickets = $this->activeVisible($userId, false, $activeBoardIds);
		$ids = array_map(static fn (Ticket $ticket): int => (int)$ticket->getId(), $tickets);

		$changed = $this->changedSince($userId, $tickets, $ids);
		$byBoard = [];
		foreach ($tickets as $ticket) {
			if (isset($changed[(int)$ticket->getId()])) {
				$byBoard[(int)$ticket->getBoardId()] = ($byBoard[(int)$ticket->getBoardId()] ?? 0) + 1;
			}
		}
		ksort($byBoard);

		return $byBoard;
	}

	/**
	 * @param int[] $activeBoardIds
	 * @return Ticket[]
	 */
	private function activeVisible(string $userId, bool $includeClosed, array $activeBoardIds): array {
		$active = array_flip($activeBoardIds);

		return array_values(array_filter(
			$this->tickets->findVisibleAcrossBoardsAll($userId, $includeClosed ? TaskFilter::withClosed() : TaskFilter::openOnly()),
			static fn (Ticket $ticket): bool => $ticket->getArchivedAt() === null && isset($active[(int)$ticket->getBoardId()]),
		));
	}

	/** @param Ticket[] $tickets bereits gefiltert */
	private function indexOf(string $userId, array $tickets): array {
		$ids = array_map(static fn (Ticket $ticket): int => (int)$ticket->getId(), $tickets);
		$steps = $this->steps->findForTickets($ids);

		return [
			'tickets' => $tickets,
			// Aus denselben Schritten wie die Zähler, keine zweite Abfrage.
			'waiting' => $this->waitState->forTickets($tickets, $steps),
			'counts' => [
				'comments' => $this->comments->countForTickets($ids),
				'steps' => $this->steps->countForTickets($ids),
				'stepsDone' => $this->doneCounts($steps),
				'attachments' => $this->attachments->countForTickets($ids),
				'collaborators' => $this->ticketUsers->countForTickets($ids),
			],
			// Für die Suche im Board (#373); dieselben Zeilen wie oben.
			'stepTitles' => $this->stepTitles($steps),
			'changed' => $this->changedSince($userId, $tickets, $ids),
		];
	}

	/**
	 * Ein Ticket mit seinen Kindern, geladen über die Einermenge.
	 *
	 * @throws DoesNotExistException verborgen, gelöscht oder nie angelegt — nicht unterscheidbar
	 * @return array<string, mixed>
	 */
	public function show(ViewerContext $viewer, int $ticketId): array {
		return $this->detailFor($viewer, $this->tickets->findVisible($viewer, $ticketId));
	}

	/**
	 * Wie {@see show()}, über die Vorgangsnummer, die Menschen (und Modelle) nennen.
	 *
	 * @throws DoesNotExistException
	 * @return array<string, mixed>
	 */
	public function showByNumber(ViewerContext $viewer, int $number): array {
		return $this->detailFor($viewer, $this->tickets->findVisibleByNumber($viewer, $number));
	}

	/**
	 * @throws DoesNotExistException
	 * @return \OCA\Projektwerk\Db\TicketLog[]
	 */
	public function history(ViewerContext $viewer, int $ticketId): array {
		return $this->log->listFor($viewer, $this->tickets->findVisible($viewer, $ticketId));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function detailFor(ViewerContext $viewer, Ticket $ticket): array {
		$ids = [(int)$ticket->getId()];
		$steps = $this->steps->findForTickets($ids);
		$shown = $this->hidden->forTicket($viewer->userId, $ids[0], $this->comments->findForTickets($ids), $this->attachments->findForTickets($ids));

		return [
			'ticket' => $ticket,
			'waiting' => $this->waitState->forTicket($ticket, $steps),
			'comments' => $shown['comments'],
			'steps' => $steps,
			'attachments' => $this->attachmentService->withPresence($viewer, $shown['attachments']),
			'links' => $this->fileLinkService->forViewer($viewer, $this->fileLinks->findForTickets($ids)),
			'collaborators' => $this->ticketUsers->findForTickets($ids),
			'dependsOn' => self::linkSummaries($this->tickets->findVisibleDependencies($viewer, $ids[0])),
			'neededBy' => self::linkSummaries($this->tickets->findVisibleDependents($viewer, $ids[0])),
			'hidden' => $shown['hidden'],
		];
	}

	/**
	 * @param Ticket[] $tickets
	 * @return list<array{id: int, number: int, title: string, columnId: int, visibility: string, closedOutcome: ?string}>
	 */
	public static function linkSummaries(array $tickets): array {
		return array_values(array_map(static fn (Ticket $ticket): array => [
			'id' => (int)$ticket->getId(),
			'number' => (int)$ticket->getNumber(),
			'title' => (string)$ticket->getTitle(),
			'columnId' => (int)$ticket->getColumnId(),
			'visibility' => (string)$ticket->getVisibility(),
			'closedOutcome' => $ticket->getClosedOutcome(),
		], $tickets));
	}

	/**
	 * Erledigte je Ticket aus derselben Schrittmenge wie die Gesamtzahl.
	 *
	 * @param \OCA\Projektwerk\Db\Step[] $steps
	 * @return array<int, int>
	 */
	private function doneCounts(array $steps): array {
		$done = [];
		foreach ($steps as $step) {
			$ticketId = (int)$step->getTicketId();
			$done[$ticketId] ??= 0;
			if ($step->isDone()) {
				$done[$ticketId]++;
			}
		}

		return $done;
	}

	/**
	 * Die Schritt-Titel je Ticket, nur Titel: Beschreibung und Ergebnis
	 * blähten die Board-Antwort auf (#373). Ein Ticket ohne Schritte fehlt.
	 *
	 * @param \OCA\Projektwerk\Db\Step[] $steps
	 * @return array<int, string[]>
	 */
	private function stepTitles(array $steps): array {
		$titles = [];
		foreach ($steps as $step) {
			$titles[(int)$step->getTicketId()][] = (string)$step->getTitle();
		}

		return $titles;
	}

	/**
	 * „Seit deinem Blick geändert"; die Regel steht im {@see ChangeHighlighter}.
	 *
	 * @param Ticket[] $tickets
	 * @param int[] $ids
	 * @return array<int, true> Nur die hervorzuhebenden Vorgänge.
	 */
	private function changedSince(string $userId, array $tickets, array $ids): array {
		return $this->highlighter->detect(
			$tickets,
			$this->reads->findSeenForTickets($userId, $ids),
			$this->comments->findNewestForTickets($ids, $this->hidden->blockedBy($userId)),
			$userId,
		);
	}
}
