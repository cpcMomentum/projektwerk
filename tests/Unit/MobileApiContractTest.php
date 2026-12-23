<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit;

use OCA\Projektwerk\Capabilities;
use PHPUnit\Framework\TestCase;

/**
 * docs/mobile-api.md is the contract the mobile app is built against. It must
 * not drift from the routes it names, and the routes added for the app must be
 * in it.
 */
class MobileApiContractTest extends TestCase {

	private const NEW_ROUTES = [
		'GET /api/v1/search',
		'GET /api/v1/unread',
		'GET /api/v1/boards/{boardId}/attachments/{attachmentId}/download',
		'POST /api/v1/boards/{boardId}/reports',
		'GET /api/v1/blocks',
		'POST /api/v1/blocks',
		'DELETE /api/v1/blocks',
	];

	private string $doc;

	protected function setUp(): void {
		$this->doc = (string)file_get_contents(__DIR__ . '/../../docs/mobile-api.md');
	}

	/** @return list<string> "VERB /path" */
	private function documentedRoutes(): array {
		preg_match_all('/^\|\s*(GET|POST|PUT|PATCH|DELETE)\s*\|\s*`([^`]+)`/m', $this->doc, $m, PREG_SET_ORDER);

		return array_map(static fn (array $row): string => $row[1] . ' ' . $row[2], $m);
	}

	/** @return list<string> */
	private function registeredRoutes(): array {
		$routes = require __DIR__ . '/../../appinfo/routes.php';

		return array_map(static fn (array $route): string => $route['verb'] . ' ' . $route['url'], $routes['routes']);
	}

	public function testTheDocumentExistsAndNamesRoutes(): void {
		$this->assertNotSame('', $this->doc);
		$this->assertGreaterThanOrEqual(10, count($this->documentedRoutes()));
	}

	public function testEveryDocumentedRouteIsRegistered(): void {
		$missing = array_diff($this->documentedRoutes(), $this->registeredRoutes());

		$this->assertSame([], array_values($missing), 'In docs/mobile-api.md, but not in appinfo/routes.php');
	}

	public function testTheRoutesAddedForTheAppAreDocumented(): void {
		$this->assertSame([], array_values(array_diff(self::NEW_ROUTES, $this->documentedRoutes())));
		$this->assertSame([], array_values(array_diff(self::NEW_ROUTES, $this->registeredRoutes())));
	}

	public function testTheContractVersionMatchesTheCapabilities(): void {
		$this->assertMatchesRegularExpression('/^Contract version: (\d+)$/m', $this->doc);
		preg_match('/^Contract version: (\d+)$/m', $this->doc, $m);

		$this->assertSame(Capabilities::API_VERSION, (int)$m[1]);
	}

	public function testTheDocumentExplainsHowToAuthenticate(): void {
		foreach (['OCS-APIRequest', '/ocs/v1.php/cloud/capabilities', 'app password', 'Idempotency-Key', 'version'] as $needle) {
			$this->assertStringContainsString($needle, $this->doc, $needle);
		}
	}

	/** Nextcloud bindet den Anfragekörper über die Parameternamen; ein anderer Name käme still als leerer Wert an. */
	public function testTheReportRouteTakesTheDocumentedFields(): void {
		$names = array_map(static fn (\ReflectionParameter $p): string => $p->getName(), (new \ReflectionMethod(\OCA\Projektwerk\Controller\ReportController::class, 'create'))->getParameters());
		$this->assertSame(['boardId', 'targetType', 'ticketId', 'targetId', 'targetUserId', 'reason', 'note'], $names);
		foreach (array_slice($names, 1) as $name) {
			$this->assertStringContainsString('`' . $name . '`', (string)file_get_contents(__DIR__ . '/../../docs/mobile-api.md'));
		}
	}
}
