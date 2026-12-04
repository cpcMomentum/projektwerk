<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Controller;

use OCA\Projektwerk\Controller\AiAccessController;
use OCA\Projektwerk\Mcp\Core\McpKeyStore;
use OCA\Projektwerk\Mcp\Core\McpSettings;
use OCA\Projektwerk\Mcp\Core\TokenValidator;
use OCA\Projektwerk\Mcp\McpConfig;
use OCA\Projektwerk\Service\EntitlementService;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class AiAccessControllerTest extends TestCase {

	private McpConfig&MockObject $config;
	private McpKeyStore&MockObject $keys;
	private McpSettings&MockObject $settings;
	private IAppConfig&MockObject $appConfig;
	private IURLGenerator&MockObject $urls;
	private LoggerInterface&MockObject $logger;
	private bool $licensed = true;
	private string $resourceUrl = '';

	protected function setUp(): void {
		$this->config = $this->createMock(McpConfig::class);
		$this->keys = $this->createMock(McpKeyStore::class);
		$this->settings = $this->createMock(McpSettings::class);
		$this->settings->method('resourceUrl')->willReturnCallback(fn (): string => $this->resourceUrl);
		$this->settings->method('allowedClients')->willReturn(['a']);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->urls = $this->createMock(IURLGenerator::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function controller(): AiAccessController {
		$entitlement = $this->createStub(EntitlementService::class);
		$entitlement->method('mcpAllowed')->willReturnCallback(fn (): bool => $this->licensed);
		$validator = $this->createStub(TokenValidator::class);
		$validator->method('isAvailable')->willReturn(true);
		$users = $this->createStub(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => $uid === 'anna' ? 'Anna A.' : null);
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));

		return new AiAccessController(
			$this->createStub(IRequest::class),
			$this->config,
			$entitlement,
			$this->logger,
			$l10n,
			$this->settings,
			$this->keys,
			$validator,
			$users,
			$this->urls,
			$this->appConfig,
			'admin',
		);
	}

	public function testShowCarriesTheMcpStateAndResolvesDisplayNames(): void {
		$this->settings->method('isSwitchedOn')->willReturn(true);
		$this->keys->method('keyDays')->willReturn(30);
		$this->keys->method('accesses')->willReturn([
			['id' => 1, 'userId' => 'anna'],
			['id' => 2, 'userId' => 'gone'],
		]);

		$data = $this->controller()->show()->getData();

		$this->assertTrue($data['enabled']);
		$this->assertSame(['a'], $data['allowedClients']);
		$this->assertSame(30, $data['keyDays']);
		$this->assertTrue($data['oidcAvailable']);
		$this->assertSame(['Anna A.', 'gone'], array_column($data['accesses'], 'displayName'));
	}

	public function testSaveWithoutAnyFieldIs400(): void {
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->save()->getStatus());
	}

	public function testSwitchingOnNeedsWerkPlusButSwitchingOffDoesNot(): void {
		$this->licensed = false;
		$this->settings->expects($this->once())->method('setSwitchedOn')->with(false);

		$on = $this->controller()->save(enabled: true);
		$off = $this->controller()->save(enabled: false);

		$this->assertSame(Http::STATUS_PAYMENT_REQUIRED, $on->getStatus());
		$this->assertTrue($on->getData()['werkplusLimit']);
		$this->assertSame(Http::STATUS_OK, $off->getStatus());
	}

	public function testSwitchingOnWithoutUrlSetsTheAbsoluteMcpRoute(): void {
		$this->urls->expects($this->once())->method('linkToRouteAbsolute')->with('projektwerk.mcp.handle')->willReturn('https://cloud.example/apps/projektwerk/mcp');
		$this->settings->expects($this->once())->method('setSwitchedOn')->with(true);
		$this->appConfig->expects($this->once())->method('setValueString')->with('projektwerk', McpSettings::KEY_RESOURCE_URL, 'https://cloud.example/apps/projektwerk/mcp');

		$this->assertSame(Http::STATUS_OK, $this->controller()->save(enabled: true)->getStatus());
	}

	public function testSwitchingOnKeepsAnExistingUrl(): void {
		$this->resourceUrl = 'https://other.example/mcp';
		$this->urls->expects($this->never())->method('linkToRouteAbsolute');
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->controller()->save(enabled: true);
	}

	public function testClientsAreTrimmedAndStoredCommaSeparated(): void {
		$this->appConfig->expects($this->once())->method('setValueString')->with('projektwerk', McpSettings::KEY_ALLOWED_CLIENTS, 'one,two');

		$this->assertSame(Http::STATUS_OK, $this->controller()->save(allowedClients: [' one ', 'two'])->getStatus());
	}

	public function testInvalidClientsAre400AndNothingIsWritten(): void {
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->keys->expects($this->never())->method('setKeyDays');
		$this->logger->expects($this->never())->method('warning');
		$controller = $this->controller();

		$cases = [
			'verschachtelt' => [[['a']]],
			'Komma im Eintrag' => [['one,two']],
			'leer nach Trim' => [['  ']],
			'zu lang' => [[str_repeat('a', 256)]],
			'zu viele Einträge' => [array_fill(0, 21, 'a')],
			'kein Listen-Array' => [['key' => 'a']],
			'Text statt Liste' => ['a,b'],
		];
		foreach ($cases as $name => [$clients]) {
			$response = $controller->save(allowedClients: $clients);
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus(), $name);
			$this->assertSame('Ungültige Client-ID.', $response->getData()['error'], $name);
		}
	}

	public function testKeyDaysGoToTheStoreAndEveryChangeIsLogged(): void {
		$this->keys->expects($this->once())->method('setKeyDays')->with(45);
		$this->logger->expects($this->once())->method('warning');

		$this->controller()->save(keyDays: 45);
	}

	public function testKeyDaysOutOfRangeIs400AndNothingIsWritten(): void {
		$this->keys->expects($this->never())->method('setKeyDays');
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->logger->expects($this->never())->method('warning');
		$controller = $this->controller();

		foreach ([0, 366, '30', true] as $days) {
			$response = $controller->save(keyDays: $days);
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus(), var_export($days, true));
			$this->assertSame('Die Gültigkeit muss zwischen 1 und 365 Tagen liegen.', $response->getData()['error']);
		}
	}

	public function testTheLimitsThemselvesAreAccepted(): void {
		$this->keys->expects($this->exactly(2))->method('setKeyDays');
		$this->appConfig->expects($this->exactly(2))->method('setValueString');
		$controller = $this->controller();

		foreach ([['keyDays' => 1], ['keyDays' => 365], ['allowedClients' => array_fill(0, 20, 'a')], ['allowedClients' => [str_repeat('a', 255)]]] as $input) {
			$this->assertSame(Http::STATUS_OK, $controller->save(...$input)->getStatus(), (string)json_encode($input));
		}
	}

	public function testBlockAndUnblockAnswer404ForAnUnknownAccess(): void {
		$this->keys->method('block')->willReturnMap([['admin', 1, true], ['admin', 9, false]]);
		$this->keys->method('unblock')->willReturnMap([['admin', 1, true], ['admin', 9, false]]);
		$controller = $this->controller();

		$this->assertSame(Http::STATUS_OK, $controller->block(1)->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->block(9)->getStatus());
		$this->assertSame(Http::STATUS_OK, $controller->unblock(1)->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->unblock(9)->getStatus());
	}

	public function testNoMethodIsOpenToNonAdmins(): void {
		foreach (['show', 'save', 'block', 'unblock'] as $name) {
			$this->assertSame([], (new \ReflectionMethod(AiAccessController::class, $name))->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class), $name);
		}
	}
}
