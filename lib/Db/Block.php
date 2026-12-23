<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Db;

use DateTime;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Eine Person hat eine andere für sich ausgeblendet.
 *
 * @method string|null getUserId()
 * @method void setUserId(string $userId)
 * @method string|null getBlockedUserId()
 * @method void setBlockedUserId(string $blockedUserId)
 * @method DateTime|null getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 */
class Block extends Entity {

	protected ?string $userId = null;
	protected ?string $blockedUserId = null;
	protected ?DateTime $createdAt = null;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('blockedUserId', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
	}
}
