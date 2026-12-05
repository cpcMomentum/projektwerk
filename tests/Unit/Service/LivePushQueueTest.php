<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Service;

use OCA\Projektwerk\Access\TicketScope;
use OCA\Projektwerk\Db\MemberMapper;
use OCA\Projektwerk\Service\LivePushService;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/** Die weiche Abhängigkeit: ohne notify_push, mit verwerfender Queue oder mit kaputtem Container bleibt alles still. */
#[RunTestsInSeparateProcesses]
class LivePushQueueTest extends TestCase {

	private function service(ContainerInterface $container): LivePushService {
		return new class($this->createStub(MemberMapper::class), new TicketScope(), $container, new NullLogger()) extends LivePushService {
			public function resolved(): ?object {
				return $this->queue();
			}
		};
	}

	private function container(mixed $queue): ContainerInterface {
		$container = $this->createStub(ContainerInterface::class);
		if ($queue instanceof \Throwable) {
			$container->method('get')->willThrowException($queue);
		} else {
			$container->method('get')->willReturn($queue);
		}

		return $container;
	}

	private function defineQueue(): void {
		eval('namespace OCA\NotifyPush\Queue; interface IQueue { public function push(string $channel, $message): void; }'
			. ' class NullQueue implements IQueue { public function push(string $channel, $message): void {} }'
			. ' class RedisQueue implements IQueue { public function push(string $channel, $message): void {} }');
	}

	public function testOhneNotifyPushGibtEsKeineQueue(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull($this->service($container)->resolved());
	}

	public function testVerwerfendeQueueZaehltAlsNichtVorhanden(): void {
		$this->defineQueue();
		$this->assertNull($this->service($this->container(new \OCA\NotifyPush\Queue\NullQueue()))->resolved());
	}

	public function testEchteQueueWirdGenutzt(): void {
		$this->defineQueue();
		$queue = new \OCA\NotifyPush\Queue\RedisQueue();
		$this->assertSame($queue, $this->service($this->container($queue))->resolved());
	}

	public function testKaputterContainerZaehltAlsNichtVorhanden(): void {
		$this->defineQueue();
		$this->assertNull($this->service($this->container(new \RuntimeException('nicht registriert')))->resolved());
	}
}
