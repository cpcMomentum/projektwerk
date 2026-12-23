<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Service\AccountType;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapability;
use OCP\IUserSession;

/**
 * What this server offers a client such as the mobile app, answered under
 * `projektwerk` in `GET /ocs/v1.php/cloud/capabilities`.
 *
 * `features` is a list of the keys this server offers; a client gates on a key
 * being in the list, never on a version number. The answer is static on purpose,
 * there is no licence gate; the one per-session fact is the guest flag, which the
 * app shows differently.
 */
class Capabilities implements ICapability {

	/** Contract version of docs/mobile-api.md; raised only for a breaking change. */
	public const API_VERSION = 1;

	public function __construct(
		private IAppManager $apps,
		private IUserSession $session,
		private AccountType $accounts,
	) {
	}

	public function getCapabilities(): array {
		$caps = [
			'version' => $this->apps->getAppVersion(Application::APP_ID),
			'api' => ['version' => self::API_VERSION],
			'features' => ['tasks.paging', 'tasks.filter', 'search', 'attachments.download', 'unread', 'mobile_subscription', 'moderation'],
		];

		$user = $this->session->getUser();
		if ($user !== null) {
			$caps['account'] = ['guest' => $this->accounts->isGuest($user->getUID())];
		}

		return [Application::APP_ID => $caps];
	}
}
