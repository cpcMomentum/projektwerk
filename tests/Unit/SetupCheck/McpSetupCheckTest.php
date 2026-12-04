<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\SetupCheck;

use OCA\Projektwerk\Mcp\Core\McpDiagnosis;
use OCA\Projektwerk\Mcp\Core\McpSettings;
use OCA\Projektwerk\Mcp\Core\TokenValidator;
use OCA\Projektwerk\Mcp\McpConfig;
use OCA\Projektwerk\Mcp\ProjektWerkMcp;
use OCA\Projektwerk\Service\AccountType;
use OCA\Projektwerk\Service\EntitlementService;
use OCA\Projektwerk\SetupCheck\McpSetupCheck;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\SetupCheck\SetupResult;
use PHPUnit\Framework\TestCase;

class McpSetupCheckTest extends TestCase {

	private function runWith(bool $switchedOn, bool $auditEnabled): SetupResult {
		$mcp = $this->createStub(McpSettings::class);
		$mcp->method('isSwitchedOn')->willReturn($switchedOn);
		$mcp->method('allowedClients')->willReturn(['claude']);
		$mcp->method('resourceUrl')->willReturn('https://cloud.example.org/apps/projektwerk/mcp');

		$entitlement = $this->createStub(EntitlementService::class);
		$entitlement->method('mcpAllowed')->willReturn(true);
		$validator = $this->createStub(TokenValidator::class);
		$validator->method('isAvailable')->willReturn(true);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('never');
		$config = $this->createStub(IConfig::class);
		$config->method('getSystemValueString')->willReturn('redis');
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $app === 'admin_audit' && $auditEnabled);
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));

		$app = new ProjektWerkMcp($this->createStub(McpConfig::class), $entitlement, $this->createStub(AccountType::class));
		$diagnosis = new McpDiagnosis($mcp, $app, $validator, $appConfig, $config, $apps);

		return (new McpSetupCheck($mcp, $diagnosis, $l10n))->run();
	}

	public function testAFullySetUpEndpointWithAuditLogReportsSuccess(): void {
		$this->assertSame(SetupResult::SUCCESS, $this->runWith(true, true)->getSeverity());
	}

	public function testASwitchedOnEndpointWithoutAuditLogIsReported(): void {
		$result = $this->runWith(true, false);

		$this->assertSame(SetupResult::WARNING, $result->getSeverity());
		$this->assertStringContainsString('admin_audit', (string)$result->getDescription());
	}

	public function testASwitchedOffEndpointDoesNotAskForTheAuditLog(): void {
		$this->assertSame(SetupResult::SUCCESS, $this->runWith(false, false)->getSeverity());
	}

	public function testEveryProblemOfTheKitGetsItsOwnText(): void {
		$mcp = $this->createStub(McpSettings::class);
		$mcp->method('isSwitchedOn')->willReturn(true);
		// Mit OAuth in Gebrauch, sonst meldet das Kit die kurze oidc-Verlängerung nicht.
		$mcp->method('allowedClients')->willReturn(['claude']);
		$mcp->method('resourceUrl')->willReturn('');
		$entitlement = $this->createStub(EntitlementService::class);
		$entitlement->method('mcpAllowed')->willReturn(false);
		$validator = $this->createStub(TokenValidator::class);
		$validator->method('isAvailable')->willReturn(true);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('900');
		$config = $this->createStub(IConfig::class);
		$config->method('getSystemValueString')->willReturn('');
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturn(false);
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		$app = new ProjektWerkMcp($this->createStub(McpConfig::class), $entitlement, $this->createStub(AccountType::class));
		$diagnosis = new McpDiagnosis($mcp, $app, $validator, $appConfig, $config, $apps);

		$problems = $diagnosis->problems();
		$text = (string)(new McpSetupCheck($mcp, $diagnosis, $l10n))->run()->getDescription();

		$this->assertCount(5, $problems, 'Alle Kennungen, die für ProjektWerk auftreten können, sollen hier ausgelöst werden (ohne oidc und Clients).');
		foreach (array_keys($problems) as $problem) {
			$this->assertStringNotContainsString($problem, $text, 'Ohne eigenen Text: ' . $problem);
		}
		$this->assertCount(5, explode("\n\n", $text));
		$this->assertStringContainsString('nach 900 Sekunden', $text);
		$this->assertStringContainsString('Verwaltung › KI-Zugriff', $text);
		$this->assertStringNotContainsString('Claude', $text);
	}

	public function testAKeysOnlyInstanceGetsNoWarningAboutOidcRefresh(): void {
		$mcp = $this->createStub(McpSettings::class);
		$mcp->method('isSwitchedOn')->willReturn(true);
		$mcp->method('allowedClients')->willReturn([]);
		$mcp->method('resourceUrl')->willReturn('https://cloud.example.org/apps/projektwerk/mcp');
		$entitlement = $this->createStub(EntitlementService::class);
		$entitlement->method('mcpAllowed')->willReturn(true);
		$validator = $this->createStub(TokenValidator::class);
		$validator->method('isAvailable')->willReturn(false);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('900');
		$config = $this->createStub(IConfig::class);
		$config->method('getSystemValueString')->willReturn('redis');
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturn(true);
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		$app = new ProjektWerkMcp($this->createStub(McpConfig::class), $entitlement, $this->createStub(AccountType::class));

		$result = (new McpSetupCheck($mcp, new McpDiagnosis($mcp, $app, $validator, $appConfig, $config, $apps), $l10n))->run();

		$this->assertSame(SetupResult::SUCCESS, $result->getSeverity());
	}

	public function testTheNameNamesNoVendor(): void {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$check = new McpSetupCheck($this->createStub(McpSettings::class), $this->createStub(McpDiagnosis::class), $l10n);

		$this->assertSame('ProjektWerk: MCP-Endpunkt für KI-Werkzeuge', $check->getName());
	}
}
