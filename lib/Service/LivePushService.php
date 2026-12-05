<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Access\TicketScope;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\Db\MemberMapper;
use OCA\Projektwerk\Db\Ticket;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/** Meldet offenen Boards über notify_push, dass sie nachladen sollen; ohne die App bleibt es beim Nachladen im Takt. */
class LivePushService {

	public const MESSAGE = 'projektwerk_board_changed';

	private const QUEUE = 'OCA\NotifyPush\Queue\IQueue';

	/** @var array<int, array{viewer: ViewerContext, boardId: int, visibility: string, creatorUserId: string, creatorRole: string}> */
	private array $pending = [];

	private ?object $queue = null;

	private bool $resolved = false;

	private bool $deferred = false;

	public function __construct(
		private MemberMapper $members,
		private TicketScope $scope,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}

	/** Mit dem Vorgang im neuen Stand aufrufen; gesendet wird erst, wenn die Anfrage durch ist. */
	public function ticketChanged(ViewerContext $viewer, Ticket $ticket): void {
		if ($this->queue() === null) {
			return;
		}
		if (!$this->deferred) {
			$this->deferred = true;
			$this->defer($this->flush(...));
		}
		$this->pending[(int)$ticket->getId()] = [
			'viewer' => $viewer,
			'boardId' => (int)$ticket->getBoardId(),
			'visibility' => (string)$ticket->getVisibility(),
			'creatorUserId' => (string)$ticket->getCreatorUserId(),
			'creatorRole' => (string)$ticket->getCreatorRole(),
		];
	}

	public function flush(): void {
		$pending = $this->pending;
		$this->pending = [];
		if ($pending === []) {
			return;
		}
		// Läuft im Nachlauf der Anfrage: Ein Fehler hier darf die übrigen Nachläufe nicht abbrechen.
		try {
			$queue = $this->queue();
			if ($queue === null) {
				return;
			}
			foreach ($this->targets($pending) as $uid => $boards) {
				foreach (array_keys($boards) as $boardId) {
					$queue->push('notify_custom', ['user' => (string)$uid, 'message' => self::MESSAGE, 'body' => ['boardId' => $boardId]]);
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Live-Hinweis nicht gesendet', ['exception' => $e, 'app' => Application::APP_ID]);
		}
	}

	/**
	 * @param array<int, array{viewer: ViewerContext, boardId: int, visibility: string, creatorUserId: string, creatorRole: string}> $pending
	 * @return array<string, array<int, true>> Empfänger => Boards
	 */
	private function targets(array $pending): array {
		$membersOf = [];
		$targets = [];
		foreach ($pending as $change) {
			$viewer = $change['viewer'];
			$membersOf[$viewer->projectId] ??= $this->members->findForBoard($viewer);
			foreach ($membersOf[$viewer->projectId] as $member) {
				$uid = (string)$member->getUserId();
				// Im Browser zeigt die eigene Ansicht die Änderung schon; über KI-Werkzeug oder Mail nicht.
				if ($uid === $viewer->userId && $viewer->via === null) {
					continue;
				}
				if ($this->scope->wouldSee($change['visibility'], $change['creatorUserId'], $change['creatorRole'], $uid, (string)$member->getRole())) {
					$targets[$uid][$change['boardId']] = true;
				}
			}
		}

		return $targets;
	}

	protected function defer(callable $callback): void {
		register_shutdown_function($callback);
	}

	/** Weiche Abhängigkeit: notify_push liegt außerhalb von OCP und fehlt auf vielen Instanzen. */
	protected function queue(): ?object {
		if (!$this->resolved) {
			$this->resolved = true;
			try {
				if (interface_exists(self::QUEUE)) {
					$queue = $this->container->get(self::QUEUE);
					// Ohne Redis registriert notify_push eine Queue, die alles verwirft.
					$this->queue = is_object($queue) && method_exists($queue, 'push') && !str_ends_with($queue::class, 'NullQueue') ? $queue : null;
				}
			} catch (\Throwable) {
				$this->queue = null;
			}
		}

		return $this->queue;
	}
}
