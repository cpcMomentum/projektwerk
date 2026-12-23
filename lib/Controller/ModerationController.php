<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Service\ContentFilter;
use OCA\Projektwerk\Service\ReportClosedException;
use OCA\Projektwerk\Service\ReportService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/** Meldungen an die Administration und die Wortsperre. Admin-only, weil keine Methode #[NoAdminRequired] trägt. */
class ModerationController extends Controller {

	public function __construct(
		IRequest $request,
		private ReportService $reports,
		private ContentFilter $filter,
		private IL10N $l10n,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function show(): JSONResponse {
		return new JSONResponse([
			'reports' => $this->reports->listForAdmin((string)$this->userId),
			'blockedWords' => $this->filter->words(),
		]);
	}

	// Untypisiert, damit ein falscher Typ die übersetzte 400 bekommt.
	public function saveWords(mixed $words = null): JSONResponse {
		if (!is_array($words)) {
			return new JSONResponse(['error' => $this->l10n->t('Die Wortliste ist ungültig.')], Http::STATUS_BAD_REQUEST);
		}
		try {
			return new JSONResponse(['blockedWords' => $this->filter->save($words)]);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[PasswordConfirmationRequired]
	public function resolve(int $reportId, string $action = ''): JSONResponse {
		try {
			return new JSONResponse($this->reports->resolveAsAdmin((string)$this->userId, $reportId, $action));
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => $this->l10n->t('Meldung nicht gefunden.')], Http::STATUS_NOT_FOUND);
		} catch (ReportClosedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
