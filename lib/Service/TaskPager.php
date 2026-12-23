<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

/**
 * Cuts one page out of an already filtered list.
 *
 * Paging happens after the visibility rule, never inside the query: the rule
 * stays the single place in TicketScope, and a count can only ever state how
 * many items this viewer may see.
 */
final class TaskPager {

	public const MAX_LIMIT = 100;

	/**
	 * @template T
	 * @param list<T> $items
	 * @param int|null $limit null keeps the whole list (what the web UI asks for)
	 * @return array{items: list<T>, page: array{total: int, offset: int, limit: int|null, hasMore: bool}}
	 */
	public static function slice(array $items, ?int $limit, int $offset): array {
		$items = array_values($items);
		$total = count($items);
		$offset = max(0, $offset);

		if ($limit === null) {
			return ['items' => array_slice($items, $offset), 'page' => ['total' => $total, 'offset' => $offset, 'limit' => null, 'hasMore' => false]];
		}

		$limit = min(self::MAX_LIMIT, max(1, $limit));

		return [
			'items' => array_slice($items, $offset, $limit),
			'page' => ['total' => $total, 'offset' => $offset, 'limit' => $limit, 'hasMore' => $offset + $limit < $total],
		];
	}
}
