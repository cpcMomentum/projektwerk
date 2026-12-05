<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000033Date20261205000000 extends SimpleMigrationStep {

	public function __construct(
		private IDBConnection $connection,
	) {
	}

	#[\Override]
	public function name(): string {
		return 'Kunde und eigene Firma aus den Boards nachfüllen';
	}

	#[\Override]
	public function description(): string {
		return 'Refill empty customer/org_internal on projects, boards and members from unambiguous board values before org_external is dropped.';
	}

	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('pwerk_projects') || !$schema->hasTable('pwerk_boards') || !$schema->hasTable('pwerk_members')
			|| !$schema->getTable('pwerk_projects')->hasColumn('org_external')
			|| !$schema->getTable('pwerk_boards')->hasColumn('org_external')) {
			return;
		}

		$plan = CompanyRefill::plan(
			$this->rows('pwerk_projects', ['id', 'org_internal', 'org_external', 'customer']),
			$this->rows('pwerk_boards', ['id', 'project_id', 'org_internal', 'org_external', 'customer']),
			$this->rows('pwerk_members', ['id', 'board_id', 'project_id', 'role', 'company']),
		);

		$this->connection->beginTransaction();
		try {
			foreach (['projects' => 'pwerk_projects', 'boards' => 'pwerk_boards'] as $key => $table) {
				foreach ($plan[$key] as $id => $values) {
					foreach ($values as $column => $value) {
						$this->fill($table, $column, $value, $id);
					}
				}
			}
			foreach ($plan['members'] as $id => $company) {
				$this->fill('pwerk_members', 'company', $company, $id);
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();

			throw $e;
		}

		foreach ($plan['conflicts'] as $conflict) {
			$output->warning('Nicht nachgefüllt, ' . $conflict);
		}
		$output->info('Nachgefüllt: ' . count($plan['projects']) . ' Projekt(e), ' . count($plan['boards'])
			. ' Board(s), ' . count($plan['members']) . ' Mitglied(er)');
	}

	/**
	 * @param string $table Tabellenname.
	 * @param list<string> $columns Spalten.
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $table, array $columns): array {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select(...$columns)->from($table)->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}

	/** Schreibt nur in eine noch leere Zelle, damit ein Wiederholungslauf nichts überschreibt. */
	private function fill(string $table, string $column, string $value, int $id): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update($table)
			->set($column, $qb->createNamedParameter($value))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull($column),
				$qb->expr()->eq($column, $qb->createNamedParameter('')),
			));
		$qb->executeStatement();
	}
}
