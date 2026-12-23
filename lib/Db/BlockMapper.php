<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception as DbException;
use OCP\IDBConnection;

/**
 * Wer wen für sich ausgeblendet hat; Grenze ist die Benutzerkennung wie bei den Kanalschaltern.
 *
 * @template-extends QBMapper<Block>
 */
class BlockMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'pwerk_blocks', Block::class);
	}

	/** @return Block[] älteste zuerst */
	public function findForUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('id', 'ASC');

		return $this->findEntities($qb);
	}

	public function add(string $userId, string $blockedUserId): void {
		foreach ($this->findForUser($userId) as $block) {
			if ($block->getBlockedUserId() === $blockedUserId) {
				return;
			}
		}
		$block = new Block();
		$block->setUserId($userId);
		$block->setBlockedUserId($blockedUserId);
		$block->setCreatedAt(new \DateTime());
		try {
			$this->insert($block);
		} catch (DbException $e) {
			// Zweimal gleichzeitig getippt: Das Ergebnis steht schon da.
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
	}

	public function remove(string $userId, string $blockedUserId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('blocked_user_id', $qb->createNamedParameter($blockedUserId)));
		$qb->executeStatement();
	}
}
