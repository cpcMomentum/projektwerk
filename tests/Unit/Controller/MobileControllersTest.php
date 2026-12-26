<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Controller;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Controller\AttachmentController;
use OCA\Projektwerk\Controller\SearchController;
use OCA\Projektwerk\Controller\TaskController;
use OCA\Projektwerk\Controller\UnreadController;
use OCA\Projektwerk\Db\BoardMapper;
use OCA\Projektwerk\Db\StepMapper;
use OCA\Projektwerk\Db\TicketMapper;
use OCA\Projektwerk\Service\AttachmentService;
use OCA\Projektwerk\Service\IdempotencyService;
use OCA\Projektwerk\Service\TicketReadModel;
use OCA\Projektwerk\Service\TicketSearchService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Without a session none of the mobile read routes may answer with data.
 */
class MobileControllersTest extends TestCase {

	public function testEveryMobileReadRouteRefusesARequestWithoutASession(): void {
		$request = $this->createStub(IRequest::class);

		$responses = [
			(new TaskController($request, $this->createStub(TicketMapper::class), $this->createStub(StepMapper::class), $this->createStub(BoardMapper::class), null))->index(),
			(new SearchController($request, $this->createStub(TicketSearchService::class), $this->createStub(BoardAccess::class), null))->index('x'),
			(new UnreadController($request, $this->createStub(TicketReadModel::class), $this->createStub(BoardMapper::class), null))->index(),
			(new AttachmentController($request, $this->createStub(AttachmentService::class), $this->createStub(BoardAccess::class), $this->createStub(IdempotencyService::class), null, $this->createStub(IL10N::class)))->download(1, 1),
		];

		foreach ($responses as $response) {
			$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		}
	}

	public function testASearchWithoutTextOrWithTooMuchTextIsRefused(): void {
		$controller = new SearchController($this->createStub(IRequest::class), $this->createStub(TicketSearchService::class), $this->createStub(BoardAccess::class), 'anna');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->index('   ')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->index(str_repeat('a', SearchController::MAX_QUERY_LENGTH + 1))->getStatus());
	}

	public function testASearchTermThatIsNotTextIsRefusedNotCrashed(): void {
		$controller = new SearchController($this->createStub(IRequest::class), $this->createStub(TicketSearchService::class), $this->createStub(BoardAccess::class), 'anna');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->index(['a'])->getStatus());
	}

	public function testActiveContentIsSentAsPlainBytes(): void {
		$contentType = new \ReflectionMethod(AttachmentController::class, 'contentType');

		foreach (['text/html' => 'application/octet-stream', 'text/html; charset=utf-8' => 'application/octet-stream', 'IMAGE/SVG+XML' => 'application/octet-stream', 'application/xml' => 'application/octet-stream', '' => 'application/octet-stream', 'application/pdf' => 'application/pdf', 'image/png' => 'image/png'] as $in => $out) {
			$this->assertSame($out, $contentType->invoke(null, $in), $in);
		}
		$this->assertSame('application/octet-stream', $contentType->invoke(null, null));
	}
}
