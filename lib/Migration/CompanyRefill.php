<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Migration;

/** Füllt leere Kunden und eigene Firmen am Projekt aus eindeutigen Board-Werten, bevor `org_external` wegfällt. */
final class CompanyRefill {

	/**
	 * @param list<array<string, mixed>> $projects Zeilen mit id, org_internal, org_external, customer.
	 * @param list<array<string, mixed>> $boards Zeilen mit id, project_id, org_internal, org_external, customer.
	 * @param list<array<string, mixed>> $members Zeilen mit id, board_id, project_id, role, company.
	 * @return array{projects: array<int, array<string, string>>, boards: array<int, array<string, string>>, members: array<int, string>, conflicts: list<string>}
	 */
	public static function plan(array $projects, array $boards, array $members): array {
		$boardsByProject = [];
		$projectOfBoard = [];
		foreach ($boards as $board) {
			if ($board['project_id'] === null) {
				continue;
			}
			$boardsByProject[(int)$board['project_id']][] = $board;
			$projectOfBoard[(int)$board['id']] = (int)$board['project_id'];
		}

		$plan = ['projects' => [], 'boards' => [], 'members' => [], 'conflicts' => []];
		$customerOf = [];
		$orgInternalOf = [];

		foreach ($projects as $project) {
			$id = (int)$project['id'];
			$projectBoards = $boardsByProject[$id] ?? [];

			if (self::isEmpty($project['customer']) && self::isEmpty($project['org_external'])) {
				$customer = self::unique($projectBoards, 'org_external', $id, $plan['conflicts']);
				if ($customer !== null) {
					$plan['projects'][$id]['customer'] = $customer;
					$customerOf[$id] = $customer;
					foreach ($projectBoards as $board) {
						if (self::isEmpty($board['customer'])) {
							$plan['boards'][(int)$board['id']]['customer'] = $customer;
						}
					}
				}
			}

			if (self::isEmpty($project['org_internal'])) {
				$orgInternal = self::unique($projectBoards, 'org_internal', $id, $plan['conflicts']);
				if ($orgInternal !== null) {
					$plan['projects'][$id]['org_internal'] = $orgInternal;
					$orgInternalOf[$id] = $orgInternal;
					foreach ($projectBoards as $board) {
						if (self::isEmpty($board['org_internal'])) {
							$plan['boards'][(int)$board['id']]['org_internal'] = $orgInternal;
						}
					}
				}
			}
		}

		foreach ($members as $member) {
			if (!self::isEmpty($member['company'])) {
				continue;
			}
			$projectId = $member['project_id'] !== null
				? (int)$member['project_id']
				: ($projectOfBoard[(int)$member['board_id']] ?? null);
			if ($projectId === null) {
				continue;
			}
			$company = $member['role'] === 'external'
				? ($customerOf[$projectId] ?? null)
				: ($orgInternalOf[$projectId] ?? null);
			if ($company !== null) {
				$plan['members'][(int)$member['id']] = $company;
			}
		}

		return $plan;
	}

	/**
	 * @param list<array<string, mixed>> $boards Boards eines Projekts.
	 * @param string $column Quellspalte.
	 * @param int $projectId Projekt für die Konfliktmeldung.
	 * @param list<string> $conflicts Sammelt Projekte mit widersprüchlichen Boards.
	 */
	private static function unique(array $boards, string $column, int $projectId, array &$conflicts): ?string {
		$values = [];
		foreach ($boards as $board) {
			if (!self::isEmpty($board[$column])) {
				$values[(string)$board[$column]] = true;
			}
		}
		if (count($values) > 1) {
			$conflicts[] = 'Projekt ' . $projectId . ': ' . $column . ' uneinheitlich (' . implode(', ', array_keys($values)) . ')';

			return null;
		}

		return $values === [] ? null : (string)array_key_first($values);
	}

	private static function isEmpty(mixed $value): bool {
		return $value === null || $value === '';
	}
}
