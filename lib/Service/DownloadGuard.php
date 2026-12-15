<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\BeforeDirectFileDownloadEvent;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use OCP\IL10N;

/**
 * Nextcloud enforces "view only / hide download" shares through this event, not through the node API.
 */
class DownloadGuard {

	public function __construct(
		private IEventDispatcher $events,
		private IRootFolder $root,
		private IL10N $l10n,
	) {
	}

	/**
	 * @throws NotPermittedException a share attribute or another app forbids the download
	 */
	public function assertAllowed(string $userId, File $file): void {
		$path = $this->root->getUserFolder($userId)->getRelativePath($file->getPath());
		if ($path === null) {
			throw new NotPermittedException($this->l10n->t('Diese Datei ist nicht erreichbar.'));
		}

		$event = new BeforeDirectFileDownloadEvent($path);
		$this->events->dispatchTyped($event);

		if (!$event->isSuccessful()) {
			throw new NotPermittedException($this->l10n->t('Diese Datei ist nicht erreichbar.'));
		}
	}
}
