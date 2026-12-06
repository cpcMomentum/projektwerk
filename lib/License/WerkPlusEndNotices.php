<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\License;

use OCA\Projektwerk\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/** Eigene Konfiguration statt `werkwolke`, damit jede Werk-App ihr eigenes Ende meldet (entitlement-v1, Abschnitt 6). */
class WerkPlusEndNotices {

	public const SUBJECT = 'werkplus_end';

	public const K_SEEN_KEY = 'werkplus_seen_key';
	public const K_SEEN_UNTIL = 'werkplus_seen_until';
	public const K_NOTICE_END = 'werkplus_notice_end';
	public const K_CHECKED_AT = 'werkplus_end_checked_at';

	private const CHECK_EVERY = 86400;

	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly SharedStore $store,
		private readonly EntitlementTokenVerifier $verifier,
		private readonly IGroupManager $groups,
		private readonly IManager $notifications,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}

	/** Wirft nie: ein Fehler hier darf den Lizenzteil nicht lahmlegen. */
	public function checkIfDue(string $instanceUuid): void {
		try {
			$now = $this->timeFactory->getTime();
			$last = (int)$this->own(self::K_CHECKED_AT);
			// Ein Vermerk in der Zukunft (Uhr zurückgestellt) gilt als fällig.
			if ($last <= $now && $now - $last < self::CHECK_EVERY) {
				return;
			}
			$this->setOwn(self::K_CHECKED_AT, (string)$now);
			$this->store->reload();
			$this->check($instanceUuid, $now);
		} catch (\Throwable $e) {
			$this->logger->info('ProjektWerk: Ende von WerkPlus nicht geprüft', ['reason' => get_class($e) . ': ' . $e->getMessage()]);
		}
	}

	private function check(string $instanceUuid, int $now): void {
		$key = $this->store->key();
		if ($key === '') {
			$this->clear();
			return;
		}
		$keyHash = hash('sha256', LicenseService::normalizeKey($key));

		$token = null;
		$jwt = $this->store->token();
		if ($jwt !== '') {
			try {
				$token = $this->verifier->verify($jwt, $instanceUuid, $now);
			} catch (InvalidTokenException) {
				// Ein Token, das eine Pflichtprüfung nicht besteht, sagt nichts über das Ende; ein neuer Schlüssel räumt trotzdem auf.
				if ($this->own(self::K_SEEN_KEY) !== '' && $this->own(self::K_SEEN_KEY) !== $keyHash) {
					$this->clear();
				}
				return;
			}
		}

		// Am Ende einer freien Lizenz endet kein WerkPlus, auch wenn sie erst nach der Karenz gesehen wird.
		if ($token !== null && $token->tier !== 'werkplus') {
			$this->clear();
			return;
		}

		$ended = $token === null || $token->stateAt($now) === EntitlementToken::STATE_EXPIRED;
		if (!$ended && $token->trial !== true) {
			$this->setOwn(self::K_SEEN_KEY, $keyHash);
			$this->setOwn(self::K_SEEN_UNTIL, (string)($token->licenseValidUntil ?? $token->expiresAt));
			$this->setOwn(self::K_NOTICE_END, '');
			return;
		}
		if ($this->own(self::K_SEEN_KEY) !== $keyHash) {
			$this->clear();
			return;
		}
		if (!$ended) {
			return;
		}

		$seenUntil = $this->own(self::K_SEEN_UNTIL);
		if ($seenUntil === '' || $seenUntil === $this->own(self::K_NOTICE_END)) {
			return;
		}
		// Erst der Vermerk, dann der Versand: lieber eine Meldung verlieren als doppelt schicken.
		$this->setOwn(self::K_NOTICE_END, $seenUntil);
		$this->send((int)$seenUntil, $now);
	}

	/** An die Gruppe `admin` laut Vertrag; `until` ist das gemeldete Laufzeitende. */
	private function send(int $until, int $now): void {
		$admin = $this->groups->get('admin');
		if ($admin === null) {
			return;
		}
		foreach ($admin->getUsers() as $user) {
			try {
				$notification = $this->notifications->createNotification();
				$notification->setApp(Application::APP_ID)
					->setUser($user->getUID())
					->setDateTime((new \DateTime())->setTimestamp($now))
					->setObject('werkplus', (string)$until)
					->setSubject(self::SUBJECT, ['until' => $until]);
				$this->notifications->notify($notification);
			} catch (\Throwable $e) {
				$this->logger->warning('ProjektWerk: Meldung zum Ende von WerkPlus nicht zugestellt', ['reason' => get_class($e) . ': ' . $e->getMessage()]);
			}
		}
	}

	private function clear(): void {
		foreach ([self::K_SEEN_KEY, self::K_SEEN_UNTIL, self::K_NOTICE_END] as $configKey) {
			if ($this->own($configKey) !== '') {
				$this->appConfig->deleteKey(Application::APP_ID, $configKey);
			}
		}
	}

	private function own(string $configKey): string {
		return $this->appConfig->getValueString(Application::APP_ID, $configKey);
	}

	// Nur schreiben, wenn sich etwas ändert.
	private function setOwn(string $configKey, string $value): void {
		if ($this->own($configKey) !== $value) {
			$this->appConfig->setValueString(Application::APP_ID, $configKey, $value);
		}
	}
}
