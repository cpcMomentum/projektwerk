<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Migration;

use Closure;
use OCA\Projektwerk\Mcp\Core\McpKeySchema;
use OCA\Projektwerk\Mcp\ProjektWerkMcp;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000032Date20261204000000 extends SimpleMigrationStep {

	#[\Override]
	public function name(): string {
		return 'App-Schlüssel für den MCP-Zugang';
	}

	#[\Override]
	public function description(): string {
		return 'Add pwerk_mcp_keys and pwerk_mcp_access: app keys and the access list of the MCP endpoint.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		return McpKeySchema::ensure($schema, ProjektWerkMcp::KEY_TABLE, ProjektWerkMcp::ACCESS_TABLE) ? $schema : null;
	}
}
