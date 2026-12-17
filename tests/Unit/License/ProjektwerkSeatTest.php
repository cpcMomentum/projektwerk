<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\License;

use OCA\Projektwerk\License\InstanceId;
use OCA\Projektwerk\License\ProjektwerkSeat;
use OCA\Projektwerk\License\Seat\CompanyBasis;
use OCA\Projektwerk\License\Seat\SeatService;
use OCA\Projektwerk\Tests\Unit\License\Seat\InMemoryUserConfig;
use OCA\Projektwerk\Tests\Unit\License\Seat\SeatTokenFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ProjektwerkSeatTest extends TestCase {
	use SeatTokenFactory;
	use InMemoryUserConfig;

	private const INSTANCE_ID = 'ocx7k2m9qz4t';

	private function service(?array &$captured = null): SeatService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key, string $default = '') => $key === 'instanceid' ? self::INSTANCE_ID : $default);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn('{"binding":"' . self::BINDING . '"}');
		$http = $this->createMock(IClient::class);
		$http->method('post')->willReturnCallback(function (string $uri, array $options) use ($response, &$captured): IResponse {
			$captured = ['uri' => $uri, 'json' => $options['json']];
			return $response;
		});
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($http);

		$services = [
			IUserConfig::class => $this->userConfig(),
			IClientService::class => $clients,
			ITimeFactory::class => $time,
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			IConfig::class => $config,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $services[$id] ?? throw new \LogicException("unexpected $id"));

		return ProjektwerkSeat::create($container, [self::TEST_KID => self::testKey()['public']]);
	}

	private function ownUuid(): string {
		return InstanceId::derive(self::INSTANCE_ID);
	}

	/** @param array<string, mixed> $claims */
	private function storeAs(string $user, array $claims): void {
		$this->userValues["$user/projektwerk/seat_token"] = $this->token($claims);
	}

	public function testTheSeatIsBuiltForProjektwerkUnderItsOwnAppIdWithItsInstance(): void {
		$service = $this->service($captured);

		$this->assertSame(self::BINDING, $service->binding('anna'));
		$this->assertSame('https://api.werkwolke.de/store/seats', $captured['uri']);
		$this->assertSame('projektwerk', $captured['json']['app']);
		$this->assertSame($this->ownUuid(), $captured['json']['instanceUuid']);
		$this->assertSame(['anna/projektwerk/seat_ref', 'anna/projektwerk/seat_binding'], array_keys($this->userValues));
	}

	public function testItNeverTouchesTheCompanyLicenceStorage(): void {
		$service = $this->service();
		$service->binding('anna');

		foreach (array_keys($this->userValues) as $path) {
			$this->assertStringStartsWith('anna/projektwerk/', $path);
		}
	}

	public function testItAcceptsAProjektwerkTokenWithItsOwnFlag(): void {
		$service = $this->service();
		$service->binding('anna');
		$this->storeAs('anna', $this->seatClaims(['sub' => $this->ownUuid()]));

		$mobile = $service->status('anna', CompanyBasis::none(), false);

		$this->assertSame('store', $mobile['state']);
		$this->assertTrue($mobile['access']);
	}

	/** @return array<string, array{string}> */
	public static function worktimeExamples(): array {
		return [
			'the backend example, store' => ['store-token-payload.json'],
			'the backend example, existing' => ['store-token-payload-existing.json'],
		];
	}

	#[DataProvider('worktimeExamples')]
	public function testAGenuineWorktimeTokenInProjektwerksStorageDoesNotOpenProjektwerk(string $fixture): void {
		$claims = json_decode((string)file_get_contents(__DIR__ . '/Seat/fixtures/' . $fixture), true, 512, JSON_THROW_ON_ERROR);
		$claims['sub'] = $this->ownUuid();
		$service = $this->service();
		$service->binding('anna');
		$this->userValues['anna/projektwerk/seat_binding'] = $claims['seat'];
		$this->storeAs('anna', $claims);

		$mobile = $service->status('anna', CompanyBasis::none(), false);

		$this->assertFalse($mobile['access']);
		$this->assertSame('unreachable', $mobile['state']);
		$this->assertFalse($mobile['canPurchase']);
	}

	public function testATokenWithTheOtherAppsFlagOrBothFlagsDoesNotOpenProjektwerk(): void {
		$service = $this->service();
		$service->binding('anna');

		foreach ([['wt_mobile'], ['pw_mobile', 'wt_mobile']] as $features) {
			$this->storeAs('anna', $this->seatClaims(['sub' => $this->ownUuid(), 'features' => $features]));
			$this->assertFalse($service->status('anna', CompanyBasis::none(), false)['access'], implode(',', $features));
		}
	}

	public function testExistingUsersDoNotExistInProjektwerk(): void {
		$service = $this->service();
		$service->binding('anna');
		$this->storeAs('anna', $this->seatClaims(['sub' => $this->ownUuid(), 'state' => 'existing']));

		$mobile = $service->status('anna', CompanyBasis::none(), false);

		$this->assertFalse($mobile['access']);
		$this->assertNotSame('existing', $mobile['state']);
	}

	public function testAGuestWithoutACompanyLicenceIsFreeAndNeverAsksForAPurchase(): void {
		$mobile = $this->service()->status('gast', CompanyBasis::none(), true);

		$this->assertSame('guest', $mobile['state']);
		$this->assertTrue($mobile['access']);
		$this->assertFalse($mobile['canPurchase']);
	}

	// Ein Platz schaltet im Browser nie etwas frei: nur diese Dateien kennen den Platz.
	public function testOnlyTheMobileRouteTheCommandAndTheWiringKnowTheSeat(): void {
		$allowed = [
			'lib/AppInfo/Application.php',
			'lib/Command/SeatReset.php',
			'lib/Controller/MobileLicenseController.php',
			'lib/License/ProjektwerkSeat.php',
		];
		$root = dirname(__DIR__, 3);
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$path = substr($file->getPathname(), strlen($root) + 1);
			if (!str_ends_with($path, '.php') || str_starts_with($path, 'lib/License/Seat/')) {
				continue;
			}
			$source = (string)file_get_contents($file->getPathname());
			// Die Firmenlizenz liefert nur ihren Beitrag (CompanyBasis); den Platz selbst liest sie nie.
			if ($path === 'lib/License/LicenseService.php') {
				$source = str_replace('License\\Seat\\CompanyBasis', '', $source);
			}
			if (preg_match('/License\\\\Seat\\\\|ProjektwerkSeat|pw_mobile/', $source) === 1) {
				$found[] = $path;
			}
		}
		sort($found);

		$this->assertSame($allowed, $found);
	}

	public function testTheMobileFlagIsNotOneOfTheBrowserFlags(): void {
		$this->assertNotContains(ProjektwerkSeat::MOBILE_FLAG, \OCA\Projektwerk\License\LicenseService::FLAGS);
	}
}
