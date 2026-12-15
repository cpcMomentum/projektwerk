<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Db\BoardMapper;
use OCA\Projektwerk\Service\TicketReadModel;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * „Ungelesen" über alle Boards, für das Abzeichen der mobilen App.
 *
 * Kein `BoardAccess`, wie bei „Meine Aufgaben": Die Zahl gehört zu allen
 * Projekten der Person, und die Regel steckt im Verbund von `TicketScope`.
 * Die Glocke (Benachrichtigungen) zählt Nextcloud selbst, siehe docs/mobile-api.md.
 */
class UnreadController extends Controller {

	public function __construct(
		IRequest $request,
		private TicketReadModel $readModel,
		private BoardMapper $boards,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 600, period: 3600)]
	public function index(): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		$active = array_map(
			static fn ($board): int => (int)$board->getId(),
			$this->boards->findAllForUser($this->userId, false),
		);
		$byBoard = $this->readModel->unreadByBoard($this->userId, $active);

		$boards = [];
		foreach ($byBoard as $boardId => $count) {
			$boards[] = ['boardId' => $boardId, 'count' => $count];
		}

		return new JSONResponse(['tickets' => array_sum($byBoard), 'boards' => $boards]);
	}
}
