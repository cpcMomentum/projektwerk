<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCP\IGroupManager;

/** Wer eine Meldung bekommt, die keine Projektverwaltung sehen darf. Nur Empfänger, kein Zugriff auf Projektdaten. */
class AdminRecipients {

	public function __construct(
		private IGroupManager $groups,
	) {
	}

	/** @return list<string> wer in der Administration die Meldung bearbeitet: möglichst weder die gemeinte noch die meldende Person */
	public function handlers(string $targetUserId, string $reporterUserId): array {
		$uids = array_values(array_map(
			static fn ($user): string => $user->getUID(),
			$this->groups->get('admin')?->getUsers() ?? [],
		));
		foreach ([[$targetUserId, $reporterUserId], [$targetUserId], []] as $involved) {
			$handlers = array_values(array_diff($uids, $involved));
			if ($handlers !== []) {
				return $handlers;
			}
		}

		return [];
	}
}
