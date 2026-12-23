<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit;

use OCA\Projektwerk\Capabilities;
use OCA\Projektwerk\Service\AccountType;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapability;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class CapabilitiesTest extends TestCase {

	private function capabilities(?string $userId = 'anna', bool $guest = false): Capabilities {
		$apps = $this->createStub(IAppManager::class);
		$apps->method('getAppVersion')->willReturn('0.9.0');

		$session = $this->createStub(IUserSession::class);
		if ($userId === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$session->method('getUser')->willReturn($user);
		}

		$accounts = $this->createStub(AccountType::class);
		$accounts->method('isGuest')->willReturn($guest);

		return new Capabilities($apps, $session, $accounts);
	}

	public function testItIsACapabilityProvider(): void {
		$this->assertInstanceOf(ICapability::class, $this->capabilities());
	}

	public function testItAnswersUnderTheAppId(): void {
		$this->assertSame(['projektwerk'], array_keys($this->capabilities()->getCapabilities()));
	}

	public function testItReportsTheInstalledVersionAndTheContractVersion(): void {
		$caps = $this->capabilities()->getCapabilities()['projektwerk'];

		$this->assertSame('0.9.0', $caps['version']);
		$this->assertSame(1, $caps['api']['version']);
	}

	public function testItListsEveryFeatureTheMobileAppAsksFor(): void {
		$features = $this->capabilities()->getCapabilities()['projektwerk']['features'];

		foreach (['tasks.paging', 'tasks.filter', 'search', 'attachments.download', 'unread', 'mobile_subscription', 'moderation'] as $feature) {
			$this->assertContains($feature, $features);
		}
	}

	public function testFeaturesAreAListOfKeysAndThereIsNoLicenceGate(): void {
		$caps = $this->capabilities()->getCapabilities()['projektwerk'];

		$this->assertTrue(array_is_list($caps['features']));
		$this->assertArrayNotHasKey('mobile', $caps);
	}

	public function testItTellsAGuestSessionThatItIsAGuest(): void {
		$this->assertTrue($this->capabilities('carla', true)->getCapabilities()['projektwerk']['account']['guest']);
		$this->assertFalse($this->capabilities('anna', false)->getCapabilities()['projektwerk']['account']['guest']);
	}

	public function testWithoutASessionItRevealsNothingAboutAnAccount(): void {
		$caps = $this->capabilities(null)->getCapabilities()['projektwerk'];

		$this->assertArrayNotHasKey('account', $caps);
		$this->assertArrayHasKey('features', $caps);
	}
}
