<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Integration;

use OCA\Projektwerk\Mcp\Core\AuthenticatedCaller;
use OCA\Projektwerk\Mcp\Core\McpAudit;
use OCA\Projektwerk\Mcp\Core\McpKeyException;
use OCA\Projektwerk\Mcp\Core\McpKeyRepository;
use OCA\Projektwerk\Mcp\Core\McpKeyStore;
use OCA\Projektwerk\Mcp\ProjektWerkMcp;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Server;

/**
 * Das SQL des Kit-Speichers für App-Schlüssel gegen die echte Datenbank.
 * Jeder Test läuft in der zurückgerollten Transaktion der Basisklasse; nur der Wettlauf-Test räumt selbst auf.
 */
class McpKeyStoreTest extends IntegrationTestCase {

	private const ANNA = 'pwkey-anna';
	private const BERT = 'pwkey-bert';

	private int $now = 1_800_000_000;
	private McpKeyStore $store;
	private McpKeyRepository $repository;

	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->storeAt();
	}

	/** Ein Speicher mit einstellbarer Uhr (`$this->now`) über denselben Tabellen. */
	private function storeAt(): McpKeyStore {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$app = Server::get(ProjektWerkMcp::class);
		$this->repository = new McpKeyRepository($this->db, $app);

		return new McpKeyStore($this->repository, $time, Server::get(IAppConfig::class), $app, Server::get(McpAudit::class));
	}

	private function caller(string $uid, string $keyId = '1'): AuthenticatedCaller {
		return new AuthenticatedCaller($uid, AuthenticatedCaller::keyClientId($keyId), AuthenticatedCaller::VIA_KEY, false, $keyId);
	}

	public function testACreatedKeyResolvesAndIsListedWithoutItsHash(): void {
		$created = $this->store->create(self::ANNA, '  Claude  ', true);

		$resolved = $this->store->resolve($created['token']);

		$this->assertNotNull($resolved);
		$this->assertSame(self::ANNA, $resolved->userId);
		$this->assertTrue($resolved->readOnly);
		$this->assertFalse($resolved->expired);
		$this->assertSame((string)$created['key']['id'], $resolved->keyId);
		$keys = $this->store->keysOf(self::ANNA);
		$this->assertCount(1, $keys);
		$this->assertSame('Claude', $keys[0]['name']);
		$this->assertTrue($keys[0]['readOnly']);
		$this->assertNull($keys[0]['lastUsedAt']);
		$this->assertArrayNotHasKey('key_hash', $keys[0]);
		$this->assertArrayNotHasKey('keyHash', $keys[0]);
		$this->assertSame([], $this->store->keysOf(self::BERT));
		$this->assertNull($this->store->resolve(substr($created['token'], 0, -1) . 'x'));
	}

	public function testTheSixthActiveKeyIsRefusedAndAnExpiredOneDoesNotCount(): void {
		for ($i = 1; $i <= McpKeyStore::MAX_PER_USER; $i++) {
			$this->store->create(self::ANNA, 'Key ' . $i, false);
		}
		try {
			$this->store->create(self::ANNA, 'Sechster', false);
			$this->fail('Erwartet: Limit');
		} catch (McpKeyException $e) {
			$this->assertSame(McpKeyException::LIMIT, $e->reason);
		}
		$this->store->create(self::BERT, 'Anderer Nutzer', false);

		// Nach Ablauf aller Schlüssel ist wieder Platz.
		$this->now += (McpKeyStore::DEFAULT_KEY_DAYS + 1) * 86400;
		$this->assertCount(McpKeyStore::MAX_PER_USER, $this->store->keysOf(self::ANNA), 'Abgelaufene bleiben gelistet.');
		$this->store->create(self::ANNA, 'Neu', false);
	}

	public function testAnInvalidNameIsRefused(): void {
		foreach (['', '   ', str_repeat('x', McpKeyStore::NAME_MAX + 1)] as $name) {
			try {
				$this->store->create(self::ANNA, $name, false);
				$this->fail('Erwartet: Name');
			} catch (McpKeyException $e) {
				$this->assertSame(McpKeyException::NAME, $e->reason);
			}
		}
		$this->assertSame([], $this->store->keysOf(self::ANNA));
	}

	public function testAnExpiredKeyStillResolvesButIsMarked(): void {
		$created = $this->store->create(self::ANNA, 'Alt', false);
		$this->now += McpKeyStore::DEFAULT_KEY_DAYS * 86400;

		$resolved = $this->store->resolve($created['token']);

		$this->assertNotNull($resolved);
		$this->assertTrue($resolved->expired);
		$this->assertTrue($this->store->keysOf(self::ANNA)[0]['expired']);
	}

	public function testRevokingOnlyWorksOnOwnKeysAndTakesTheAccessRowAlong(): void {
		$created = $this->store->create(self::ANNA, 'Claude', false);
		$id = (int)$created['key']['id'];
		$this->store->used($this->caller(self::ANNA, (string)$id));

		$this->assertFalse($this->store->revoke(self::BERT, $id), 'fremder Schlüssel');
		$this->assertFalse($this->store->revoke(self::ANNA, $id + 100000), 'unbekannter Schlüssel');
		$this->assertCount(1, $this->store->keysOf(self::ANNA));

		$this->assertTrue($this->store->revoke(self::ANNA, $id));
		$this->assertSame([], $this->store->keysOf(self::ANNA));
		$this->assertNull($this->store->resolve($created['token']));
		$this->assertSame([], $this->ownAccesses(self::ANNA));
	}

	public function testDeleteForUserLeavesOtherUsersAlone(): void {
		$annaKey = $this->store->create(self::ANNA, 'A', false);
		$bertKey = $this->store->create(self::BERT, 'B', false);
		$this->store->used($this->caller(self::ANNA, (string)$annaKey['key']['id']));
		$this->store->used($this->caller(self::BERT, (string)$bertKey['key']['id']));

		$this->store->deleteForUser(self::ANNA);

		$this->assertSame([], $this->store->keysOf(self::ANNA));
		$this->assertSame([], $this->ownAccesses(self::ANNA));
		$this->assertCount(1, $this->store->keysOf(self::BERT));
		$this->assertCount(1, $this->ownAccesses(self::BERT));
		$this->assertNotNull($this->store->resolve($bertKey['token']));
	}

	public function testUsedInsertsOnceThenThrottlesThenUpdates(): void {
		$caller = $this->caller(self::ANNA, '42');

		$this->store->used($caller);
		$first = $this->ownAccesses(self::ANNA);
		$this->assertCount(1, $first);
		$this->assertSame($this->now, $first[0]['lastUsed']);
		$this->assertSame($this->now, $first[0]['firstSeen']);
		$this->assertSame('key:42', $first[0]['credential']);
		$this->assertSame(AuthenticatedCaller::VIA_KEY, $first[0]['via']);

		$this->now += McpKeyStore::USED_INTERVAL - 1;
		$this->store->used($caller);
		$this->assertSame($first[0]['lastUsed'], $this->ownAccesses(self::ANNA)[0]['lastUsed'], 'innerhalb des Intervalls kein Schreiben');

		$this->now += 1;
		$this->store->used($caller);
		$after = $this->ownAccesses(self::ANNA);
		$this->assertCount(1, $after);
		$this->assertSame($this->now, $after[0]['lastUsed']);
		$this->assertSame($first[0]['firstSeen'], $after[0]['firstSeen']);
	}

	public function testKeysOfShowsTheLastUsedTime(): void {
		$created = $this->store->create(self::ANNA, 'Claude', false);
		$this->store->used($this->caller(self::ANNA, (string)$created['key']['id']));

		$this->assertSame($this->now, $this->store->keysOf(self::ANNA)[0]['lastUsedAt']);
	}

	/**
	 * Zwei gleichzeitige erste Aufrufe: der zweite Einfügeversuch darf nicht scheitern. Auf PostgreSQL bricht ein
	 * Konfliktversuch eine offene Transaktion ab, deshalb läuft dieser Test außerhalb davon und räumt selbst auf.
	 */
	public function testTheDuplicateInsertAccessRaceIsHarmless(): void {
		$this->db->rollBack();
		$uid = 'pwkey-race-' . bin2hex(random_bytes(4));
		try {
			$this->repository->insertAccess($uid, 'key:7', AuthenticatedCaller::VIA_KEY, $this->now);
			$this->repository->insertAccess($uid, 'key:7', AuthenticatedCaller::VIA_KEY, $this->now + 5);

			$rows = $this->ownAccesses($uid);
			$this->assertCount(1, $rows);
			$this->assertSame($this->now, $rows[0]['lastUsed'], 'die erste Zeile bleibt unverändert');
		} finally {
			$this->repository->deleteAccessesForUser($uid);
		}
	}

	public function testBlockAndUnblockSetBlockedReasonAndAccessesIncludeKeyNames(): void {
		$created = $this->store->create(self::ANNA, 'Mein Claude', false);
		$caller = $this->caller(self::ANNA, (string)$created['key']['id']);
		$this->store->used($caller);
		$access = $this->ownAccesses(self::ANNA)[0];

		$this->assertNull($this->store->blockedReason($caller));
		$this->assertSame('Mein Claude', $access['keyName']);

		$this->assertTrue($this->store->block('admin', $access['id']));
		$this->assertSame('Zugriff gesperrt', $this->store->blockedReason($caller));
		$this->assertSame($this->now, $this->ownAccesses(self::ANNA)[0]['blockedAt']);

		$this->assertTrue($this->store->unblock('admin', $access['id']));
		$this->assertNull($this->store->blockedReason($caller));
		$this->assertNull($this->ownAccesses(self::ANNA)[0]['blockedAt']);

		$this->assertFalse($this->store->block('admin', $access['id'] + 100000));
		$this->assertFalse($this->store->unblock('admin', $access['id'] + 100000));
	}

	public function testABlockOnOneRowCoversEveryRowOfThePersonAndNobodyElse(): void {
		$first = $this->store->create(self::ANNA, 'Erster', false);
		$callerFirst = $this->caller(self::ANNA, (string)$first['key']['id']);
		$this->store->used($callerFirst);
		$bert = $this->store->create(self::BERT, 'Bert', false);
		$callerBert = $this->caller(self::BERT, (string)$bert['key']['id']);
		$this->store->used($callerBert);
		$this->assertTrue($this->store->block('admin', $this->ownAccesses(self::ANNA)[0]['id']));

		$later = $this->store->create(self::ANNA, 'Später', false);
		$callerLater = $this->caller(self::ANNA, (string)$later['key']['id']);
		$this->store->used($callerLater);
		$oauth = new AuthenticatedCaller(self::ANNA, 'claude-client');
		$this->store->used($oauth);

		foreach ([$callerFirst, $callerLater, $oauth] as $caller) {
			$this->assertSame('Zugriff gesperrt', $this->store->blockedReason($caller));
		}
		$this->assertNull($this->store->blockedReason($callerBert));
		foreach ($this->ownAccesses(self::ANNA) as $row) {
			$this->assertSame($this->now, $row['blockedAt']);
		}
		$this->assertNull($this->ownAccesses(self::BERT)[0]['blockedAt']);
	}

	public function testRevokingABlockedKeyKeepsTheBlock(): void {
		$created = $this->store->create(self::ANNA, 'Gesperrt', false);
		$caller = $this->caller(self::ANNA, (string)$created['key']['id']);
		$this->store->used($caller);
		$this->assertTrue($this->store->block('admin', $this->ownAccesses(self::ANNA)[0]['id']));

		$this->assertTrue($this->store->revoke(self::ANNA, (int)$created['key']['id']));

		$rows = $this->ownAccesses(self::ANNA);
		$this->assertCount(1, $rows, 'Die gesperrte Zeile bleibt stehen.');
		$this->assertNull($rows[0]['keyName']);
		$this->assertNotNull($rows[0]['blockedAt']);
		$this->assertSame('Zugriff gesperrt', $this->store->blockedReason($caller));
		$this->assertSame('Zugriff gesperrt', $this->store->blockedReason($this->caller(self::ANNA, '999999')));
	}

	public function testUnblockingViaAnotherRowLiftsTheBlockAndClearsTheRevokedKeysRow(): void {
		$old = $this->store->create(self::ANNA, 'Alt', false);
		$this->store->used($this->caller(self::ANNA, (string)$old['key']['id']));
		$this->assertTrue($this->store->block('admin', $this->ownAccesses(self::ANNA)[0]['id']));
		$this->assertTrue($this->store->revoke(self::ANNA, (int)$old['key']['id']));
		$new = $this->store->create(self::ANNA, 'Neu', false);
		$callerNew = $this->caller(self::ANNA, (string)$new['key']['id']);
		$this->store->used($callerNew);
		$newRow = array_values(array_filter($this->ownAccesses(self::ANNA), static fn (array $row): bool => $row['keyName'] === 'Neu'))[0];

		$this->assertTrue($this->store->unblock('admin', $newRow['id']));

		$rows = $this->ownAccesses(self::ANNA);
		$this->assertCount(1, $rows, 'Die Zeile des widerrufenen Schlüssels ist weg.');
		$this->assertSame('Neu', $rows[0]['keyName']);
		$this->assertNull($rows[0]['blockedAt']);
		$this->assertNull($this->store->blockedReason($callerNew));
	}

	public function testAnAccessOfAnOauthClientHasNoKeyName(): void {
		$caller = new AuthenticatedCaller(self::ANNA, 'claude-client');
		$this->store->used($caller);

		$access = $this->ownAccesses(self::ANNA)[0];

		$this->assertSame(AuthenticatedCaller::VIA_OAUTH, $access['via']);
		$this->assertNull($access['keyName']);
		$this->assertNull($this->store->blockedReason($caller));
	}

	public function testKeyDaysAreClampedAndSetTheExpiry(): void {
		$config = Server::get(IAppConfig::class);
		$before = $config->getValueInt('projektwerk', McpKeyStore::KEY_DAYS, McpKeyStore::DEFAULT_KEY_DAYS);
		try {
			$this->store->setKeyDays(0);
			$this->assertSame(McpKeyStore::MIN_KEY_DAYS, $this->store->keyDays());
			$this->store->setKeyDays(10000);
			$this->assertSame(McpKeyStore::MAX_KEY_DAYS, $this->store->keyDays());
			$this->store->setKeyDays(30);
			$created = $this->store->create(self::ANNA, 'Kurz', false);
			$this->assertSame($this->now + 30 * 86400, $created['key']['expiresAt']);
		} finally {
			$config->setValueInt('projektwerk', McpKeyStore::KEY_DAYS, $before);
		}
	}

	/** @return list<array<string, mixed>> */
	private function ownAccesses(string $uid): array {
		return array_values(array_filter($this->store->accesses(), static fn (array $access): bool => $access['userId'] === $uid));
	}
}
