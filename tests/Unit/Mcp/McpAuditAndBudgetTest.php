<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Mcp;

use OCA\Projektwerk\Mcp\Core\AuthenticatedCaller;
use OCA\Projektwerk\Mcp\Core\McpAudit as CoreAudit;
use OCA\Projektwerk\Mcp\Core\McpRateLimiter;
use OCA\Projektwerk\Mcp\McpAudit;
use OCA\Projektwerk\Mcp\McpConfig;
use OCA\Projektwerk\Mcp\ProjektWerkMcp;
use OCA\Projektwerk\Mcp\Tools\WriteTool;
use OCA\Projektwerk\Service\AccountType;
use OCA\Projektwerk\Service\EntitlementService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\RateLimiting\ILimiter;
use PHPUnit\Framework\TestCase;

/** Audit-Zeilen und Budgets bleiben mit dem MCP-Kit dieselben wie vorher. */
class McpAuditAndBudgetTest extends TestCase {

	private function app(): ProjektWerkMcp {
		return new ProjektWerkMcp($this->createStub(McpConfig::class), $this->createStub(EntitlementService::class), $this->createStub(AccountType::class));
	}

	/**
	 * So setzt admin_audit die Zeile zusammen: Werte in der Reihenfolge der Parameter.
	 *
	 * @return list<string>
	 */
	private function auditLines(callable $write): array {
		$lines = [];
		$events = $this->createStub(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(static function (object $event) use (&$lines): void {
			if ($event instanceof CriticalActionPerformedEvent) {
				$lines[] = vsprintf($event->getLogMessage(), array_values($event->getParameters()));
			}
		});
		$write(new McpAudit(new CoreAudit($events, $this->app()), $events));

		return $lines;
	}

	public function testAuditLinesReadAsBefore(): void {
		$caller = new AuthenticatedCaller('anna', 'claude');

		$lines = $this->auditLines(static function (McpAudit $audit) use ($caller): void {
			$audit->record($caller, 'create_ticket', 5, 12);
			$audit->recordVisibility($caller, 5, 12, 'internal', 'public');
		});

		$this->assertSame([
			'ProjektWerk MCP: create_ticket by anna on board 5 ticket 12 via client claude',
			'ProjektWerk MCP: visibility of ticket 12 on board 5 changed from internal to public by anna via client claude',
		], $lines);
	}

	public function testWriteBudgetsKeepTheirNamesAndLimits(): void {
		$this->assertSame(
			['create_ticket' => 60, 'comment' => 120, 'public_comment' => 10, 'attachment' => 60, 'write' => 120],
			WriteTool::WRITE_LIMITS,
		);

		$registered = [];
		$limiter = $this->createStub(ILimiter::class);
		$limiter->method('registerUserRequest')->willReturnCallback(static function (string $identifier, int $limit, int $period) use (&$registered): void {
			$registered[] = [$identifier, $limit, $period];
		});
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($this->createStub(IUser::class));
		$budgets = new McpRateLimiter($limiter, $users, $this->app());
		$caller = new AuthenticatedCaller('anna', 'claude');

		$budgets->allowRead($caller);
		$budgets->allowWrite($caller, 'public_comment', WriteTool::WRITE_LIMITS['public_comment']);

		$this->assertSame([['projektwerk-mcp-read', 1200, 3600], ['projektwerk-mcp-public_comment', 10, 3600]], $registered);
	}
}
