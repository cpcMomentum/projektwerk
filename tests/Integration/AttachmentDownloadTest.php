<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Integration;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\TicketScope;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\Controller\AttachmentController;
use OCA\Projektwerk\Db\Attachment;
use OCA\Projektwerk\Db\AttachmentMapper;
use OCA\Projektwerk\Db\Board;
use OCA\Projektwerk\Db\BoardMapper;
use OCA\Projektwerk\Db\Column;
use OCA\Projektwerk\Db\ColumnMapper;
use OCA\Projektwerk\Db\Member;
use OCA\Projektwerk\Db\MemberMapper;
use OCA\Projektwerk\Db\Ticket;
use OCA\Projektwerk\Db\TicketMapper;
use OCA\Projektwerk\Service\AttachmentService;
use OCA\Projektwerk\Service\IdempotencyService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Server;
use OCP\Share\IManager;
use OCP\Share\IShare;

/**
 * Der Download für die mobile App — gegen echte Dateien und echte Freigaben.
 *
 * Zwei Sperren, beide müssen halten: die Sichtbarkeit des Vorgangs (Datenbank)
 * und der Dateizugriff der Person (Nextcloud). Der Test trennt sie: Der interne
 * Ordner ist der Kundin ausdrücklich freigegeben, und sie bekommt die Datei
 * trotzdem nicht, weil der Vorgang für sie verborgen ist. Umgekehrt bekommt eine
 * Person ohne Freigabe auch den kundensichtbaren Anhang nicht.
 */
class AttachmentDownloadTest extends IntegrationTestCase {

	private string $owner;
	private string $customer;
	private string $stranger;

	private Folder $home;
	private int $boardId;
	private int $publicAttachmentId;
	private int $internalAttachmentId;

	protected function setUp(): void {
		parent::setUp();

		Server::get(\OCP\IUserSession::class)->setUser(null);
		$suffix = bin2hex(random_bytes(4));
		$this->owner = 'pwdl-o-' . $suffix;
		$this->customer = 'pwdl-k-' . $suffix;
		$this->stranger = 'pwdl-s-' . $suffix;
		$users = Server::get(IUserManager::class);
		foreach ([$this->owner, $this->customer, $this->stranger] as $uid) {
			$users->createUser($uid, 'Pw-' . bin2hex(random_bytes(8)) . '!aA1');
		}

		$this->home = Server::get(IRootFolder::class)->getUserFolder($this->owner);
		$publicFolder = $this->home->newFolder('Austausch');
		$internalFolder = $this->home->newFolder('Intern');
		$publicFile = $publicFolder->newFile('Angebot "final" ä.pdf', 'PUBLIC-BYTES');
		$internalFile = $internalFolder->newFile('Kalkulation.xlsx', 'INTERNAL-BYTES');

		$this->share($publicFolder, $this->customer);
		// Bewusst auch der interne Ordner: Die Kundin darf die Datei dateiseitig lesen und bekommt sie über den Vorgang trotzdem nicht.
		$this->share($internalFolder, $this->customer);

		$board = new Board();
		$board->setTitle('Download');
		$board->setOwnerUserId($this->owner);
		$board->setOrgInternal('cpc');
		$board->setCustomer('Kunde');
		$board->setFolderPublicId($publicFolder->getId());
		$board->setFolderInternalId($internalFolder->getId());
		$board->setCreatedAt(new \DateTime());
		$board->setUpdatedAt(new \DateTime());
		$projectId = $this->projektFuerBoard($board);
		$this->boardId = (int)Server::get(BoardMapper::class)->insert($board)->getId();

		foreach ([[$this->owner, ViewerContext::ROLE_INTERNAL, 1], [$this->customer, ViewerContext::ROLE_EXTERNAL, 0], [$this->stranger, ViewerContext::ROLE_EXTERNAL, 0]] as [$uid, $role, $manager]) {
			$member = new Member();
			$member->setBoardId($this->boardId);
			$member->setProjectId($projectId);
			$member->setUserId($uid);
			$member->setRole($role);
			$member->setIsManager($manager);
			$member->setAddedBy($this->owner);
			$member->setAddedAt(new \DateTime());
			Server::get(MemberMapper::class)->insert($member);
		}

		$column = new Column();
		$column->setBoardId($this->boardId);
		$column->setTitle('Offen');
		$column->setPosition(0);
		$columnId = (int)Server::get(ColumnMapper::class)->insert($column)->getId();

		$this->publicAttachmentId = $this->attachmentFor($projectId, $columnId, 1, TicketScope::VISIBILITY_PUBLIC, $publicFile->getId(), 'Angebot "final" ä.pdf', Attachment::LOCATION_PUBLIC);
		$this->internalAttachmentId = $this->attachmentFor($projectId, $columnId, 2, TicketScope::VISIBILITY_INTERNAL, $internalFile->getId(), 'Kalkulation.xlsx', Attachment::LOCATION_INTERNAL);
	}

	protected function tearDown(): void {
		Server::get(\OCP\IUserSession::class)->setUser(null);
		$users = Server::get(IUserManager::class);
		foreach ([$this->owner, $this->customer, $this->stranger] as $uid) {
			$users->get($uid)?->delete();
		}

		parent::tearDown();
	}

	public function testTheOwnerGetsTheBytesAsADownload(): void {
		$response = $this->download($this->owner, $this->publicAttachmentId);

		$this->assertInstanceOf(StreamResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('PUBLIC-BYTES', $this->body($response));
	}

	public function testTheResponseIsAnAttachmentThatTheBrowserNeverRenders(): void {
		$headers = $this->download($this->owner, $this->publicAttachmentId)->getHeaders();

		$this->assertStringStartsWith('attachment;', $headers['Content-Disposition']);
		$this->assertStringContainsString("filename*=UTF-8''" . rawurlencode('Angebot "final" ä.pdf'), $headers['Content-Disposition']);
		$this->assertStringNotContainsString("\n", $headers['Content-Disposition']);
		$this->assertStringContainsString('filename="Angebot \"final\" __.pdf"', $headers['Content-Disposition']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
		$this->assertSame('12', $headers['Content-Length']);
		$this->assertStringContainsString('no-store', $headers['Cache-Control']);
		$this->assertSame('application/pdf', $headers['Content-Type']);
	}

	public function testTheCustomerGetsWhatIsPublicAndShared(): void {
		$this->assertSame('PUBLIC-BYTES', $this->body($this->download($this->customer, $this->publicAttachmentId)));
	}

	public function testTheCustomerDoesNotGetAnInternalAttachmentEvenIfTheFolderIsSharedWithThem(): void {
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->download($this->customer, $this->internalAttachmentId)->getStatus());
		$this->assertSame('INTERNAL-BYTES', $this->body($this->download($this->owner, $this->internalAttachmentId)));
	}

	public function testAMemberWithoutFileAccessGetsNothingEvenForAPublicTicket(): void {
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->download($this->stranger, $this->publicAttachmentId)->getStatus());
	}

	public function testAnOtherBoardsAttachmentIdIsUnknownHere(): void {
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->download($this->owner, $this->publicAttachmentId, $this->boardId + 1000)->getStatus());
	}

	public function testAViewOnlyShareDoesNotBecomeADownloadThroughTheTicket(): void {
		$manager = Server::get(IManager::class);
		$share = $manager->newShare();
		$share->setNode($this->home->get('Austausch'))
			->setShareType(IShare::TYPE_USER)
			->setSharedWith($this->stranger)
			->setSharedBy($this->owner)
			->setPermissions(Constants::PERMISSION_READ);
		$attributes = $share->newAttributes();
		$attributes->setAttribute('permissions', 'download', false);
		$share->setAttributes($attributes);
		$manager->createShare($share);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->download($this->stranger, $this->publicAttachmentId)->getStatus());
		$this->assertSame('PUBLIC-BYTES', $this->body($this->download($this->customer, $this->publicAttachmentId)));
	}

	public function testAMovedFileIsStillFoundByItsFileId(): void {
		$this->home->get('Austausch/Angebot "final" ä.pdf')->move($this->home->getPath() . '/Intern/Umbenannt.pdf');

		$this->assertSame('PUBLIC-BYTES', $this->body($this->download($this->owner, $this->publicAttachmentId)));
	}

	public function testAnEmptyFileIsDeliveredEmptyWithTheSameHeaders(): void {
		$this->home->get('Austausch/Angebot "final" ä.pdf')->putContent('');

		$response = $this->download($this->owner, $this->publicAttachmentId);
		$headers = $response->getHeaders();

		$this->assertInstanceOf(DataDisplayResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('', $response->getData());
		$this->assertStringStartsWith('attachment;', $headers['Content-Disposition']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
		$this->assertSame('0', $headers['Content-Length']);
		$this->assertSame('application/pdf', $headers['Content-Type']);
	}

	public function testADeletedFileIsReportedAsNotFound(): void {
		$this->home->get('Austausch/Angebot "final" ä.pdf')->delete();

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->download($this->owner, $this->publicAttachmentId)->getStatus());
	}

	public function testALockedFileAnswersConflictAndAnUnreadableOneNotFound(): void {
		$locked = $this->createStub(AttachmentService::class);
		$locked->method('fileFor')->willThrowException(new \OCP\Lock\LockedException('x'));
		$this->assertSame(Http::STATUS_CONFLICT, $this->downloadVia($locked)->getStatus());

		$file = $this->createStub(\OCP\Files\File::class);
		$file->method('fopen')->willReturn(false);
		$unreadable = $this->createStub(AttachmentService::class);
		$unreadable->method('fileFor')->willReturn($file);
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->downloadVia($unreadable)->getStatus());
	}

	private function downloadVia(AttachmentService $service): Response {
		$controller = new AttachmentController(
			$this->createStub(IRequest::class),
			$service,
			Server::get(BoardAccess::class),
			Server::get(IdempotencyService::class),
			$this->owner,
			Server::get(IFactory::class)->get('projektwerk'),
		);

		return $controller->download($this->boardId, $this->publicAttachmentId);
	}

	private function download(string $userId, int $attachmentId, ?int $boardId = null): Response {
		Server::get(\OCP\IUserSession::class)->setUser(Server::get(IUserManager::class)->get($userId));
		$controller = new AttachmentController(
			$this->createStub(IRequest::class),
			Server::get(AttachmentService::class),
			Server::get(BoardAccess::class),
			Server::get(IdempotencyService::class),
			$userId,
			Server::get(IFactory::class)->get('projektwerk'),
		);

		return $controller->download($boardId ?? $this->boardId, $attachmentId);
	}

	private function body(Response $response): string {
		$this->assertInstanceOf(ICallbackResponse::class, $response);
		$output = new class implements IOutput {
			public string $body = '';
			public function setOutput($out) {
			}
			public function setReadfile($path) {
				$this->body = is_resource($path) ? (string)stream_get_contents($path) : (string)file_get_contents($path);

				return true;
			}
			public function setHeader($header) {
			}
			public function getHttpResponseCode() {
				return 200;
			}
			public function setHttpResponseCode($code) {
			}
			public function setCookie($name, $value, $expire, $path, $domain, $secure, $httpOnly, $sameSite = 'Lax') {
			}
		};
		$response->callback($output);

		return $output->body;
	}

	private function attachmentFor(int $projectId, int $columnId, int $number, string $visibility, int $fileId, string $name, string $location): int {
		$ticket = new Ticket();
		$ticket->setBoardId($this->boardId);
		$ticket->setProjectId($projectId);
		$ticket->setColumnId($columnId);
		$ticket->setNumber($number);
		$ticket->setTitle('Anhang ' . $number);
		$ticket->setVisibility($visibility);
		$ticket->setCreatorUserId($this->owner);
		$ticket->setCreatorRole(ViewerContext::ROLE_INTERNAL);
		$ticket->setResponsibleUserId($this->owner);
		$ticket->setPosition(65536 * $number);
		$ticket->setVersion(1);
		$ticket->setCreatedAt(new \DateTime());
		$ticket->setUpdatedAt(new \DateTime());
		$ticketId = (int)Server::get(TicketMapper::class)->insert($ticket)->getId();

		$attachment = new Attachment();
		$attachment->setTicketId($ticketId);
		$attachment->setFileId($fileId);
		$attachment->setFilePath($name);
		$attachment->setFileName($name);
		$attachment->setLocation($location);
		$attachment->setUploadedBy($this->owner);
		$attachment->setCreatedAt(new \DateTime());

		return (int)Server::get(AttachmentMapper::class)->insert($attachment)->getId();
	}

	private function share(Folder $folder, string $with): void {
		$manager = Server::get(IManager::class);
		$share = $manager->newShare();
		$share->setNode($folder)
			->setShareType(IShare::TYPE_USER)
			->setSharedWith($with)
			->setSharedBy($this->owner)
			->setPermissions(Constants::PERMISSION_READ);
		$manager->createShare($share);
	}
}
