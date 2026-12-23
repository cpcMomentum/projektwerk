<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Controller;

use OCA\Projektwerk\Controller\LicenseController;
use OCA\Projektwerk\Controller\MobileLicenseController;
use OCA\Projektwerk\License\LicenseService;
use OCA\Projektwerk\License\Seat\CompanyBasis;
use OCA\Projektwerk\License\Seat\SeatService;
use OCA\Projektwerk\License\Seat\SeatStoreException;
use OCA\Projektwerk\License\WerkPlusApiException;
use OCA\Projektwerk\Service\AccountType;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MobileLicenseControllerTest extends TestCase {

	private const MOBILE = ['contract' => 1, 'access' => true, 'state' => 'store', 'via' => 'store', 'until' => '2027-01-01T00:00:00Z', 'billingIssue' => false, 'storeActive' => true, 'canPurchase' => false, 'refreshDue' => false];
	private const BINDING = '3f2b8c1e-6d4a-4b7e-9a10-5c2d8e7f1a93';

	private LicenseService&MockObject $license;
	private SeatService&MockObject $seat;
	private AccountType&MockObject $accounts;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->license = $this->createMock(LicenseService::class);
		$this->license->method('mobileBasis')->willReturn(CompanyBasis::none());
		$this->seat = $this->createMock(SeatService::class);
		$this->accounts = $this->createMock(AccountType::class);
		$this->accounts->method('isGuest')->willReturn(false);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function controller(?string $userId = 'lea'): MobileLicenseController {
		return new MobileLicenseController($this->createStub(IRequest::class), $this->license, $this->seat, $this->accounts, $this->logger, $userId);
	}

	public function testWithoutASessionEveryActionIsRefused(): void {
		$controller = $this->controller(null);
		foreach ([$controller->status(), $controller->binding(), $controller->refresh()] as $response) {
			$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		}
	}

	public function testEveryMobileRouteIsOpenToANormalUserWhileTheAdminLicenceStaysAdminOnly(): void {
		foreach (['status', 'binding', 'refresh'] as $method) {
			$names = array_map(fn (\ReflectionAttribute $a) => $a->getName(), (new \ReflectionMethod(MobileLicenseController::class, $method))->getAttributes());
			$this->assertContains(NoAdminRequired::class, $names, $method);
		}
		foreach ((new \ReflectionClass(LicenseController::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() !== LicenseController::class || $method->isConstructor()) {
				continue;
			}
			$names = array_map(fn (\ReflectionAttribute $a) => $a->getName(), $method->getAttributes());
			$this->assertNotContains(NoAdminRequired::class, $names, $method->getName());
		}
	}

	public function testTheStoreCallsAreThrottledPerUser(): void {
		foreach (['binding', 'refresh'] as $method) {
			$reflection = new \ReflectionMethod(MobileLicenseController::class, $method);
			$limit = $reflection->getAttributes(UserRateLimit::class)[0]->newInstance();
			$this->assertSame([10, 60], [$limit->getLimit(), $limit->getPeriod()], $method);
		}
	}

	public function testTheRoutesAreRegisteredUnderApiV1License(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$found = [];
		foreach ($routes['ocs'] ?? [] as $route) {
			if (str_starts_with($route['name'], 'mobileLicense#')) {
				$found[$route['name']] = $route['verb'] . ' ' . $route['url'];
			}
		}
		foreach ($routes['routes'] ?? [] as $route) {
			if (str_starts_with($route['name'], 'mobileLicense#')) {
				$found[$route['name']] = $route['verb'] . ' ' . $route['url'];
			}
		}

		$this->assertSame([
			'mobileLicense#status' => 'GET /api/v1/license/status',
			'mobileLicense#binding' => 'POST /api/v1/license/store/binding',
			'mobileLicense#refresh' => 'POST /api/v1/license/store/refresh',
		], $found);
	}

	public function testStatusAnswersOnlyTheMobileBlockForTheCaller(): void {
		$basis = CompanyBasis::paid(null);
		$license = $this->createMock(LicenseService::class);
		$license->method('mobileBasis')->willReturn($basis);
		$this->license = $license;
		$this->seat->expects($this->once())->method('status')->with('lea', $basis, false)->willReturn(self::MOBILE);

		$response = $this->controller()->status();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['mobile' => self::MOBILE], $response->getData());
	}

	public function testStatusNeverCallsTheBackend(): void {
		$this->seat->expects($this->never())->method('refresh');
		$this->seat->expects($this->never())->method('binding');
		$this->seat->method('status')->willReturn(self::MOBILE);

		$this->controller()->status();
	}

	public function testWhenTheCompanyBasisCannotBeReadTheAnswerIsUnreachableNotNone(): void {
		$license = $this->createMock(LicenseService::class);
		$license->method('mobileBasis')->willThrowException(new \RuntimeException('db weg'));
		$this->license = $license;
		$this->seat->expects($this->never())->method('status');

		$response = $this->controller()->status();
		$mobile = $response->getData()['mobile'];

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('unreachable', $mobile['state']);
		$this->assertFalse($mobile['access']);
		$this->assertFalse($mobile['canPurchase']);
	}

	public function testWhenEverythingFailsStatusStillAnswersUnreachableWithoutAPurchase(): void {
		$this->seat->method('status')->willThrowException(new \RuntimeException('kaputt'));

		$response = $this->controller()->status();
		$mobile = $response->getData()['mobile'];

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $mobile['contract']);
		$this->assertSame('unreachable', $mobile['state']);
		$this->assertFalse($mobile['access']);
		$this->assertFalse($mobile['canPurchase']);
		$this->assertSame(['contract', 'access', 'state', 'via', 'until', 'billingIssue', 'storeActive', 'canPurchase', 'refreshDue'], array_keys($mobile));
	}

	public function testAGuestIsAskedAsGuestAndNeverGetsAPurchase(): void {
		$this->accounts = $this->createMock(AccountType::class);
		$this->accounts->method('isGuest')->with('gast')->willReturn(true);
		$guest = ['state' => 'guest', 'via' => 'instance', 'until' => null, 'storeActive' => false] + self::MOBILE;
		$this->seat->expects($this->once())->method('status')->with('gast', $this->anything(), true)->willReturn($guest);

		$mobile = $this->controller('gast')->status()->getData()['mobile'];

		$this->assertSame('guest', $mobile['state']);
		$this->assertTrue($mobile['access']);
		$this->assertFalse($mobile['canPurchase']);
	}

	public function testAGuestInTheTrialOfTheNextcloudStillSeesNoPurchase(): void {
		$this->accounts = $this->createMock(AccountType::class);
		$this->accounts->method('isGuest')->willReturn(true);
		$this->seat->method('status')->willReturn(['state' => 'trial', 'via' => 'instance', 'canPurchase' => true] + self::MOBILE);

		$this->assertFalse($this->controller('gast')->status()->getData()['mobile']['canPurchase']);
	}

	/** @return array<string, array{string, string, ?string}> */
	public static function guestDates(): array {
		return ['company licence' => ['werkplus', 'instance', null], 'company trial' => ['trial', 'instance', null], 'own subscription' => ['store', 'store', '2026-12-30T10:00:00Z']];
	}

	#[DataProvider('guestDates')]
	public function testAGuestDoesNotSeeWhenTheCompanyLicenceEnds(string $state, string $via, ?string $until): void {
		$this->accounts = $this->createMock(AccountType::class);
		$this->accounts->method('isGuest')->willReturn(true);
		$this->seat->method('status')->willReturn(['state' => $state, 'via' => $via, 'until' => '2026-12-30T10:00:00Z'] + self::MOBILE);

		$this->assertSame($until, $this->controller('gast')->status()->getData()['mobile']['until']);
	}

	public function testANormalUserInTheTrialOfTheNextcloudMayPurchase(): void {
		$this->seat->method('status')->willReturn(['state' => 'trial', 'via' => 'instance', 'canPurchase' => true] + self::MOBILE);

		$this->assertTrue($this->controller()->status()->getData()['mobile']['canPurchase']);
	}

	public function testAGuestGetsNoBindingAndNoSeatIsCreated(): void {
		$this->accounts = $this->createMock(AccountType::class);
		$this->accounts->method('isGuest')->willReturn(true);
		$this->seat->expects($this->never())->method('binding');

		$response = $this->controller('gast')->binding();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('GUEST_NOT_ALLOWED', $response->getData()['code']);
	}

	public function testBindingReturnsTheBindingOfTheCaller(): void {
		$this->seat->expects($this->once())->method('binding')->with('lea')->willReturn(self::BINDING);

		$response = $this->controller()->binding();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['binding' => self::BINDING], $response->getData());
	}

	/** @return array<string, array{string, int}> */
	public static function bindingFailures(): array {
		return [
			'rate limited' => ['RATE_LIMITED', Http::STATUS_TOO_MANY_REQUESTS],
			'seat moved twice' => ['SEAT_MOVED', Http::STATUS_CONFLICT],
			'store unavailable' => ['STORE_UNAVAILABLE', Http::STATUS_SERVICE_UNAVAILABLE],
			'unreachable' => ['UNREACHABLE', Http::STATUS_SERVICE_UNAVAILABLE],
			'server error' => ['SERVER_ERROR', Http::STATUS_SERVICE_UNAVAILABLE],
			'invalid answer' => ['INVALID_RESPONSE', Http::STATUS_SERVICE_UNAVAILABLE],
		];
	}

	#[DataProvider('bindingFailures')]
	public function testBindingFailuresCarryOnlyTheCode(string $code, int $status): void {
		$this->seat->method('binding')->willThrowException(new WerkPlusApiException($code, 'Servertext mit seatRef'));

		$response = $this->controller()->binding();

		$this->assertSame($status, $response->getStatus());
		$this->assertSame($code, $response->getData()['code']);
		$this->assertStringNotContainsString('Servertext', json_encode($response->getData()));
	}

	public function testBindingSaysWhenTheStoredValueHasAnUnknownFormat(): void {
		$this->seat->method('binding')->willThrowException(new SeatStoreException('Unbekanntes Format: seat_ref'));

		$response = $this->controller()->binding();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame('SEAT_STORE_UNREADABLE', $response->getData()['code']);
		$this->assertStringNotContainsString('seat_ref', json_encode($response->getData()));
	}

	public function testBindingSurvivesAnUnexpectedError(): void {
		$this->seat->method('binding')->willThrowException(new \RuntimeException('db weg'));

		$response = $this->controller()->binding();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame('SERVER_ERROR', $response->getData()['code']);
	}

	public function testRefreshRefreshesThenAnswersLikeStatus(): void {
		$order = [];
		$this->seat->method('refresh')->willReturnCallback(function (string $user) use (&$order): bool {
			$order[] = "refresh:$user";
			return true;
		});
		$this->seat->method('status')->willReturnCallback(function () use (&$order): array {
			$order[] = 'status';
			return self::MOBILE;
		});

		$response = $this->controller()->refresh();

		$this->assertSame(['refresh:lea', 'status'], $order);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['mobile' => self::MOBILE], $response->getData());
	}

	public function testAnUnsettledRefreshNeverAnswersNoneWithAPurchase(): void {
		$this->seat->method('refresh')->willReturn(false);
		$this->seat->method('status')->willReturn(['state' => 'none', 'access' => false, 'canPurchase' => true, 'refreshDue' => false] + self::MOBILE);

		$mobile = $this->controller()->refresh()->getData()['mobile'];

		$this->assertSame('unreachable', $mobile['state']);
		$this->assertFalse($mobile['canPurchase']);
		$this->assertFalse($mobile['access']);
		$this->assertTrue($mobile['refreshDue']);
	}

	public function testARefreshThatThrowsNeverAnswersNoneWithAPurchase(): void {
		$this->seat->method('refresh')->willThrowException(new \RuntimeException('boom'));
		$this->seat->method('status')->willReturn(['state' => 'none', 'access' => false, 'canPurchase' => true, 'refreshDue' => false] + self::MOBILE);

		$mobile = $this->controller()->refresh()->getData()['mobile'];

		$this->assertSame('unreachable', $mobile['state']);
		$this->assertFalse($mobile['canPurchase']);
	}

	public function testAnUnsettledRefreshKeepsEveryOtherAnswer(): void {
		$this->seat->method('refresh')->willReturn(false);
		$this->seat->method('status')->willReturn(self::MOBILE);

		$this->assertSame(self::MOBILE, $this->controller()->refresh()->getData()['mobile']);
	}

	public function testASettledRefreshMayAnswerNone(): void {
		$none = ['state' => 'none', 'access' => false, 'canPurchase' => true] + self::MOBILE;
		$this->seat->method('refresh')->willReturn(true);
		$this->seat->method('status')->willReturn($none);

		$this->assertSame($none, $this->controller()->refresh()->getData()['mobile']);
	}

	public function testRefreshNeverFailsWithAServerError(): void {
		$this->seat->method('refresh')->willThrowException(new \RuntimeException('boom'));
		$this->seat->method('status')->willThrowException(new \RuntimeException('boom'));

		$response = $this->controller()->refresh();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('unreachable', $response->getData()['mobile']['state']);
	}
}
