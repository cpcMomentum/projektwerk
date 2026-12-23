<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000035Date20261223000000 extends SimpleMigrationStep {

	#[\Override]
	public function name(): string {
		return 'Inhalte melden und Personen blockieren';
	}

	#[\Override]
	public function description(): string {
		return 'Add pwerk_reports and pwerk_blocks: reported content and the people a person has blocked. Add moderated_at to pwerk_tickets.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('pwerk_reports')) {
			$table = $schema->createTable('pwerk_reports');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('ticket_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
			$table->addColumn('target_type', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('target_id', Types::BIGINT, ['notnull' => false, 'length' => 20]);
			$table->addColumn('target_user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('reporter_user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('reason', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('note', Types::TEXT, ['notnull' => false]);
			$table->addColumn('audience', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
			$table->addColumn('handled_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('handled_at', Types::DATETIME, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['project_id', 'state'], 'pwerk_rep_proj_state');
			$table->addIndex(['reporter_user_id', 'ticket_id'], 'pwerk_rep_rptr_tkt');
			$table->addIndex(['ticket_id'], 'pwerk_rep_ticket');
			$changed = true;
		}

		if (!$schema->hasTable('pwerk_blocks')) {
			$table = $schema->createTable('pwerk_blocks');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('blocked_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['user_id', 'blocked_user_id'], 'pwerk_blocks_pair_uq');
			$changed = true;
		}

		$tickets = $schema->getTable('pwerk_tickets');
		if (!$tickets->hasColumn('moderated_at')) {
			$tickets->addColumn('moderated_at', Types::DATETIME, ['notnull' => false]);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
