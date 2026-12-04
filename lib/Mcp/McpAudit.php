<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Mcp;

use OCA\Projektwerk\Mcp\Core\AuthenticatedCaller;
use OCA\Projektwerk\Mcp\Core\McpAudit as CoreAudit;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Jede Änderung über MCP ins Audit-Log von Nextcloud, ohne Inhalte.
 */
class McpAudit {

	public function __construct(
		private CoreAudit $core,
		private IEventDispatcher $events,
	) {
	}

	/** Eigene Zeile, weil ein Sichtbarkeitswechsel Vorher und Nachher braucht. */
	public function recordVisibility(AuthenticatedCaller $caller, int $boardId, int $ticketId, string $from, string $to): void {
		$this->events->dispatchTyped(new CriticalActionPerformedEvent(
			'ProjektWerk MCP: visibility of ticket %s on board %s changed from %s to %s by %s via client %s',
			[
				'ticket' => (string)$ticketId,
				'board' => (string)$boardId,
				'from' => $from,
				'to' => $to,
				'user' => $caller->userId,
				'client' => $caller->clientId,
			],
		));
	}

	public function record(AuthenticatedCaller $caller, string $tool, int $boardId, int $ticketId): void {
		$this->core->record($caller, $tool, 'board ' . $boardId . ' ticket ' . $ticketId);
	}
}
