<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000034Date20261205000001 extends SimpleMigrationStep {

	#[\Override]
	public function name(): string {
		return 'Alte Kundenspalte org_external entfernen';
	}

	#[\Override]
	public function description(): string {
		return 'Drop org_external from pwerk_projects and pwerk_boards; customer replaced it.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if ($schema->hasTable('pwerk_projects')) {
			$projects = $schema->getTable('pwerk_projects');
			if ($projects->hasColumn('org_external')) {
				$projects->dropColumn('org_external');
				$changed = true;
			}
		}
		if ($schema->hasTable('pwerk_boards')) {
			$boards = $schema->getTable('pwerk_boards');
			if ($boards->hasColumn('org_external')) {
				$boards->dropColumn('org_external');
				$changed = true;
			}
		}

		return $changed ? $schema : null;
	}
}
