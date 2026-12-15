<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\NotAMemberException;
use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Service\TaskPager;
use OCA\Projektwerk\Service\TicketSearchService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Suche über die sichtbaren Vorgänge — das REST-Gegenstück zum MCP-Werkzeug
 * `search_tickets`, mit denselben Zeilen aus demselben Dienst.
 *
 * Die Sichtbarkeit entscheidet allein `TicketMapper::findVisibleMatching()`;
 * ein genanntes Board wird vorab über `BoardAccess` geprüft und antwortet für
 * Nichtmitglieder wie ein unbekanntes.
 */
class SearchController extends Controller {

	public const MAX_QUERY_LENGTH = 200;
	public const DEFAULT_LIMIT = 25;

	public function __construct(
		IRequest $request,
		private TicketSearchService $search,
		private BoardAccess $access,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 600, period: 3600)]
	public function index(
		mixed $q = '',
		?int $boardId = null,
		?int $projectId = null,
		bool $includeClosed = true,
		?int $limit = null,
		int $offset = 0,
	): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		$query = is_string($q) ? trim($q) : '';
		if ($query === '' || mb_strlen($query) > self::MAX_QUERY_LENGTH) {
			return new JSONResponse(['error' => 'q must be 1 to ' . self::MAX_QUERY_LENGTH . ' characters.', 'code' => 'invalid_query'], Http::STATUS_BAD_REQUEST);
		}

		if ($boardId !== null) {
			try {
				$this->access->contextFor($this->userId, $boardId);
			} catch (NotAMemberException) {
				return new JSONResponse([], Http::STATUS_NOT_FOUND);
			}
		}

		$limit = min(TaskPager::MAX_LIMIT, max(1, $limit ?? self::DEFAULT_LIMIT));
		$offset = max(0, $offset);
		$result = $this->search->search($this->userId, $query, $boardId, $projectId, $includeClosed, $limit, $offset);

		$response = new JSONResponse($result['rows']);
		$response->addHeader('X-Total-Count', (string)$this->search->countMatching($this->userId, $query, $boardId, $projectId, $includeClosed));

		return $response;
	}
}
