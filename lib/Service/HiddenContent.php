<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\Db\Attachment;
use OCA\Projektwerk\Db\Comment;
use OCA\Projektwerk\Db\Report;
use OCA\Projektwerk\Db\ReportMapper;

/**
 * Was eine Person für sich ausgeblendet hat: Kommentare blockierter Personen und selbst gemeldete Inhalte.
 *
 * Kein Teil der Sichtbarkeitsregel und nie deren Ersatz: Hier fällt nur etwas weg, das die Person sehen dürfte.
 * Vorgänge bleiben immer stehen, sonst verschwände Arbeit vom Board.
 */
class HiddenContent {

	public function __construct(
		private BlockService $blocks,
		private ReportMapper $reports,
	) {
	}

	/** @return list<string> */
	public function blockedBy(string $userId): array {
		return array_map(strval(...), array_keys($this->blocks->blockedBy($userId)));
	}

	/**
	 * @param Comment[] $comments auch aus mehreren Vorgängen
	 * @return list<Comment> ohne die Kommentare blockierter Personen und ohne selbst gemeldete
	 */
	public function visibleComments(string $userId, array $comments): array {
		return $comments === [] ? [] : $this->shownComments($userId, $comments, $this->reported($userId, null));
	}

	/**
	 * @param Comment[] $comments
	 * @param Attachment[] $attachments
	 * @return array{comments: list<Comment>, attachments: list<Attachment>, hidden: array{comments: int, attachments: int}}
	 */
	public function forTicket(string $userId, int $ticketId, array $comments, array $attachments): array {
		$reported = $this->reported($userId, $ticketId);
		$shownComments = $this->shownComments($userId, $comments, $reported);
		$shownAttachments = array_values(array_filter(
			$attachments,
			static fn (Attachment $attachment): bool => !isset($reported[Report::TYPE_ATTACHMENT][(int)$attachment->getId()]),
		));

		return [
			'comments' => $shownComments,
			'attachments' => $shownAttachments,
			'hidden' => [
				'comments' => count($comments) - count($shownComments),
				'attachments' => count($attachments) - count($shownAttachments),
			],
		];
	}

	/** @return array<string, array<int, true>> Art => Kennung */
	private function reported(string $userId, ?int $ticketId): array {
		$reported = [];
		foreach ($this->reports->findReportedBy($userId, $ticketId) as $report) {
			$reported[(string)$report->getTargetType()][(int)$report->getTargetId()] = true;
		}

		return $reported;
	}

	/**
	 * @param Comment[] $comments
	 * @param array<string, array<int, true>> $reported
	 * @return list<Comment>
	 */
	private function shownComments(string $userId, array $comments, array $reported): array {
		$blocked = $this->blocks->blockedBy($userId);

		return array_values(array_filter(
			$comments,
			static fn (Comment $comment): bool => !isset($blocked[(string)$comment->getAuthorUserId()])
				&& !isset($reported[Report::TYPE_COMMENT][(int)$comment->getId()]),
		));
	}
}
