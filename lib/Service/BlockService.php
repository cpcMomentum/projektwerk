<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Db\Block;
use OCA\Projektwerk\Db\BlockMapper;
use OCA\Projektwerk\Db\MemberMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUserManager;

/** Personen für sich ausblenden; die blockierte Person erfährt davon nichts. */
class BlockService {

	public function __construct(
		private BlockMapper $blocks,
		private BoardAccess $access,
		private MemberMapper $members,
		private IUserManager $users,
		private IL10N $l10n,
	) {
	}

	/** @return list<array{userId: string, displayName: string, createdAt: ?string}> */
	public function list(string $userId): array {
		return array_map(function (Block $block): array {
			$uid = (string)$block->getBlockedUserId();

			return [
				'userId' => $uid,
				'displayName' => $this->users->getDisplayName($uid) ?? $uid,
				'createdAt' => $block->getCreatedAt()?->format(\DateTime::ATOM),
			];
		}, $this->blocks->findForUser($userId));
	}

	/** @return array<string, true> Kennungen, die diese Person blockiert hat */
	public function blockedBy(string $userId): array {
		$uids = [];
		foreach ($this->blocks->findForUser($userId) as $block) {
			$uids[(string)$block->getBlockedUserId()] = true;
		}

		return $uids;
	}

	/**
	 * @throws \InvalidArgumentException die eigene Kennung
	 * @throws DoesNotExistException     niemand aus einem gemeinsamen Projekt
	 */
	public function block(string $userId, string $blockedUserId): void {
		if ($userId === $blockedUserId) {
			throw new \InvalidArgumentException($this->l10n->t('Dich selbst kannst du nicht blockieren.'));
		}
		if (!$this->sharesProject($userId, $blockedUserId)) {
			throw new DoesNotExistException($this->l10n->t('Person nicht gefunden.'));
		}
		$this->blocks->add($userId, $blockedUserId);
	}

	public function unblock(string $userId, string $blockedUserId): void {
		$this->blocks->remove($userId, $blockedUserId);
	}

	private function sharesProject(string $userId, string $other): bool {
		$seen = [];
		foreach ($this->access->allContextsFor($userId) as $viewer) {
			if (isset($seen[$viewer->projectId])) {
				continue;
			}
			$seen[$viewer->projectId] = true;
			foreach ($this->members->findForBoard($viewer) as $member) {
				if ((string)$member->getUserId() === $other) {
					return true;
				}
			}
		}

		return false;
	}
}
