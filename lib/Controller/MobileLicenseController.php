<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\License\LicenseService;
use OCA\Projektwerk\License\Seat\MobileStatusResolver;
use OCA\Projektwerk\License\Seat\SeatService;
use OCA\Projektwerk\License\Seat\SeatStoreException;
use OCA\Projektwerk\License\WerkPlusApiException;
use OCA\Projektwerk\Service\AccountType;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** Handy-Freigabe je Person; anders als LicenseController (nur Admins) traegt jede Methode #[NoAdminRequired]. */
class MobileLicenseController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly LicenseService $license,
		private readonly SeatService $seats,
		private readonly AccountType $accounts,
		private readonly LoggerInterface $logger,
		private readonly ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// Liest nur gespeicherte Staende, ruft nie das Backend und antwortet nie mit einem Serverfehler.
	#[NoAdminRequired]
	public function status(): JSONResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		return new JSONResponse(['mobile' => $this->mobile(true)]);
	}

	// Holt vorher das Platz-Token; gebremst je Person, antwortet wie `status` und nie mit einem Serverfehler.
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function refresh(): JSONResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			$settled = $this->seats->refresh($this->userId);
		} catch (\Throwable $e) {
			$this->logger->warning('ProjektWerk: Platz-Token nicht erneuert', ['reason' => get_class($e)]);
			$settled = false;
		}
		return new JSONResponse(['mobile' => $this->mobile($settled)]);
	}

	// Gaeste bleiben kostenlos und bekommen keinen Platz.
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function binding(): JSONResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			if ($this->accounts->isGuest($this->userId)) {
				return new JSONResponse(['error' => 'GUEST_NOT_ALLOWED', 'code' => 'GUEST_NOT_ALLOWED'], Http::STATUS_FORBIDDEN);
			}
			return new JSONResponse(['binding' => $this->seats->binding($this->userId)]);
		} catch (WerkPlusApiException $e) {
			$code = $e->getErrorCode();
			$status = match ($code) {
				'RATE_LIMITED' => Http::STATUS_TOO_MANY_REQUESTS,
				'SEAT_MOVED' => Http::STATUS_CONFLICT,
				default => Http::STATUS_SERVICE_UNAVAILABLE,
			};
			return new JSONResponse(['error' => $code, 'code' => $code], $status);
		} catch (SeatStoreException $e) {
			$this->logger->warning('ProjektWerk: Platz-Ablage in unbekanntem Format', ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'SEAT_STORE_UNREADABLE', 'code' => 'SEAT_STORE_UNREADABLE'], Http::STATUS_SERVICE_UNAVAILABLE);
		} catch (\Throwable $e) {
			$this->logger->warning('ProjektWerk: binding nicht lesbar', ['reason' => get_class($e)]);
			return new JSONResponse(['error' => 'SERVER_ERROR', 'code' => 'SERVER_ERROR'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}

	/** @return array<string, mixed> */
	private function mobile(bool $settled): array {
		try {
			$guest = $this->accounts->isGuest($this->userId);
			$mobile = $this->seats->status((string)$this->userId, $this->license->mobileBasis(), $guest);
			if ($guest) {
				// Gaeste sehen nie eine Kaufseite, auch nicht waehrend des Tests der Nextcloud.
				$mobile['canPurchase'] = false;
				if ($mobile['via'] === 'instance') {
					// Wann die Firmenlizenz endet, geht die Kundenseite nichts an.
					$mobile['until'] = null;
				}
			}
			// Ein Aufruf ans Backend blieb ohne Antwort: `none` steht nicht fest, sonst droht ein Doppelkauf.
			return !$settled && $mobile['state'] === 'none'
				? ['state' => 'unreachable', 'canPurchase' => false, 'refreshDue' => true] + $mobile
				: $mobile;
		} catch (\Throwable $e) {
			$this->logger->warning('ProjektWerk: Handy-Status nicht lesbar', ['reason' => get_class($e)]);
			// Kein Kaufangebot, wenn der Zustand unklar ist: die App behaelt ihren letzten Stand.
			return MobileStatusResolver::unreachableFallback();
		}
	}

	private function unauthorized(): JSONResponse {
		return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
	}
}
