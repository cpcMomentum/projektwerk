<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Service;

use OCA\Projektwerk\Service\TaskPager;
use PHPUnit\Framework\TestCase;

class TaskPagerTest extends TestCase {

	public function testWithoutALimitItReturnsEverythingLikeBefore(): void {
		$page = TaskPager::slice(['a', 'b', 'c'], null, 0);

		$this->assertSame(['a', 'b', 'c'], $page['items']);
		$this->assertSame(['total' => 3, 'offset' => 0, 'limit' => null, 'hasMore' => false], $page['page']);
	}

	public function testItCutsTheRequestedWindow(): void {
		$page = TaskPager::slice(['a', 'b', 'c', 'd', 'e'], 2, 1);

		$this->assertSame(['b', 'c'], $page['items']);
		$this->assertSame(['total' => 5, 'offset' => 1, 'limit' => 2, 'hasMore' => true], $page['page']);
	}

	public function testTheLastPageHasNoMore(): void {
		$page = TaskPager::slice(['a', 'b', 'c'], 2, 2);

		$this->assertSame(['c'], $page['items']);
		$this->assertFalse($page['page']['hasMore']);
	}

	public function testAnOffsetBeyondTheEndGivesAnEmptyPageNotAnError(): void {
		$page = TaskPager::slice(['a'], 10, 50);

		$this->assertSame([], $page['items']);
		$this->assertSame(1, $page['page']['total']);
		$this->assertFalse($page['page']['hasMore']);
	}

	public function testTheLimitIsReducedToTheMaximum(): void {
		$this->assertSame(TaskPager::MAX_LIMIT, TaskPager::slice(range(1, 300), 5000, 0)['page']['limit']);
		$this->assertCount(TaskPager::MAX_LIMIT, TaskPager::slice(range(1, 300), 5000, 0)['items']);
	}

	public function testALimitBelowOneAndANegativeOffsetAreRaisedToTheirMinimum(): void {
		$page = TaskPager::slice(['a', 'b'], 0, -4);

		$this->assertSame(['a'], $page['items']);
		$this->assertSame(1, $page['page']['limit']);
		$this->assertSame(0, $page['page']['offset']);
	}

	public function testTheItemsAreReindexed(): void {
		$page = TaskPager::slice([5 => 'a', 9 => 'b', 12 => 'c'], 2, 1);

		$this->assertSame([0, 1], array_keys($page['items']));
	}
}
