<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Service;

use OCA\Projektwerk\Access\TicketScope;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\Db\Member;
use OCA\Projektwerk\Db\MemberMapper;
use OCA\Projektwerk\Db\Ticket;
use OCA\Projektwerk\Service\LivePushService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/** Ein Hinweis auf eine Änderung erreicht nur, wer den Vorgang sehen darf, und erst am Ende der Anfrage. */
class LivePushServiceTest extends TestCase {

	/** @var list<array{string, mixed}> */
	private array $gesendet = [];

	/** @var list<callable> */
	private array $aufgeschoben = [];

	private int $mitgliederAbfragen = 0;

	private bool $mitgliederFehler = false;

	private bool $pushFehler = false;

	private ?LoggerInterface $logger = null;

	/**
	 * @param bool $mitQueue Ob notify_push eingerichtet ist.
	 */
	private function service(bool $mitQueue = true): LivePushService {
		$members = $this->createStub(MemberMapper::class);
		$members->method('findForBoard')->willReturnCallback(function (): array {
			$this->mitgliederAbfragen++;
			if ($this->mitgliederFehler) {
				throw new \RuntimeException('Datenbank weg');
			}

			return [
				$this->mitglied('anna', 'internal'),
				$this->mitglied('bert', 'internal'),
				$this->mitglied('kunde', 'external'),
				$this->mitglied('kundin', 'external'),
			];
		});
		$queue = $mitQueue ? new class($this->gesendet, $this->pushFehler) {
			/** @param list<array{string, mixed}> $gesendet */
			public function __construct(private array &$gesendet, private bool $fehler) {
			}

			public function push(string $channel, mixed $message): void {
				if ($this->fehler) {
					throw new \RuntimeException('Redis weg');
				}
				$this->gesendet[] = [$channel, $message];
			}
		} : null;
		$aufgeschoben = &$this->aufgeschoben;

		return new class($members, $this->createStub(ContainerInterface::class), $this->logger ?? new NullLogger(), $queue, $aufgeschoben) extends LivePushService {
			/** @param list<callable> $aufgeschoben */
			public function __construct(MemberMapper $members, ContainerInterface $container, LoggerInterface $logger, private ?object $fakeQueue, private array &$aufgeschoben) {
				parent::__construct($members, new TicketScope(), $container, $logger);
			}

			protected function queue(): ?object {
				return $this->fakeQueue;
			}

			protected function defer(callable $callback): void {
				$this->aufgeschoben[] = $callback;
			}
		};
	}

	private function mitglied(string $uid, string $role): Member {
		$member = new Member();
		$member->setUserId($uid);
		$member->setRole($role);

		return $member;
	}

	private function vorgang(int $id, string $visibility, string $creator = 'anna', string $creatorRole = 'internal', int $boardId = 5): Ticket {
		$ticket = new Ticket();
		$ticket->setId($id);
		$ticket->setBoardId($boardId);
		$ticket->setVisibility($visibility);
		$ticket->setCreatorUserId($creator);
		$ticket->setCreatorRole($creatorRole);

		return $ticket;
	}

	private function betrachter(string $uid = 'anna', string $role = 'internal'): ViewerContext {
		return ViewerContext::forMember($uid, 5, 9, $role, false);
	}

	/**
	 * @return array<string, list<int>> Empfänger => Boards
	 */
	private function empfaenger(): array {
		$out = [];
		foreach ($this->gesendet as [$channel, $message]) {
			$this->assertSame('notify_custom', $channel);
			$this->assertSame(LivePushService::MESSAGE, $message['message']);
			$out[$message['user']][] = $message['body']['boardId'];
		}
		ksort($out);

		return $out;
	}

	public function testOeffentlicherVorgangErreichtAlleAusserDemHandelnden(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));
		$this->assertSame([], $this->gesendet, 'Erst nach Abschluss der Anfrage.');

		($this->aufgeschoben[0])();

		$this->assertSame(['bert' => [5], 'kunde' => [5], 'kundin' => [5]], $this->empfaenger());
	}

	public function testInternerVorgangErreichtDieAndereSeiteNie(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'internal'));
		($this->aufgeschoben[0])();

		$this->assertSame(['bert' => [5]], $this->empfaenger());
	}

	public function testInternerVorgangDerKundenseiteErreichtNurDieKundenseite(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter('kunde', 'external'), $this->vorgang(1, 'internal', 'kunde', 'external'));
		($this->aufgeschoben[0])();

		$this->assertSame(['kundin' => [5]], $this->empfaenger());
	}

	public function testPrivaterVorgangErreichtNiemandenAusserDerPersonSelbst(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'private'));
		($this->aufgeschoben[0])();

		$this->assertSame([], $this->gesendet);
	}

	public function testPrivaterVorgangMeldetSichBeiDerErstellerinWennJemandAndersHandelt(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter('bert'), $this->vorgang(1, 'private', 'anna'));
		($this->aufgeschoben[0])();

		$this->assertSame(['anna' => [5]], $this->empfaenger());
	}

	public function testZaehltDenLetztenStandDesVorgangs(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'internal'));
		($this->aufgeschoben[0])();

		$this->assertSame(['bert' => [5]], $this->empfaenger(), 'Wird ein Vorgang intern, erfährt die Kundenseite es erst beim nächsten Nachladen.');
	}

	public function testEinHinweisJePersonUndBoardUndEineMitgliederabfrageJeProjekt(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));
		$service->ticketChanged($this->betrachter(), $this->vorgang(2, 'public'));
		$service->ticketChanged($this->betrachter(), $this->vorgang(3, 'public', boardId: 6));
		$this->assertCount(1, $this->aufgeschoben, 'Ein Nachlauf je Anfrage.');
		($this->aufgeschoben[0])();

		$this->assertSame(['bert' => [5, 6], 'kunde' => [5, 6], 'kundin' => [5, 6]], $this->empfaenger());
		$this->assertSame(1, $this->mitgliederAbfragen);
	}

	public function testOhneNotifyPushPassiertNichts(): void {
		$service = $this->service(mitQueue: false);
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));

		$this->assertSame([], $this->aufgeschoben);
		$this->assertSame(0, $this->mitgliederAbfragen);
	}

	public function testUeberKiWerkzeugOderMailErfaehrtAuchDieHandelndeEsInIhrerAnsicht(): void {
		foreach (['viaTool', 'viaMail'] as $weg) {
			$this->gesendet = [];
			$this->aufgeschoben = [];
			$service = $this->service();
			$service->ticketChanged($this->betrachter()->$weg(), $this->vorgang(1, 'internal'));
			($this->aufgeschoben[0])();

			$this->assertSame(['anna' => [5], 'bert' => [5]], $this->empfaenger(), $weg);
		}
	}

	public function testFehlerBeimLesenDerMitgliederBrichtDenNachlaufNichtAb(): void {
		$this->mitgliederFehler = true;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$this->logger = $logger;
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));

		($this->aufgeschoben[0])();

		$this->assertSame([], $this->gesendet);
	}

	public function testFehlerBeimSendenBrichtDenNachlaufNichtAb(): void {
		$this->pushFehler = true;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$this->logger = $logger;
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));

		($this->aufgeschoben[0])();
	}

	public function testDirektesFlushSendetUndLeertDieListe(): void {
		$service = $this->service();
		$service->ticketChanged($this->betrachter(), $this->vorgang(1, 'public'));
		$service->flush();
		$service->flush();

		$this->assertCount(3, $this->gesendet);
	}
}
