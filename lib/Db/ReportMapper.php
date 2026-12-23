<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Db;

use OCA\Projektwerk\Access\ViewerContext;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Meldungen. Der Kontext grenzt nur auf das Projekt ein; wer eine Meldung sehen darf, entscheidet der {@see \OCA\Projektwerk\Service\ReportService}.
 *
 * @template-extends QBMapper<Report>
 */
class ReportMapper extends QBMapper {

	/** Meldungen je Liste; ältere bearbeitete fallen hinten heraus. */
	private const LIST_LIMIT = 200;

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'pwerk_reports', Report::class);
	}

	/** Ob die Meldung noch auf Bearbeitung wartet; mehr verrät diese Abfrage nicht. */
	public function isOpen(int $id): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('state')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$state = $result->fetchOne();
		$result->closeCursor();

		return $state === Report::STATE_OPEN;
	}

	/** @return Report[] Meldungen an die Verwaltung des Projekts, offene zuerst */
	public function findForManagers(ViewerContext $viewer): array {
		return $this->findEntities($this->managersQuery($viewer));
	}

	/** @throws DoesNotExistException */
	public function findOneForManagers(ViewerContext $viewer, int $id): Report {
		$qb = $this->managersQuery($viewer);
		$qb->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity($qb);
	}

	/**
	 * @param int[] $ids nur diese Meldungen; leer heißt alle
	 * @return Report[] Meldungen an die Administration, offene zuerst
	 */
	public function findForAdmins(array $ids = []): array {
		$qb = $this->listQuery(Report::AUDIENCE_ADMINS);
		if ($ids !== []) {
			$qb->andWhere($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
		}

		return $this->findEntities($qb);
	}

	private function managersQuery(ViewerContext $viewer): IQueryBuilder {
		$qb = $this->listQuery(Report::AUDIENCE_MANAGERS);
		$qb->andWhere($qb->expr()->eq('project_id', $qb->createNamedParameter($viewer->projectId, IQueryBuilder::PARAM_INT)));

		return $qb;
	}

	private function listQuery(string $audience): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('audience', $qb->createNamedParameter($audience)))
			// Offene zuerst und darunter die älteste, damit die Grenze und eine Flut neuer Meldungen keine offene verdrängen.
			->orderBy($qb->createFunction('CASE WHEN ' . $qb->expr()->eq('state', $qb->createNamedParameter(Report::STATE_OPEN)) . ' THEN 0 ELSE 1 END'), 'ASC')
			->addOrderBy($qb->createFunction('CASE WHEN ' . $qb->expr()->eq('state', $qb->createNamedParameter(Report::STATE_OPEN)) . ' THEN id ELSE -id END'), 'ASC')
			->setMaxResults(self::LIST_LIMIT);

		return $qb;
	}

	/** Die noch offene Meldung derselben Person zum selben Ziel. */
	public function findOpenDuplicate(Report $report): ?Report {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('reporter_user_id', $qb->createNamedParameter((string)$report->getReporterUserId())))
			->andWhere($qb->expr()->eq('project_id', $qb->createNamedParameter((int)$report->getProjectId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('target_type', $qb->createNamedParameter((string)$report->getTargetType())))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(Report::STATE_OPEN)))
			->setMaxResults(1);
		if ($report->getTargetId() === null) {
			$qb->andWhere($qb->expr()->eq('target_user_id', $qb->createNamedParameter((string)$report->getTargetUserId())));
		} else {
			$qb->andWhere($qb->expr()->eq('target_id', $qb->createNamedParameter((int)$report->getTargetId(), IQueryBuilder::PARAM_INT)));
		}

		return $this->findEntities($qb)[0] ?? null;
	}

	/**
	 * Was diese Person gemeldet hat und was nicht als unbegründet abgelehnt ist.
	 *
	 * @return Report[]
	 */
	public function findReportedBy(string $reporterUserId, ?int $ticketId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('reporter_user_id', $qb->createNamedParameter($reporterUserId)))
			->andWhere($qb->expr()->neq('state', $qb->createNamedParameter(Report::STATE_DISMISSED)));
		if ($ticketId !== null) {
			$qb->andWhere($qb->expr()->eq('ticket_id', $qb->createNamedParameter($ticketId, IQueryBuilder::PARAM_INT)));
		}

		return $this->findEntities($qb);
	}

	/** Schließt eine offene Meldung; false, wenn jemand anders schneller war. */
	public function close(int $id, string $state, string $handledBy, \DateTime $at): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('state', $qb->createNamedParameter($state))
			->set('handled_by', $qb->createNamedParameter($handledBy))
			->set('handled_at', $qb->createNamedParameter($at, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(Report::STATE_OPEN)));

		return $qb->executeStatement() === 1;
	}

	/**
	 * @param int[] $ticketIds nur zu diesen Vorgängen; leer heißt alle
	 * @return Report[] offene Meldungen an Projektverwaltungen
	 */
	public function findOpenForAnyManager(array $ticketIds = []): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('audience', $qb->createNamedParameter(Report::AUDIENCE_MANAGERS)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(Report::STATE_OPEN)));
		if ($ticketIds !== []) {
			$qb->andWhere($qb->expr()->in('ticket_id', $qb->createNamedParameter($ticketIds, IQueryBuilder::PARAM_INT_ARRAY)));
		}

		return $this->findEntities($qb);
	}

	/**
	 * Nur zum Zuordnen einer Meldung; ob eine Person den Vorgang sieht, prüft danach die Sichtbarkeitsregel.
	 *
	 * @return array<string, bool> Mitglied des gemeldeten Projekts => verwaltet es
	 */
	public function membersOfProject(Report $report): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('user_id', 'role', 'is_manager')
			->from('pwerk_members')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter((int)$report->getProjectId(), IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$members = [];
		while ($row = $result->fetch()) {
			$members[(string)$row['user_id']] = (int)$row['is_manager'] === 1 && $row['role'] === ViewerContext::ROLE_INTERNAL;
		}
		$result->closeCursor();

		return $members;
	}

	public function deleteHandledBefore(\DateTime $cutoff): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->neq('state', $qb->createNamedParameter(Report::STATE_OPEN)))
			->andWhere($qb->expr()->lt('handled_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_MUTABLE)));

		return $qb->executeStatement();
	}
}
