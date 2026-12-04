<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Service;

use OCA\Projektwerk\Mcp\Core\McpKeyStore;
use OCA\Projektwerk\Service\MemberLifecycleService;
use OCA\Projektwerk\Service\ProjectLogService;
use OCA\Projektwerk\Service\TicketLogService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MemberLifecycleMcpKeysTest extends TestCase {

	private function db(): IDBConnection {
		$result = $this->createStub(IResult::class);
		$result->method('fetchAll')->willReturn([]);
		$result->method('fetchOne')->willReturn(false);
		$qb = $this->createStub(IQueryBuilder::class);
		foreach (['select', 'selectDistinct', 'from', 'where', 'andWhere', 'update', 'delete', 'set', 'innerJoin', 'orderBy', 'addOrderBy', 'setMaxResults', 'insert', 'values'] as $chained) {
			$qb->method($chained)->willReturnSelf();
		}
		$qb->method('expr')->willReturn($this->createStub(IExpressionBuilder::class));
		$qb->method('func')->willReturn($this->createStub(IFunctionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturn(0);
		$db = $this->createStub(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}

	private function service(McpKeyStore $keys, LoggerInterface $logger): MemberLifecycleService {
		return new MemberLifecycleService(
			$this->db(),
			$logger,
			$this->createStub(TicketLogService::class),
			$this->createStub(IAppConfig::class),
			$this->createStub(ProjectLogService::class),
			$keys,
		);
	}

	public function testForgetDeletesTheAccountsMcpKeys(): void {
		$keys = $this->createMock(McpKeyStore::class);
		$keys->expects($this->once())->method('deleteForUser')->with('anna');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$this->service($keys, $logger)->forget('anna');
	}

	public function testAFailingKeyStoreIsLoggedAndDoesNotBreakTheAccountDeletion(): void {
		$keys = $this->createStub(McpKeyStore::class);
		$keys->method('deleteForUser')->willThrowException(new \RuntimeException('Tabelle fehlt'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->service($keys, $logger)->forget('anna');
	}
}
