<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Mcp;

use OCA\Projektwerk\AppInfo\Application;
use OCP\IAppConfig;

/** Nur der ProjektWerk-eigene Schalter mcp_public_write; die gemeinsamen liest der Kern über McpSettings. */
class McpConfig {

	public const KEY_PUBLIC_WRITE = 'mcp_public_write';

	public function __construct(
		private IAppConfig $config,
	) {
	}

	public function publicWriteAllowed(): bool {
		return $this->config->getValueString(Application::APP_ID, self::KEY_PUBLIC_WRITE, 'no') === 'yes';
	}

	public function setPublicWriteAllowed(bool $allowed): void {
		$this->config->setValueString(Application::APP_ID, self::KEY_PUBLIC_WRITE, $allowed ? 'yes' : 'no');
	}
}
