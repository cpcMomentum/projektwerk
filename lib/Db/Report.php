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
 * Ein gemeldeter Inhalt oder eine gemeldete Person.
 *
 * Der Inhalt selbst steht hier nicht, nur wo er liegt: Eine Kopie überlebte sein Löschen.
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int $projectId)
 * @method int|null getTicketId()
 * @method void setTicketId(?int $ticketId)
 * @method string|null getTargetType()
 * @method void setTargetType(string $targetType)
 * @method int|null getTargetId()
 * @method void setTargetId(?int $targetId)
 * @method string|null getTargetUserId()
 * @method void setTargetUserId(?string $targetUserId)
 * @method string|null getReporterUserId()
 * @method void setReporterUserId(?string $reporterUserId)
 * @method string|null getReason()
 * @method void setReason(string $reason)
 * @method string|null getNote()
 * @method void setNote(?string $note)
 * @method string|null getAudience()
 * @method void setAudience(string $audience)
 * @method string|null getState()
 * @method void setState(string $state)
 * @method DateTime|null getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 * @method string|null getHandledBy()
 * @method void setHandledBy(?string $handledBy)
 * @method DateTime|null getHandledAt()
 * @method void setHandledAt(?DateTime $handledAt)
 */
class Report extends Entity {

	public const TYPE_TICKET = 'ticket';
	public const TYPE_COMMENT = 'comment';
	public const TYPE_ATTACHMENT = 'attachment';
	public const TYPE_USER = 'user';

	public const REASONS = ['harassment', 'hate', 'sexual', 'violence', 'illegal', 'spam', 'other'];

	/** Die Projektverwaltung, die den Vorgang selbst sieht. */
	public const AUDIENCE_MANAGERS = 'managers';
	/** Die Administration der Nextcloud, wenn es keine solche Projektverwaltung gibt. */
	public const AUDIENCE_ADMINS = 'admins';

	public const STATE_OPEN = 'open';
	public const STATE_REMOVED = 'removed';
	public const STATE_DISMISSED = 'dismissed';
	public const STATE_DONE = 'done';

	protected ?int $projectId = null;
	protected ?int $ticketId = null;
	protected ?string $targetType = null;
	protected ?int $targetId = null;
	protected ?string $targetUserId = null;
	protected ?string $reporterUserId = null;
	protected ?string $reason = null;
	protected ?string $note = null;
	protected ?string $audience = null;
	protected ?string $state = null;
	protected ?DateTime $createdAt = null;
	protected ?string $handledBy = null;
	protected ?DateTime $handledAt = null;

	public function __construct() {
		$this->addType('projectId', Types::INTEGER);
		$this->addType('ticketId', Types::INTEGER);
		$this->addType('targetType', Types::STRING);
		$this->addType('targetId', Types::INTEGER);
		$this->addType('targetUserId', Types::STRING);
		$this->addType('reporterUserId', Types::STRING);
		$this->addType('reason', Types::STRING);
		$this->addType('note', Types::TEXT);
		$this->addType('audience', Types::STRING);
		$this->addType('state', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
		$this->addType('handledBy', Types::STRING);
		$this->addType('handledAt', Types::DATETIME);
	}
}
