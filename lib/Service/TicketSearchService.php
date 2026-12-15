<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\NotAMemberException;
use OCA\Projektwerk\Db\Column;
use OCA\Projektwerk\Db\ColumnMapper;
use OCA\Projektwerk\Db\Ticket;
use OCA\Projektwerk\Db\TicketMapper;

/**
 * The search over the tickets a person may see, shared by the REST route and
 * the MCP tool so both answer with the same rows.
 *
 * Visibility is decided only by {@see TicketMapper::findVisibleMatching()};
 * this class adds board and column titles and the text snippet, nothing that
 * widens the set.
 */
class TicketSearchService {

	private const SNIPPET_RADIUS = 60;

	public function __construct(
		private TicketMapper $tickets,
		private BoardReadModel $boards,
		private BoardAccess $access,
		private ColumnMapper $columns,
	) {
	}

	/**
	 * One page of rows; asks for one row more than the page to learn whether there is a next one.
	 *
	 * @return array{rows: list<array<string, mixed>>, hasMore: bool}
	 */
	public function search(string $userId, string $query, ?int $boardId, ?int $projectId, bool $includeClosed, int $limit, int $offset): array {
		$found = $this->tickets->findVisibleMatching($userId, $query, $limit + 1, $boardId, $projectId, $includeClosed, $offset);
		$candidates = array_slice($found, 0, $limit);

		return [
			'rows' => $this->rows($userId, $candidates, $query, $this->boardsById($userId)),
			'hasMore' => count($found) > $limit,
		];
	}

	public function countMatching(string $userId, string $query, ?int $boardId, ?int $projectId, bool $includeClosed): int {
		return $this->tickets->countVisibleMatching($userId, $query, $boardId, $projectId, $includeClosed);
	}

	/**
	 * @param Ticket[] $tickets already filtered by the visibility rule
	 * @param array<int, array<string, mixed>> $boards from {@see boardsById()}
	 * @return list<array<string, mixed>>
	 */
	public function rows(string $userId, array $tickets, string $query, array $boards): array {
		$columns = $this->columnTitles($userId, $tickets);

		return array_values(array_map(fn (Ticket $ticket): array => $this->row($ticket, $query, $boards, $columns), $tickets));
	}

	/** @return array<int, array<string, mixed>> */
	public function boardsById(string $userId): array {
		$boards = [];
		foreach ($this->boards->listFor($userId, true) as $board) {
			$boards[(int)$board['id']] = $board;
		}

		return $boards;
	}

	private function row(Ticket $ticket, string $query, array $boards, array $columns): array {
		$board = $boards[(int)$ticket->getBoardId()] ?? null;

		return [
			'id' => $ticket->getId(),
			'number' => $ticket->getNumber(),
			'title' => $ticket->getTitle(),
			'boardId' => $ticket->getBoardId(),
			'boardTitle' => $board['title'] ?? null,
			'projectId' => $board['projectId'] ?? null,
			'columnId' => $ticket->getColumnId(),
			'columnTitle' => $columns[(int)$ticket->getColumnId()] ?? null,
			'visibility' => $ticket->getVisibility(),
			'status' => $ticket->getClosedAt() === null ? 'open' : ($ticket->getClosedOutcome() ?? 'done'),
			'snippet' => self::snippet($ticket, $query),
			'updatedAt' => $ticket->getUpdatedAt()?->format(\DateTime::ATOM),
		];
	}

	public static function snippet(Ticket $ticket, string $query): ?string {
		foreach ([(string)$ticket->getDescription(), (string)$ticket->getTitle()] as $text) {
			$at = mb_stripos($text, $query);
			if ($at === false) {
				continue;
			}
			return self::excerpt($text, max(0, $at - self::SNIPPET_RADIUS), mb_strlen($query) + 2 * self::SNIPPET_RADIUS);
		}
		// Die Datenbank vergleicht je nach Kollation lockerer (Akzente, ß); dann eben der Anfang.
		$description = (string)$ticket->getDescription();

		return $description === '' ? null : self::excerpt($description, 0, 2 * self::SNIPPET_RADIUS);
	}

	private static function excerpt(string $text, int $start, int $length): string {
		$raw = mb_substr($text, $start, $length);
		$cut = trim((string)preg_replace('/\s+/u', ' ', $raw));

		return ($start > 0 ? '…' : '') . $cut . ($start + mb_strlen($raw) < mb_strlen($text) ? '…' : '');
	}

	/** @return array<int, string> Spaltentitel je Spalten-ID */
	private function columnTitles(string $userId, array $tickets): array {
		$titles = [];
		foreach (array_unique(array_map(static fn (Ticket $ticket): int => (int)$ticket->getBoardId(), $tickets)) as $boardId) {
			try {
				$viewer = $this->access->contextFor($userId, $boardId);
			} catch (NotAMemberException) {
				continue;
			}
			foreach ($this->columns->findForBoard($viewer) as $column) {
				/** @var Column $column */
				$titles[(int)$column->getId()] = (string)$column->getTitle();
			}
		}

		return $titles;
	}
}
