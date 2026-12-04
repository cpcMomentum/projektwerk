<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Integration;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\NotAMemberException;
use OCA\Projektwerk\Access\TicketScope;
use OCA\Projektwerk\Command\ProjectSetManager;
use OCA\Projektwerk\Db\MailOutbox;
use OCA\Projektwerk\Db\MailOutboxMapper;
use OCA\Projektwerk\Db\ProjectLog;
use OCA\Projektwerk\Db\TicketLog;
use OCA\Projektwerk\Db\TicketMapper;
use OCA\Projektwerk\Db\TicketReadMapper;
use OCA\Projektwerk\Listener\UserCreatedListener;
use OCA\Projektwerk\Mcp\Core\McpKeyStore;
use OCA\Projektwerk\Service\BoardService;
use OCA\Projektwerk\Service\MemberLifecycleService;
use OCA\Projektwerk\Service\MemberService;
use OCA\Projektwerk\Service\ProjectLogService;
use OCA\Projektwerk\Service\TicketDependencyService;
use OCA\Projektwerk\Service\TicketLogService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use OCP\User\Events\UserCreatedEvent;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Was zurueckbleibt, wenn eine Person geht.
 *
 * §29: Beim Loeschen eines Kontos werden dessen private Vorgaenge entfernt und
 * offene Zuweisungen aufgehoben — „sonst blieben unsichtbare Tickets und ein
 * ewiges ‚wartet auf Kunde' stehen, die sich **mangels Admin-Ausnahme nicht
 * aufraeumen liessen**".
 *
 * Dieser letzte Halbsatz ist der Grund fuer den Test: In jeder anderen App
 * koennte ein Administrator hinterherraeumen. Hier waere ein uebersehener
 * privater Vorgang fuer immer da.
 */
class MemberLifecycleTest extends IntegrationTestCase {

	private LeakMatrixFixture $fixture;
	private MemberLifecycleService $lifecycle;

	protected function setUp(): void {
		parent::setUp();

		$this->fixture = new LeakMatrixFixture();
		$this->lifecycle = Server::get(MemberLifecycleService::class);
	}

	/**
	 * **Der private Vorgang verschwindet, der oeffentliche bleibt.**
	 *
	 * Das ist der Unterschied zwischen Aufraeumen und Arbeit vernichten: Ein
	 * oeffentlicher Vorgang gehoert dem Projekt, nicht der Person.
	 */
	public function testOnlyThePrivateTicketsOfThatPersonAreRemoved(): void {
		$tickets = Server::get(TicketMapper::class);
		$anna = $this->fixture->contextFor(LeakMatrixFixture::ANNA);

		$privat = $this->fixture->ticketIds['private/anna'];
		$oeffentlich = $this->fixture->ticketIds['public/anna'];

		$this->assertSame(
			TicketScope::VISIBILITY_PRIVATE,
			$tickets->findVisible($anna, $privat)->getVisibility(),
			'Der Aufbau stimmt nicht — ohne privaten Vorgang misst der Test nichts.',
		);

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		// **Direkt in der Tabelle nachsehen, nicht ueber einen Betrachter.**
		//
		// Der erste Anlauf dieses Tests fragte `findVisibleInBoard` fuer Bert —
		// und war gruen, auch als das Loeschen ausgebaut war. Kein Wunder:
		// Annas privater Vorgang war fuer Bert nie sichtbar, `assertNotContains`
		// traf also immer zu. Ein Test, der die Mutation ueberlebt, prueft
		// nichts.
		//
		// Ueber einen Betrachter geht es hier grundsaetzlich nicht: Die einzige
		// Person, die den Vorgang je sehen konnte, ist geloescht. Genau das ist
		// ja der Grund, warum aufgeraeumt werden muss.
		$this->assertSame(0, $this->zeilenMitId('pwerk_tickets', $privat), 'Der private Vorgang muss weg sein.');
		$this->assertSame(
			1,
			$this->zeilenMitId('pwerk_tickets', $oeffentlich),
			'Der oeffentliche gehoert dem Projekt und bleibt.',
		);

		// Und seine Kinder gehen mit — sonst blieben Zeilen ohne Vorgang.
		$this->assertSame(0, $this->kinderVon('pwerk_steps', $privat));
		$this->assertSame(0, $this->kinderVon('pwerk_comments', $privat));
	}

	public function testForgettingAPersonRemovesTheirReadMarksAndTheLinksOfTheirPrivateTickets(): void {
		$privat = $this->fixture->ticketIds['private/anna'];
		$oeffentlich = $this->fixture->ticketIds['public/anna'];
		$anna = $this->fixture->contextFor(LeakMatrixFixture::ANNA);
		Server::get(TicketDependencyService::class)->add($anna, $privat, $oeffentlich);
		Server::get(TicketDependencyService::class)->add($anna, $this->fixture->ticketIds['internal/anna'], $privat);
		$reads = Server::get(TicketReadMapper::class);
		$reads->markSeen(LeakMatrixFixture::ANNA, $oeffentlich);
		$reads->markSeen(LeakMatrixFixture::ANNA, $privat);
		$reads->markSeen(LeakMatrixFixture::BERT, $oeffentlich);
		$reads->markSeen(LeakMatrixFixture::BERT, $privat);
		$this->vorgemerkteMail($privat, LeakMatrixFixture::BERT);

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$this->assertSame(0, $this->kinderVon('pwerk_reads', $privat), 'Auch fremde Lesemarken am entfernten Vorgang gehen mit.');
		$this->assertSame(0, $this->kinderVon('pwerk_mail_outbox', $privat), 'Keine vorgemerkte Mail zeigt auf einen Vorgang, den es nicht mehr gibt.');

		$this->assertSame(0, $this->lesemarken(LeakMatrixFixture::ANNA), 'Wann die Person was gelesen hat, überlebt ihr Konto nicht.');
		$this->assertSame(1, $this->lesemarken(LeakMatrixFixture::BERT), 'Fremde Lesemarken bleiben.');
		$this->assertSame(0, $this->verknuepfungenMit($privat), 'Keine Verknüpfung zeigt auf einen Vorgang, den es nicht mehr gibt.');
	}

	public function testRemovingFromAProjectClearsReadMarksAndLinksThereOnly(): void {
		$privat = $this->fixture->ticketIds['private/bert'];
		$bert = $this->fixture->contextFor(LeakMatrixFixture::BERT);
		Server::get(TicketDependencyService::class)->add($bert, $privat, $this->fixture->ticketIds['public/bert']);
		$reads = Server::get(TicketReadMapper::class);
		$reads->markSeen(LeakMatrixFixture::BERT, $this->fixture->ticketIds['public/anna']);
		$reads->markSeen(LeakMatrixFixture::BERT, $this->fixture->ticketIds['b:internal/bert']);

		$this->vorgemerkteMail($privat, LeakMatrixFixture::ANNA);

		$this->lifecycle->removeFromProject(LeakMatrixFixture::BERT, $this->fixture->projectId);

		$this->assertSame(0, $this->kinderVon('pwerk_mail_outbox', $privat));
		$this->assertSame(1, $this->lesemarken(LeakMatrixFixture::BERT), 'Nur die Lesemarke aus dem anderen Projekt bleibt.');
		$this->assertSame(0, $this->verknuepfungenMit($privat));
	}

	private function vorgemerkteMail(int $ticketId, string $recipient): void {
		$mail = new MailOutbox();
		$mail->setTicketId($ticketId);
		$mail->setRecipientUid($recipient);
		$mail->setEvent('comment');
		$mail->setStatus('pending');
		$mail->setAttempts(0);
		$mail->setCreatedAt(new \DateTime());
		Server::get(MailOutboxMapper::class)->insert($mail);
	}

	private function lesemarken(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from('pwerk_reads')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));

		return (int)$qb->executeQuery()->fetchOne();
	}

	private function verknuepfungenMit(int $ticketId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from('pwerk_ticket_deps')
			->where($qb->expr()->orX(
				$qb->expr()->eq('ticket_id', $qb->createNamedParameter($ticketId, IQueryBuilder::PARAM_INT)),
				$qb->expr()->eq('depends_on_id', $qb->createNamedParameter($ticketId, IQueryBuilder::PARAM_INT)),
			));

		return (int)$qb->executeQuery()->fetchOne();
	}

	/**
	 * @param string $tabelle Tabellenname ohne Praefix.
	 * @param int $id Primaerschluessel.
	 */
	private function zeilenMitId(string $tabelle, int $id): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from($tabelle)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id)));

		return (int)$qb->executeQuery()->fetchOne();
	}

	/**
	 * @param string $tabelle Tabellenname ohne Praefix.
	 * @param int $ticketId Kennung des Vorgangs.
	 */
	private function kinderVon(string $tabelle, int $ticketId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from($tabelle)
			->where($qb->expr()->eq('ticket_id', $qb->createNamedParameter($ticketId)));

		return (int)$qb->executeQuery()->fetchOne();
	}

	/**
	 * **Offene Zuweisungen werden geloest** — sonst wartet das Board ewig.
	 *
	 * Der Wartezustand wird aus offenen Schritten gerechnet; ein Schritt, der
	 * einer geloeschten Person gehoert, wird nie erledigt.
	 */
	public function testOpenAssignmentsAreReleased(): void {
		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_steps')
			->where($qb->expr()->eq('assigned_user_id', $qb->createNamedParameter(LeakMatrixFixture::ANNA)));

		$this->assertSame(
			0,
			(int)$qb->executeQuery()->fetchOne(),
			'Kein Schritt darf noch der geloeschten Person gehoeren.',
		);

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_tickets')
			->where($qb->expr()->eq('responsible_user_id', $qb->createNamedParameter(LeakMatrixFixture::ANNA)));

		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne());
	}

	/**
	 * Die Mitgliedschaft geht mit — und mit ihr der Zugang.
	 */
	public function testTheMembershipIsGoneToo(): void {
		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_members')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(LeakMatrixFixture::ANNA)));

		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne());
	}

	/**
	 * **Das board-begrenzte Entfernen (§5.29, manuell) räumt dieselben Spuren
	 * auf wie das Kontolöschen** — nur eben auf genau diesem Projekt.
	 *
	 * Geprüft an demselben Aufbau: Annas privater Vorgang verschwindet, ihr
	 * öffentlicher bleibt dem Projekt, ihre Zuweisungen sind gelöst, ihre
	 * Mitgliedschaft ist weg.
	 */
	public function testRemoveFromProjectClearsThePerson(): void {
		$privat = $this->fixture->ticketIds['private/anna'];
		$oeffentlich = $this->fixture->ticketIds['public/anna'];

		$this->lifecycle->removeFromProject(LeakMatrixFixture::ANNA, $this->fixture->projectId);

		$this->assertSame(0, $this->zeilenMitId('pwerk_tickets', $privat), 'Der private Vorgang muss weg sein.');
		$this->assertSame(1, $this->zeilenMitId('pwerk_tickets', $oeffentlich), 'Der öffentliche gehört dem Projekt und bleibt.');
		$this->assertSame(0, $this->kinderVon('pwerk_steps', $privat));
		$this->assertSame(0, $this->kinderVon('pwerk_comments', $privat));

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_members')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(LeakMatrixFixture::ANNA)))
			->andWhere($qb->expr()->eq('board_id', $qb->createNamedParameter($this->fixture->boardId)));
		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne(), 'Die Mitgliedschaft auf diesem Projekt muss weg sein.');

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_tickets')
			->where($qb->expr()->eq('responsible_user_id', $qb->createNamedParameter(LeakMatrixFixture::ANNA)))
			->andWhere($qb->expr()->eq('board_id', $qb->createNamedParameter($this->fixture->boardId)));
		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne(), 'Keine Zuständigkeit dieser Person darf bleiben.');
	}

	/**
	 * **Entfernen über ein Geschwister-Board entzieht den Zugriff auf das ganze
	 * Projekt.** Die Mitgliedschaft gilt projektweit; ihre Zeile nennt nur das
	 * Heimat-Board. Früher grenzte das Löschen auf das Board des Betrachters
	 * ein: Über ein zweites Board traf es keine Zeile, meldete Erfolg, und die
	 * Person blieb Mitglied.
	 */
	public function testRemovingViaASiblingBoardRevokesTheWholeProject(): void {
		$access = Server::get(BoardAccess::class);
		$anna = $access->contextFor(LeakMatrixFixture::ANNA, $this->fixture->boardId);
		$zweites = (int)Server::get(BoardService::class)->createInProject($anna, 'Zweites Board')->getId();

		// Anna handelt vom zweiten Board aus; Dirks Heimat-Board ist das erste.
		Server::get(MemberService::class)->remove(
			$access->contextFor(LeakMatrixFixture::ANNA, $zweites),
			LeakMatrixFixture::DIRK,
		);

		$verweigert = 0;
		foreach ([$this->fixture->boardId, $zweites] as $boardId) {
			try {
				$access->contextFor(LeakMatrixFixture::DIRK, $boardId);
			} catch (NotAMemberException) {
				$verweigert++;
			}
		}

		$this->assertSame(2, $verweigert, 'Dirk darf nach dem Entfernen auf keinem Board des Projekts mehr Zugriff haben.');
	}

	/**
	 * Trifft das Löschen der Mitgliedschaft keine Zeile, scheitert das
	 * Entfernen laut, statt Erfolg zu melden.
	 */
	public function testRemoveFailsLoudlyWhenNoMembershipWasDeleted(): void {
		$this->expectException(\RuntimeException::class);
		$this->lifecycle->removeFromProject(LeakMatrixFixture::FREMD, $this->fixture->projectId);
	}

	/**
	 * Die bezifferte Vorschau zählt nur die privaten Vorgänge **dieser** Person
	 * auf **diesem** Projekt — je Person und board-begrenzt.
	 *
	 * Anna hat auf dem anderen Projekt keinen privaten Vorgang: Dort zählt für
	 * sie null, obwohl sie auf dem ersten einen hat. Das ist die Gegenprobe auf
	 * den `project_id`-Filter.
	 */
	public function testCountPrivateIsScopedToTheProject(): void {
		$this->assertSame(
			1,
			$this->lifecycle->countPrivateInProject(LeakMatrixFixture::ANNA, $this->fixture->projectId),
			'Anna hat genau einen privaten Vorgang auf diesem Projekt.',
		);

		$this->assertSame(
			0,
			$this->lifecycle->countPrivateInProject(LeakMatrixFixture::ANNA, $this->fixture->otherProjectId),
			'Auf dem anderen Projekt hat Anna keinen privaten Vorgang.',
		);

		// Bert hat seinen eigenen privaten Vorgang auf diesem Projekt — die
		// Zählung ist je Person, Annas Zahl schließt ihn nicht ein und umgekehrt.
		$this->assertSame(
			1,
			$this->lifecycle->countPrivateInProject(LeakMatrixFixture::BERT, $this->fixture->projectId),
			'Bert hat seinen eigenen privaten Vorgang.',
		);
	}

	/**
	 * **Board-begrenzt heißt board-begrenzt.** Bert aus dem ersten Projekt zu
	 * entfernen lässt seine Spuren im zweiten unangetastet — Mitgliedschaft und
	 * Vorgänge dort bleiben.
	 *
	 * Ohne den `project_id`-Filter wäre `removeFromProject` still ein `forget`: Es
	 * risse einer Person überall den Boden weg, obwohl sie nur aus einem Projekt
	 * gehen soll.
	 */
	public function testRemoveFromProjectDoesNotTouchOtherProjects(): void {
		$privatHier = $this->fixture->ticketIds['private/bert'];
		$vorgangDort = $this->fixture->ticketIds['b:internal/bert'];

		$this->lifecycle->removeFromProject(LeakMatrixFixture::BERT, $this->fixture->projectId);

		// Hier weg …
		$this->assertSame(0, $this->zeilenMitId('pwerk_tickets', $privatHier), 'Berts privater Vorgang hier muss weg sein.');

		// … dort unangetastet.
		$this->assertSame(1, $this->zeilenMitId('pwerk_tickets', $vorgangDort), 'Berts Vorgang im anderen Projekt bleibt.');

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_members')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(LeakMatrixFixture::BERT)))
			->andWhere($qb->expr()->eq('board_id', $qb->createNamedParameter($this->fixture->otherBoardId)));
		$this->assertSame(1, (int)$qb->executeQuery()->fetchOne(), 'Berts Mitgliedschaft im anderen Projekt bleibt.');

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_members')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(LeakMatrixFixture::BERT)))
			->andWhere($qb->expr()->eq('board_id', $qb->createNamedParameter($this->fixture->boardId)));
		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne(), 'Hier ist Bert kein Mitglied mehr.');
	}

	protected function tearDown(): void {
		Server::get(IAppConfig::class)->deleteKey('projektwerk', MemberLifecycleService::KEY_PENDING);
		parent::tearDown();
	}

	public function testTheProjectGoesToTheLongestServingInternalManager(): void {
		$this->setzeMitglied(LeakMatrixFixture::BERT, ['is_manager' => 1]);
		$this->setzeBoard(['created_by' => LeakMatrixFixture::ANNA]);

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$this->assertSame(LeakMatrixFixture::BERT, $this->eigentuemer('pwerk_projects', 'id'));
		$this->assertSame(LeakMatrixFixture::BERT, $this->eigentuemer('pwerk_boards', 'project_id'));
		$this->assertNull($this->boardSpalte('created_by'), 'Das Ersteller-Recht geht nicht über.');
	}

	public function testTheProjectLogRecordsTheRemovalAndTheHandover(): void {
		$this->setzeMitglied(LeakMatrixFixture::BERT, ['is_manager' => 1]);

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$this->assertSame([
			[TicketLog::ACTOR_SYSTEM, null, ProjectLog::MEMBER_REMOVED, LeakMatrixFixture::ANNA, ProjectLog::REASON_ACCOUNT_DELETED],
			[TicketLog::ACTOR_SYSTEM, null, ProjectLog::OWNER_CHANGED, LeakMatrixFixture::ANNA, LeakMatrixFixture::BERT],
		], $this->protokoll());
	}

	public function testAPersonStillWaitingForCleanupDoesNotInheritTheProject(): void {
		$this->setzeMitglied(LeakMatrixFixture::BERT, ['is_manager' => 1]);
		Server::get(IAppConfig::class)->setValueArray('projektwerk', MemberLifecycleService::KEY_PENDING, [LeakMatrixFixture::BERT], true);

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$this->assertSame('', $this->eigentuemer('pwerk_projects', 'id'));
	}

	public function testABoardWithItsOwnOwnerFollowsItsProject(): void {
		$this->setzeMitglied(LeakMatrixFixture::BERT, ['is_manager' => 1]);
		$qb = $this->db->getQueryBuilder();
		$qb->update('pwerk_projects')->set('owner_user_id', $qb->createNamedParameter(LeakMatrixFixture::BERT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($this->fixture->projectId)));
		$qb->executeStatement();

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$this->assertSame(LeakMatrixFixture::BERT, $this->eigentuemer('pwerk_boards', 'project_id'));
	}

	public function testWithoutAnotherInternalManagerTheProjectStaysWithoutOwnerUntilAnAdminSetsOne(): void {
		$this->lifecycle->forget(LeakMatrixFixture::ANNA);
		$this->assertSame('', $this->eigentuemer('pwerk_projects', 'id'));

		$users = $this->createStub(IUserManager::class);
		$users->method('userExists')->willReturn(true);
		$tester = new CommandTester(new ProjectSetManager($this->db, $users, $this->lifecycle, Server::get(ProjectLogService::class)));
		$this->assertSame(1, $tester->execute(['projectId' => (string)$this->fixture->projectId, 'userId' => LeakMatrixFixture::CARLA]), 'Nur die Dienstleisterseite.');
		$this->assertSame(1, $tester->execute(['projectId' => 'abc', 'userId' => LeakMatrixFixture::BERT]));
		$this->assertSame(0, $tester->execute(['projectId' => (string)$this->fixture->projectId, 'userId' => LeakMatrixFixture::BERT]));

		$this->assertSame(LeakMatrixFixture::BERT, $this->eigentuemer('pwerk_projects', 'id'));
		$this->assertSame(LeakMatrixFixture::BERT, $this->eigentuemer('pwerk_boards', 'project_id'));

		$this->assertSame([
			[TicketLog::ACTOR_SYSTEM, null, ProjectLog::MEMBER_REMOVED, LeakMatrixFixture::ANNA, ProjectLog::REASON_ACCOUNT_DELETED],
			[TicketLog::ACTOR_SYSTEM, null, ProjectLog::OWNER_CHANGED, LeakMatrixFixture::ANNA, null],
			[TicketLog::ACTOR_SYSTEM, ProjectLog::VIA_CONSOLE, ProjectLog::MANAGER_GRANTED, LeakMatrixFixture::BERT, null],
			[TicketLog::ACTOR_SYSTEM, ProjectLog::VIA_CONSOLE, ProjectLog::OWNER_CHANGED, null, LeakMatrixFixture::BERT],
		], $this->protokoll(), 'Die abgelehnten Aufrufe schreiben nichts.');

		$this->assertSame(0, $tester->execute(['projectId' => (string)$this->fixture->projectId, 'userId' => LeakMatrixFixture::BERT]));
		$this->assertCount(4, $this->protokoll(), 'Ein zweiter Aufruf ändert nichts und schreibt nichts.');
	}

	public function testForgettingAnAccountDeletesItsMcpKeysAndLeavesOthersAlone(): void {
		$keys = Server::get(McpKeyStore::class);
		$keys->create(LeakMatrixFixture::ANNA, 'Claude', false);
		$keys->create(LeakMatrixFixture::BERT, 'Claude', false);

		$this->lifecycle->forget(LeakMatrixFixture::ANNA);

		$this->assertSame([], $keys->keysOf(LeakMatrixFixture::ANNA));
		$this->assertCount(1, $keys->keysOf(LeakMatrixFixture::BERT));
	}

	public function testAFailedCleanupIsRememberedAndANewAccountWithThatIdStartsClean(): void {
		$kaputt = $this->createStub(IDBConnection::class);
		$kaputt->method('getQueryBuilder')->willThrowException(new \RuntimeException('DB weg'));
		(new MemberLifecycleService($kaputt, new NullLogger(), Server::get(TicketLogService::class), Server::get(IAppConfig::class), Server::get(ProjectLogService::class), Server::get(McpKeyStore::class)))
			->forget(LeakMatrixFixture::ANNA);
		$this->assertSame([LeakMatrixFixture::ANNA], $this->lifecycle->pending());
		$this->assertSame([], $this->protokoll(), 'Ohne Aufräumen kein Protokolleintrag.');

		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn(LeakMatrixFixture::ANNA);
		Server::get(UserCreatedListener::class)->handle(new UserCreatedEvent($user, 'geheim'));

		$this->assertSame([], $this->lifecycle->pending());
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'anzahl'))
			->from('pwerk_members')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter(LeakMatrixFixture::ANNA)));
		$this->assertSame(0, (int)$qb->executeQuery()->fetchOne(), 'Das neue Konto erbt keine Mitgliedschaft.');
	}

	/** @param array<string, int|string> $werte */
	private function setzeMitglied(string $userId, array $werte): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('pwerk_members')->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('project_id', $qb->createNamedParameter($this->fixture->projectId)));
		foreach ($werte as $spalte => $wert) {
			$qb->set($spalte, $qb->createNamedParameter($wert));
		}
		$qb->executeStatement();
	}

	/** @param array<string, string> $werte */
	private function setzeBoard(array $werte): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('pwerk_boards')->where($qb->expr()->eq('id', $qb->createNamedParameter($this->fixture->boardId)));
		foreach ($werte as $spalte => $wert) {
			$qb->set($spalte, $qb->createNamedParameter($wert));
		}
		$qb->executeStatement();
	}

	private function eigentuemer(string $tabelle, string $spalte): string {
		$qb = $this->db->getQueryBuilder();
		$qb->select('owner_user_id')->from($tabelle)
			->where($qb->expr()->eq($spalte, $qb->createNamedParameter($this->fixture->projectId)))
			->setMaxResults(1);

		return (string)$qb->executeQuery()->fetchOne();
	}

	/** @return list<array{0: string, 1: ?string, 2: string, 3: ?string, 4: ?string}> */
	private function protokoll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('actor_user_id', 'via', 'action', 'target_user_id', 'new_value')->from('pwerk_project_log')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($this->fixture->projectId)))
			->orderBy('id', 'ASC');

		return array_map(static fn (array $z): array => [$z['actor_user_id'], $z['via'], $z['action'], $z['target_user_id'], $z['new_value']], $qb->executeQuery()->fetchAll());
	}

	private function boardSpalte(string $spalte): ?string {
		$qb = $this->db->getQueryBuilder();
		$qb->select($spalte)->from('pwerk_boards')->where($qb->expr()->eq('id', $qb->createNamedParameter($this->fixture->boardId)));
		$wert = $qb->executeQuery()->fetchOne();

		return $wert === null || $wert === false ? null : (string)$wert;
	}
}
