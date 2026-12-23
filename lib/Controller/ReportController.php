<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\Access\AllowedInArchive;
use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\NotAMemberException;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Service\NotManagerException;
use OCA\Projektwerk\Service\ReportClosedException;
use OCA\Projektwerk\Service\ReportService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/** Inhalte melden, und die Meldungen eines Projekts bearbeiten. Beides geht auch im Archiv, denn dort bleibt alles lesbar. */
class ReportController extends Controller {

	public function __construct(
		IRequest $request,
		private BoardAccess $access,
		private ReportService $service,
		private IL10N $l10n,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[AllowedInArchive]
	#[UserRateLimit(limit: 30, period: 3600)]
	public function create(int $boardId, string $targetType = '', ?int $ticketId = null, ?int $targetId = null, ?string $targetUserId = null, string $reason = '', ?string $note = null): JSONResponse {
		return $this->run($boardId, function (ViewerContext $viewer) use ($targetType, $ticketId, $targetId, $targetUserId, $reason, $note): JSONResponse {
			$report = $this->service->create($viewer, $targetType, $ticketId, $targetId, $targetUserId, $reason, $note);

			return new JSONResponse(['id' => (int)$report->getId(), 'audience' => $report->getAudience()], Http::STATUS_CREATED);
		});
	}

	#[NoAdminRequired]
	public function index(int $boardId): JSONResponse {
		return $this->run($boardId, fn (ViewerContext $viewer): JSONResponse => new JSONResponse($this->service->listForManager($viewer)));
	}

	#[NoAdminRequired]
	#[AllowedInArchive]
	#[UserRateLimit(limit: 300, period: 3600)]
	public function resolve(int $boardId, int $reportId, string $action = ''): JSONResponse {
		return $this->run($boardId, fn (ViewerContext $viewer): JSONResponse => new JSONResponse($this->service->resolveAsManager($viewer, $reportId, $action)));
	}

	/** @param callable(ViewerContext): JSONResponse $action */
	private function run(int $boardId, callable $action): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}
		try {
			return $action($this->access->contextFor($this->userId, $boardId));
		} catch (NotAMemberException) {
			return new JSONResponse(['error' => $this->l10n->t('Board nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (NotManagerException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => $this->l10n->t('Der gemeldete Inhalt ist nicht mehr zu finden.')], Http::STATUS_NOT_FOUND);
		} catch (ReportClosedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
