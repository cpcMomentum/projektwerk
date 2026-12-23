<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Integration;

use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\BackgroundJob\IdemCleanupJob;
use OCA\Projektwerk\Db\AttachmentMapper;
use OCA\Projektwerk\Db\BlockMapper;
use OCA\Projektwerk\Db\CommentMapper;
use OCA\Projektwerk\Db\MailOutbox;
use OCA\Projektwerk\Db\MailOutboxMapper;
use OCA\Projektwerk\Db\ReportMapper;
use OCA\Projektwerk\Notification\Notifier;
use OCA\Projektwerk\Service\ActivityService;
use OCA\Projektwerk\Service\BlockService;
use OCA\Projektwerk\Service\CommentService;
use OCA\Projektwerk\Service\ContentFilter;
use OCA\Projektwerk\Service\MemberLifecycleService;
use OCA\Projektwerk\Service\NotManagerException;
use OCA\Projektwerk\Service\ReportClosedException;
use OCA\Projektwerk\Service\ReportService;
use OCA\Projektwerk\Service\StepService;
use OCA\Projektwerk\Service\TicketReadModel;
use OCA\Projektwerk\Service\TicketService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\IManager;
use OCP\Server;

/** Melden, Blockieren und Wortsperre gegen die echte Datenbank. */
class ModerationTest extends IntegrationTestCase {

	private const ANNA = LeakMatrixFixture::ANNA;
	private const BERT = LeakMatrixFixture::BERT;
	private const CARLA = LeakMatrixFixture::CARLA;
	private const DIRK = LeakMatrixFixture::DIRK;

	private LeakMatrixFixture $fixture;
	private ReportService $reports;
	private BlockService $blocks;
	private CommentService $comments;
	private TicketReadModel $model;

	protected function setUp(): void {
		parent::setUp();
		$this->fixture = new LeakMatrixFixture();
		$this->reports = Server::get(ReportService::class);
		$this->blocks = Server::get(BlockService::class);
		$this->comments = Server::get(CommentService::class);
		$this->model = Server::get(TicketReadModel::class);
	}

	protected function tearDown(): void {
		parent::tearDown();
		// Der Config-Cache überlebt den Rollback.
		if (class_exists('OC')) {
			Server::get(IAppConfig::class)->deleteKey(Application::APP_ID, ContentFilter::KEY);
		}
	}

	private function as(string $uid): ViewerContext {
		return $this->fixture->contextFor($uid);
	}

	/** @return array{int, int} Vorgang und Berts neuer Kommentar daran */
	private function commentByBert(string $text = 'Von Bert'): array {
		$ticketId = $this->fixture->ticketIds['public/anna'];

		return [$ticketId, (int)$this->comments->create($this->as(self::BERT), $ticketId, $text)->getId()];
	}

	/** @return string[] */
	private function bodies(string $uid, int $ticketId): array {
		return array_map(static fn ($c): string => (string)$c->getBody(), $this->model->show($this->as($uid), $ticketId)['comments']);
	}

	public function testBlockingHidesCommentsOnlyForTheBlockerAndCanBeUndone(): void {
		[$ticketId] = $this->commentByBert();
		$this->blocks->block(self::CARLA, self::BERT);

		$seen = $this->model->show($this->as(self::CARLA), $ticketId);
		$this->assertSame(['Kommentar zu public/anna'], $this->bodies(self::CARLA, $ticketId));
		$this->assertSame(['comments' => 1, 'attachments' => 0], $seen['hidden']);
		$this->assertContains('Von Bert', $this->bodies(self::DIRK, $ticketId));
		$this->assertContains('Von Bert', $this->bodies(self::BERT, $ticketId));

		$this->blocks->unblock(self::CARLA, self::BERT);
		$this->assertContains('Von Bert', $this->bodies(self::CARLA, $ticketId));
	}

	public function testTicketsOfABlockedPersonStayOnTheBoard(): void {
		$this->blocks->block(self::CARLA, self::BERT);

		$titles = array_map(static fn ($t): string => (string)$t->getTitle(), $this->model->index($this->as(self::CARLA))['tickets']);
		$this->assertContains('public/bert', $titles);
	}

	public function testBlockingAlsoCoversTheActivityList(): void {
		$this->commentByBert();
		$this->blocks->block(self::CARLA, self::BERT);
		$texts = array_column(Server::get(ActivityService::class)->since(self::CARLA, new \DateTime('-1 hour'), kind: ActivityService::KIND_COMMENTS), 'text');

		$this->assertNotContains('Von Bert', $texts);
	}

	public function testABlockedPersonsMentionDoesNotNotifyButAnAssignmentDoes(): void {
		$ticketId = $this->fixture->ticketIds['public/anna'];
		$outbox = Server::get(MailOutboxMapper::class);
		$since = new \DateTime('-1 hour');
		$this->blocks->block(self::CARLA, self::BERT);

		$this->comments->create($this->as(self::BERT), $ticketId, 'Hallo @lm-carla und @lm-dirk');
		Server::get(StepService::class)->create($this->as(self::BERT), $ticketId, 'Bitte prüfen', self::CARLA);

		$this->assertFalse($outbox->existsSince(self::CARLA, $ticketId, MailOutbox::EVENT_COMMENT_MENTION, $since));
		$this->assertFalse($outbox->existsSince(self::CARLA, $ticketId, MailOutbox::EVENT_COMMENT_ADDED, $since));
		$this->assertTrue($outbox->existsSince(self::DIRK, $ticketId, MailOutbox::EVENT_COMMENT_MENTION, $since));
		$this->assertTrue($outbox->existsSince(self::CARLA, $ticketId, MailOutbox::EVENT_STEP_ASSIGNED, $since));
	}

	public function testOnlyPeopleFromASharedProjectCanBeBlocked(): void {
		foreach ([LeakMatrixFixture::ERNA, LeakMatrixFixture::FREMD, ''] as $uid) {
			try {
				$this->blocks->block(self::CARLA, $uid);
				$this->fail('blockiert: ' . $uid);
			} catch (DoesNotExistException) {
				$this->assertSame([], $this->blocks->list(self::CARLA));
			}
		}
		$this->expectException(\InvalidArgumentException::class);
		$this->blocks->block(self::CARLA, self::CARLA);
	}

	public function testAReportedCommentIsHiddenForTheReporterUntilItIsDismissed(): void {
		[$ticketId, $commentId] = $this->commentByBert();
		$report = $this->reports->create($this->as(self::CARLA), 'comment', $ticketId, $commentId, null, 'harassment', ' unhöflich ');

		$this->assertSame('managers', $report->getAudience());
		$this->assertSame('unhöflich', $report->getNote());
		$this->assertNotContains('Von Bert', $this->bodies(self::CARLA, $ticketId));
		$this->assertContains('Von Bert', $this->bodies(self::DIRK, $ticketId));

		$row = $this->reports->listForManager($this->as(self::ANNA))[0];
		$this->assertSame(['Von Bert', self::BERT, self::CARLA, 'open'], [$row['content'], $row['person']['userId'], $row['reporter']['userId'], $row['state']]);

		$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'dismiss');
		$this->assertContains('Von Bert', $this->bodies(self::CARLA, $ticketId));
	}

	public function testManagementRemovesAReportedCommentForEveryoneOnce(): void {
		[$ticketId, $commentId] = $this->commentByBert();
		$report = $this->reports->create($this->as(self::CARLA), 'comment', $ticketId, $commentId, null, 'hate', null);
		$done = $this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'remove');

		$this->assertSame(['removed', self::ANNA, null], [$done['state'], $done['handledBy']['userId'], $done['content']]);
		$this->assertNotContains('Von Bert', $this->bodies(self::BERT, $ticketId));
		$this->expectException(ReportClosedException::class);
		$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'dismiss');
	}

	public function testRemovingAReportedAttachmentUnlinksIt(): void {
		$ticketId = $this->fixture->ticketIds['public/bert'];
		$attachments = Server::get(AttachmentMapper::class);
		$id = (int)$attachments->findForTickets([$ticketId])[0]->getId();
		$report = $this->reports->create($this->as(self::DIRK), 'attachment', $ticketId, $id, null, 'sexual', null);
		$this->assertSame(['comments' => 0, 'attachments' => 1], $this->model->show($this->as(self::DIRK), $ticketId)['hidden']);

		$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'remove');
		$this->assertSame([], $attachments->findForTickets([$ticketId]));
	}

	public function testARemovedTicketCannotBeRestoredByItsAuthor(): void {
		$ticketId = $this->fixture->ticketIds['public/carla'];
		$report = $this->reports->create($this->as(self::DIRK), 'ticket', $ticketId, null, null, 'illegal', null);
		$this->model->show($this->as(self::DIRK), $ticketId);
		$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'remove');

		foreach ([self::ANNA, self::CARLA, self::DIRK] as $uid) {
			try {
				$this->model->show($this->as($uid), $ticketId);
				$this->fail($uid . ' sieht den entfernten Vorgang');
			} catch (DoesNotExistException) {
			}
		}
		$this->expectException(DoesNotExistException::class);
		Server::get(TicketService::class)->restore($this->as(self::CARLA), $ticketId);
	}

	public function testAPersonCanBeReportedButNotRemovedThroughTheReport(): void {
		$report = $this->reports->create($this->as(self::CARLA), 'user', null, null, self::BERT, 'harassment', null);
		$row = $this->reports->listForManager($this->as(self::ANNA))[0];
		$this->assertSame([null, null, self::BERT], [$row['ticket'], $row['content'], $row['person']['userId']]);
		try {
			$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'remove');
			$this->fail('Personen entfernt die Mitgliederverwaltung.');
		} catch (\InvalidArgumentException) {
		}
		$this->assertSame('done', $this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'done')['state']);
	}

	/** Anna ist die einzige Verwaltung; über sich selbst entscheidet sie nicht. */
	public function testAReportAboutTheOnlyManagerGoesToTheAdministration(): void {
		$report = $this->reports->create($this->as(self::CARLA), 'user', null, null, self::ANNA, 'harassment', null);

		$this->assertSame('admins', $report->getAudience());
		$this->assertSame([], $this->reports->listForManager($this->as(self::ANNA)));
	}

	public function testTheAdministrationRemovesWhatNoManagerSeesWithoutReadingIt(): void {
		$ticketId = $this->fixture->ticketIds['internal/carla'];
		$commentId = (int)Server::get(CommentMapper::class)->findForTickets([$ticketId])[0]->getId();
		$report = $this->reports->create($this->as(self::DIRK), 'comment', $ticketId, $commentId, null, 'illegal', null);
		$rows = array_values(array_filter($this->reports->listForAdmin('admin'), static fn (array $r): bool => $r['id'] === (int)$report->getId()));
		$this->assertSame([null, null, self::CARLA], [$rows[0]['content'], $rows[0]['ticket'], $rows[0]['person']['userId']]);

		$done = $this->reports->resolveAsAdmin('admin', (int)$report->getId(), 'remove');
		$this->assertSame([null, null], [$done['content'], $done['ticket']]);
		$this->assertStringNotContainsString('internal/carla', (string)json_encode([$rows, $done]));
		$this->assertSame([], $this->bodies(self::CARLA, $ticketId));
	}

	public function testTheAdministrationDoesNotReachReportsForManagement(): void {
		[$ticketId, $commentId] = $this->commentByBert();
		$report = $this->reports->create($this->as(self::CARLA), 'comment', $ticketId, $commentId, null, 'spam', null);

		$this->expectException(DoesNotExistException::class);
		$this->reports->resolveAsAdmin('admin', (int)$report->getId(), 'remove');
	}

	public function testWhatCannotBeReported(): void {
		[$ticketId, $commentId] = $this->commentByBert();
		$cases = [
			'eigener Inhalt' => [self::BERT, 'comment', $ticketId, $commentId, null, 'spam', null, \InvalidArgumentException::class],
			'unbekannter Grund' => [self::CARLA, 'comment', $ticketId, $commentId, null, 'x', null, \InvalidArgumentException::class],
			'unbekannte Art' => [self::CARLA, 'board', $ticketId, 1, null, 'spam', null, \InvalidArgumentException::class],
			'zu lange Anmerkung' => [self::CARLA, 'comment', $ticketId, $commentId, null, 'spam', str_repeat('ä', 1001), \InvalidArgumentException::class],
			'verborgener Vorgang' => [self::CARLA, 'ticket', $this->fixture->ticketIds['internal/anna'], null, null, 'spam', null, DoesNotExistException::class],
			'Kommentar eines anderen Vorgangs' => [self::CARLA, 'comment', $this->fixture->ticketIds['public/bert'], $commentId, null, 'spam', null, DoesNotExistException::class],
			'fremde Person' => [self::CARLA, 'user', null, null, LeakMatrixFixture::FREMD, 'spam', null, DoesNotExistException::class],
			'ich selbst' => [self::CARLA, 'user', null, null, self::CARLA, 'spam', null, \InvalidArgumentException::class],
		];
		foreach ($cases as $name => [$uid, $type, $ticket, $target, $person, $reason, $note, $expected]) {
			try {
				$this->reports->create($this->as($uid), $type, $ticket, $target, $person, $reason, $note);
				$this->fail($name . ' wurde angenommen');
			} catch (\InvalidArgumentException|DoesNotExistException $e) {
				$this->assertInstanceOf($expected, $e, $name);
			}
		}
		$this->assertSame([], $this->reports->listForManager($this->as(self::ANNA)));
	}

	public function testOnlyManagementReadsReports(): void {
		$this->expectException(NotManagerException::class);
		$this->reports->listForManager($this->as(self::BERT));
	}

	public function testTheBellNamesNothingAndDisappearsWhenHandled(): void {
		$report = $this->reports->create($this->as(self::CARLA), 'ticket', $this->fixture->ticketIds['public/bert'], null, null, 'spam', null);
		$bell = Server::get(IManager::class)->createNotification();
		$bell->setApp(Application::APP_ID)->setUser(self::ANNA)->setDateTime(new \DateTime())
			->setObject(Notifier::OBJECT_REPORT, (string)$report->getId())
			->setSubject(Notifier::SUBJECT_REPORT, ['boardId' => $this->fixture->boardId]);
		$notifier = Server::get(Notifier::class);

		$shown = $notifier->prepare($bell, 'de');
		$this->assertStringNotContainsString('public/bert', $shown->getParsedSubject());
		$this->assertStringEndsWith('#/boards/' . $this->fixture->boardId . '/settings?bereich=meldungen', $shown->getLink());

		$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'dismiss');
		$this->expectException(AlreadyProcessedException::class);
		$notifier->prepare($bell, 'de');
	}

	public function testDeletingAnAccountClearsBlocksAndNames(): void {
		[$ticketId, $commentId] = $this->commentByBert();
		$this->blocks->block(self::CARLA, self::BERT);
		$this->blocks->block(self::BERT, self::DIRK);
		$aboutContent = $this->reports->create($this->as(self::CARLA), 'comment', $ticketId, $commentId, null, 'spam', null);
		$aboutPerson = $this->reports->create($this->as(self::CARLA), 'user', null, null, self::BERT, 'spam', null);

		Server::get(MemberLifecycleService::class)->forget(self::BERT);

		$this->assertSame([], $this->blocks->list(self::CARLA));
		$this->assertSame([], Server::get(BlockMapper::class)->findForUser(self::BERT));
		$left = $this->reports->listForManager($this->as(self::ANNA));
		$this->assertSame([(int)$aboutContent->getId()], array_column($left, 'id'), 'Die Meldung über die Person selbst geht mit: ' . $aboutPerson->getId());
		$this->assertNull($left[0]['person']);
	}

	public function testHandledReportsExpireButOpenOnesStay(): void {
		$mapper = Server::get(ReportMapper::class);
		$old = $this->reports->create($this->as(self::CARLA), 'ticket', $this->fixture->ticketIds['public/bert'], null, null, 'spam', null);
		$open = $this->reports->create($this->as(self::CARLA), 'user', null, null, self::BERT, 'spam', null);
		$old->setState('dismissed');
		$old->setHandledAt(new \DateTime('-181 days'));
		$mapper->update($old);

		$this->cleanUp();

		$this->assertSame([(int)$open->getId()], array_column($this->reports->listForManager($this->as(self::ANNA)), 'id'));
	}

	public function testBlockedWordsAreRefusedAsWholeWords(): void {
		$filter = Server::get(ContentFilter::class);
		$this->assertSame(['Mistkerl', 'Übel'], $filter->save([' mistkerl ', 'Mistkerl', '', 'Übel']));
		$ticketId = $this->fixture->ticketIds['public/anna'];
		$this->comments->create($this->as(self::BERT), $ticketId, 'Mistkerle und Verübeln bleiben erlaubt.');

		$writes = [
			'Kommentar' => fn () => $this->comments->create($this->as(self::BERT), $ticketId, 'Du MISTKERL!'),
			'Umlaut' => fn () => $this->comments->create($this->as(self::BERT), $ticketId, 'Das ist übel.'),
			'Schritt' => fn () => Server::get(StepService::class)->create($this->as(self::BERT), $ticketId, 'Mistkerl anrufen'),
			'Vorgang' => fn () => Server::get(TicketService::class)->create($this->as(self::BERT), 'Mistkerl', null, 'public', $this->fixture->columnIds[LeakMatrixFixture::COLUMN_A]),
			'Beschreibung' => fn () => Server::get(TicketService::class)->create($this->as(self::BERT), 'Titel', 'ein Mistkerl', 'public', $this->fixture->columnIds[LeakMatrixFixture::COLUMN_A]),
			'Dateiname' => fn () => Server::get(\OCA\Projektwerk\Service\AttachmentService::class)->create($this->as(self::BERT), $ticketId, 'mistkerl.pdf', 'x'),
		];
		foreach ($writes as $name => $write) {
			try {
				$write();
				$this->fail($name . ' wurde angenommen');
			} catch (\InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
	}

	private function cleanUp(): void {
		$job = Server::get(IdemCleanupJob::class);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);
	}

	/** @return list<int> */
	private function adminIds(): array {
		return array_column($this->reports->listForAdmin('admin'), 'id');
	}

	private function promote(string $uid): void {
		$db = Server::get(\OCP\IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->update('pwerk_members')->set('is_manager', $qb->createNamedParameter(1))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('project_id', $qb->createNamedParameter($this->as($uid)->projectId)));
		$qb->executeStatement();
	}

	public function testAReportMovesToTheAdministrationWhenManagementLosesSightOfTheTicket(): void {
		$ticketId = $this->fixture->ticketIds['public/carla'];
		$report = $this->reports->create($this->as(self::DIRK), 'ticket', $ticketId, null, null, 'illegal', 'geheim');
		$tickets = Server::get(TicketService::class);
		$ticket = Server::get(\OCA\Projektwerk\Db\TicketMapper::class)->findVisible($this->as(self::CARLA), $ticketId);
		$attachments = Server::get(AttachmentMapper::class);
		foreach ($attachments->findForTickets([$ticketId]) as $attachment) {
			$attachments->delete($attachment);
		}
		$tickets->changeVisibility($this->as(self::CARLA), $ticketId, (int)$ticket->getVersion(), 'internal');

		$this->assertSame([], $this->reports->listForManager($this->as(self::ANNA)));
		$this->assertContains((int)$report->getId(), $this->adminIds());
		$again = $this->reports->create($this->as(self::DIRK), 'ticket', $ticketId, null, null, 'illegal', null);
		$this->assertSame([(int)$report->getId(), 'admins'], [(int)$again->getId(), $again->getAudience()]);
		$this->assertSame('removed', $this->reports->resolveAsAdmin('admin', (int)$report->getId(), 'remove')['state']);
	}

	public function testDeletingATicketDoesNotEscapeItsReport(): void {
		$ticketId = $this->fixture->ticketIds['public/carla'];
		$report = $this->reports->create($this->as(self::DIRK), 'ticket', $ticketId, null, null, 'illegal', null);
		$tickets = Server::get(TicketService::class);
		$ticket = Server::get(\OCA\Projektwerk\Db\TicketMapper::class)->findVisible($this->as(self::CARLA), $ticketId);
		$tickets->delete($this->as(self::CARLA), $ticketId, (int)$ticket->getVersion());

		$this->assertSame('removed', $this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'remove')['state']);
		$this->expectException(DoesNotExistException::class);
		$tickets->restore($this->as(self::CARLA), $ticketId);
	}

	public function testARemovedTicketStaysRemovedAfterTheReportExpired(): void {
		$ticketId = $this->fixture->ticketIds['public/carla'];
		$report = $this->reports->create($this->as(self::DIRK), 'ticket', $ticketId, null, null, 'illegal', null);
		$this->reports->resolveAsManager($this->as(self::ANNA), (int)$report->getId(), 'remove');
		$db = Server::get(\OCP\IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->update('pwerk_reports')->set('handled_at', $qb->createNamedParameter('2020-01-01 00:00:00'))
			->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$report->getId())));
		$qb->executeStatement();
		$this->cleanUp();

		$this->assertSame([], $this->reports->listForManager($this->as(self::ANNA)));
		$this->expectException(DoesNotExistException::class);
		Server::get(TicketService::class)->restore($this->as(self::CARLA), $ticketId);
	}

	/** Sonst löschte eine Verwaltung fremde Inhalte allein, die sie direkt nicht löschen darf. */
	public function testNobodyDecidesOnTheirOwnReport(): void {
		$ticketId = $this->fixture->ticketIds['public/carla'];
		$alone = $this->reports->create($this->as(self::ANNA), 'ticket', $ticketId, null, null, 'spam', null);
		$this->assertSame('admins', $alone->getAudience());

		$this->promote(self::BERT);
		$report = $this->reports->create($this->as(self::BERT), 'ticket', $ticketId, null, null, 'spam', null);
		$this->assertSame('managers', $report->getAudience());
		$this->assertSame([], $this->reports->listForManager($this->as(self::BERT)));
		$this->assertSame([(int)$report->getId()], array_column($this->reports->listForManager($this->as(self::ANNA)), 'id'));
		$this->expectException(DoesNotExistException::class);
		$this->reports->resolveAsManager($this->as(self::BERT), (int)$report->getId(), 'remove');
	}

	public function testTheSoleAdministratorCannotRemoveOnTheirOwnReport(): void {
		$report = $this->reports->create($this->as(self::ANNA), 'ticket', $this->fixture->ticketIds['public/carla'], null, null, 'spam', null);
		$mapper = Server::get(ReportMapper::class);
		$report->setReporterUserId('admin');
		$mapper->update($report);
		$this->assertContains((int)$report->getId(), $this->adminIds(), 'Es gibt nur diese eine Administration');
		try {
			$this->reports->resolveAsAdmin('admin', (int)$report->getId(), 'remove');
			$this->fail('entfernt');
		} catch (\InvalidArgumentException) {
		}
		$this->assertSame('dismissed', $this->reports->resolveAsAdmin('admin', (int)$report->getId(), 'dismiss')['state']);
	}

	public function testTwoPeopleHandlingAtOnceDecideOnlyOnce(): void {
		$report = $this->reports->create($this->as(self::CARLA), 'user', null, null, self::BERT, 'spam', null);
		$mapper = Server::get(ReportMapper::class);
		$this->assertTrue($mapper->close((int)$report->getId(), 'dismissed', self::ANNA, new \DateTime()));
		$this->assertFalse($mapper->close((int)$report->getId(), 'done', 'admin', new \DateTime()));
		$this->assertSame('dismissed', $mapper->findOneForManagers($this->as(self::ANNA), (int)$report->getId())->getState());
	}

	public function testTheAdministrationCanRemoveAfterTheReporterIsGone(): void {
		$ticketId = $this->fixture->ticketIds['internal/carla'];
		$commentId = (int)Server::get(CommentMapper::class)->findForTickets([$ticketId])[0]->getId();
		$report = $this->reports->create($this->as(self::DIRK), 'comment', $ticketId, $commentId, null, 'illegal', 'privat');
		Server::get(MemberLifecycleService::class)->forget(self::DIRK);

		$done = $this->reports->resolveAsAdmin('admin', (int)$report->getId(), 'remove');
		$this->assertSame(['removed', null, null], [$done['state'], $done['reporter'], $done['note']]);
		$this->assertSame([], Server::get(CommentMapper::class)->findForTickets([$ticketId]));
	}

	public function testAReportedCommentAlsoLeavesTheActivityList(): void {
		[$ticketId, $commentId] = $this->commentByBert();
		$this->reports->create($this->as(self::CARLA), 'comment', $ticketId, $commentId, null, 'spam', null);
		$texts = array_column(Server::get(ActivityService::class)->since(self::CARLA, new \DateTime('-1 hour'), kind: ActivityService::KIND_COMMENTS), 'text');

		$this->assertNotContains('Von Bert', $texts);
	}

	public function testTheOldestOpenReportComesFirst(): void {
		$ids = [];
		foreach ([self::BERT, self::DIRK] as $uid) {
			$ids[] = (int)$this->reports->create($this->as(self::CARLA), 'user', null, null, $uid, 'spam', null)->getId();
		}
		$this->assertSame($ids, array_column($this->reports->listForManager($this->as(self::ANNA)), 'id'));
	}

	public function testTheWordFilterIsNotFooledByInvisibleCharacters(): void {
		$filter = Server::get(ContentFilter::class);
		$filter->assertAllowed("ohne Liste \xff");
		$filter->save(['Mistkerl']);
		foreach (["Mist\u{200B}kerl" => 'blocked_word', "Mist\u{00AD}kerl" => 'blocked_word', "Mistkerl \xff" => null] as $text => $code) {
			try {
				$filter->assertAllowed($text);
				$this->fail('angenommen');
			} catch (\InvalidArgumentException $e) {
				$this->assertSame($code, \OCA\Projektwerk\Service\BlockedWordException::answer($e)['code'] ?? null);
			}
		}
	}
}
