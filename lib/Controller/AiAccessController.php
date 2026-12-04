<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Mcp\Core\McpKeyStore;
use OCA\Projektwerk\Mcp\Core\McpSettings;
use OCA\Projektwerk\Mcp\Core\TokenValidator;
use OCA\Projektwerk\Mcp\McpConfig;
use OCA\Projektwerk\Service\EntitlementService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/** Admin-only, weil keine Methode #[NoAdminRequired] trägt. */
class AiAccessController extends Controller {

	public function __construct(
		IRequest $request,
		private McpConfig $config,
		private EntitlementService $entitlement,
		private LoggerInterface $logger,
		private IL10N $l10n,
		private McpSettings $settings,
		private McpKeyStore $keys,
		private TokenValidator $validator,
		private IUserManager $users,
		private IURLGenerator $urls,
		private IAppConfig $appConfig,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function show(): JSONResponse {
		$accesses = array_map(fn (array $access): array => $access + [
			'displayName' => $this->users->getDisplayName($access['userId']) ?? $access['userId'],
		], $this->keys->accesses());

		return new JSONResponse([
			'publicWrite' => $this->config->publicWriteAllowed(),
			'werkplus' => $this->entitlement->mcpAllowed(),
			'enabled' => $this->settings->isSwitchedOn(),
			'url' => $this->settings->resourceUrl(),
			'allowedClients' => $this->settings->allowedClients(),
			'keyDays' => $this->keys->keyDays(),
			'oidcAvailable' => $this->validator->isAvailable(),
			'accesses' => $accesses,
		]);
	}

	// Clients und Frist untypisiert, damit falsche Typen die übersetzte 400 bekommen statt der leeren des Dispatchers.
	public function save(?bool $publicWrite = null, ?bool $enabled = null, mixed $allowedClients = null, mixed $keyDays = null): JSONResponse {
		if ($publicWrite === null && $enabled === null && $allowedClients === null && $keyDays === null) {
			return new JSONResponse([], Http::STATUS_BAD_REQUEST);
		}
		// Prüfung vor jedem Schreiben, damit eine ungültige Anfrage nichts verändert.
		if ($allowedClients !== null && (!is_array($allowedClients) || !$this->validClients($allowedClients))) {
			return new JSONResponse(['error' => $this->l10n->t('Ungültige Client-ID.')], Http::STATUS_BAD_REQUEST);
		}
		if ($keyDays !== null && (!is_int($keyDays) || $keyDays < McpKeyStore::MIN_KEY_DAYS || $keyDays > McpKeyStore::MAX_KEY_DAYS)) {
			return new JSONResponse(['error' => $this->l10n->t('Die Gültigkeit muss zwischen %1$s und %2$s Tagen liegen.', [McpKeyStore::MIN_KEY_DAYS, McpKeyStore::MAX_KEY_DAYS])], Http::STATUS_BAD_REQUEST);
		}
		// Ausschalten muss auch ohne Lizenz gehen.
		if (($publicWrite === true || $enabled === true) && !$this->entitlement->mcpAllowed()) {
			return new JSONResponse(['error' => $this->l10n->t('Der KI-Zugriff über MCP ist Teil von WerkPlus.'), 'werkplusLimit' => true], Http::STATUS_PAYMENT_REQUIRED);
		}

		if ($publicWrite !== null) {
			$this->config->setPublicWriteAllowed($publicWrite);
			$this->logger->warning('KI-Schreiben in kundensichtbare Vorgänge {state} durch {user}', [
				'app' => Application::APP_ID,
				'state' => $publicWrite ? 'erlaubt' : 'gesperrt',
				'user' => $this->userId,
			]);
		}
		if ($enabled !== null) {
			$this->settings->setSwitchedOn($enabled);
			if ($enabled && $this->settings->resourceUrl() === '') {
				$this->appConfig->setValueString(Application::APP_ID, McpSettings::KEY_RESOURCE_URL, $this->urls->linkToRouteAbsolute(Application::APP_ID . '.mcp.handle'));
			}
			$this->logger->warning('MCP-Zugang {state} durch {user}', [
				'app' => Application::APP_ID,
				'state' => $enabled ? 'eingeschaltet' : 'ausgeschaltet',
				'user' => $this->userId,
			]);
		}
		if ($allowedClients !== null) {
			$clients = array_map(static fn (string $id): string => trim($id), $allowedClients);
			$this->appConfig->setValueString(Application::APP_ID, McpSettings::KEY_ALLOWED_CLIENTS, implode(',', $clients));
			$this->logger->warning('Zugelassene MCP-Clients geändert durch {user}', ['app' => Application::APP_ID, 'user' => $this->userId]);
		}
		if ($keyDays !== null) {
			$this->keys->setKeyDays($keyDays);
			$this->logger->warning('Laufzeit der MCP-Schlüssel auf {days} Tage gesetzt durch {user}', [
				'app' => Application::APP_ID,
				'days' => $this->keys->keyDays(),
				'user' => $this->userId,
			]);
		}

		return $this->show();
	}

	/**
	 * @param array<mixed> $clients
	 */
	private function validClients(array $clients): bool {
		// Kein Komma, weil die Liste komma-getrennt gespeichert wird.
		if (!array_is_list($clients) || count($clients) > 20) {
			return false;
		}
		foreach ($clients as $client) {
			if (!is_string($client)) {
				return false;
			}
			$id = trim($client);
			if ($id === '' || mb_strlen($id) > 255 || str_contains($id, ',')) {
				return false;
			}
		}

		return true;
	}

	public function block(int $id): JSONResponse {
		return $this->setBlocked($id, true);
	}

	public function unblock(int $id): JSONResponse {
		return $this->setBlocked($id, false);
	}

	private function setBlocked(int $id, bool $blocked): JSONResponse {
		$admin = (string)$this->userId;
		$done = $blocked ? $this->keys->block($admin, $id) : $this->keys->unblock($admin, $id);
		if (!$done) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		}
		$this->logger->warning('MCP-Zugriff {id} {state} durch {user}', [
			'app' => Application::APP_ID,
			'id' => $id,
			'state' => $blocked ? 'gesperrt' : 'entsperrt',
			'user' => $this->userId,
		]);

		return $this->show();
	}
}
