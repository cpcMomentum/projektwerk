<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Mcp;

use OCA\Projektwerk\Mcp\Core\McpSettings;
use OCA\Projektwerk\Mcp\McpConfig;
use OCA\Projektwerk\Mcp\ProjektWerkMcp;
use OCA\Projektwerk\Service\AccountType;
use OCA\Projektwerk\Service\EntitlementService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

class McpConfigTest extends TestCase {

	/**
	 * @param array<string, string> $values
	 */
	private function config(array $values): McpConfig {
		return new McpConfig($this->appConfig($values));
	}

	/**
	 * Die gemeinsamen Schalter liest der Kern, unter der App-ID von ProjektWerk.
	 *
	 * @param array<string, string> $values
	 */
	private function settings(array $values): McpSettings {
		$app = new ProjektWerkMcp($this->config([]), $this->createStub(EntitlementService::class), $this->createStub(AccountType::class));

		return new McpSettings($this->appConfig($values), $app);
	}

	/**
	 * @param array<string, string> $values
	 */
	private function appConfig(array $values): IAppConfig {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $app === 'projektwerk' ? ($values[$key] ?? $default) : $default,
		);

		return $appConfig;
	}

	public function testOnlyFullyConfiguredEndpointIsEnabled(): void {
		$full = ['mcp_enabled' => 'yes', 'mcp_resource_url' => 'https://c.example/apps/projektwerk/mcp', 'mcp_allowed_clients' => 'a, b ,'];

		$this->assertTrue($this->settings($full)->isEnabled());
		$this->assertSame(['a', 'b'], $this->settings($full)->allowedClients());
		$this->assertFalse($this->settings(['mcp_enabled' => 'no'] + $full)->isEnabled());
		$this->assertFalse($this->settings(['mcp_resource_url' => ''] + $full)->isEnabled());
		// App-Schlüssel brauchen keinen zugelassenen oidc-Client.
		$this->assertTrue($this->settings(['mcp_allowed_clients' => ' , '] + $full)->isEnabled());
	}

	public function testPublicWriteIsOffUnlessSwitchedOn(): void {
		$this->assertFalse($this->config([])->publicWriteAllowed());
		$this->assertFalse($this->config(['mcp_public_write' => 'no'])->publicWriteAllowed());
		$this->assertTrue($this->config(['mcp_public_write' => 'yes'])->publicWriteAllowed());
	}

	public function testOriginMustBeOurOwnWhenSent(): void {
		$config = $this->settings(['mcp_resource_url' => 'https://Cloud.Example:8443/index.php/apps/projektwerk/mcp']);

		$this->assertTrue($config->originAllowed(''), 'ohne Origin (Server-zu-Server)');
		$this->assertTrue($config->originAllowed('https://cloud.example:8443'), 'eigener, Groß/klein egal');
		$this->assertTrue($config->originAllowed('https://cloud.example:8443/'));
		$this->assertFalse($config->originAllowed('https://evil.example'));
		$this->assertFalse($config->originAllowed('https://cloud.example'), 'anderer Port');
		$this->assertFalse($config->originAllowed('http://cloud.example:8443'), 'anderes Schema');
		$this->assertFalse($config->originAllowed('null'));
		$this->assertFalse($this->settings([])->originAllowed('https://cloud.example'), 'ohne URL zu');
	}
}
