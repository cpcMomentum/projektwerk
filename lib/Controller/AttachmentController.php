<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\Access\BoardAccess;
use OCA\Projektwerk\Access\NotAMemberException;
use OCA\Projektwerk\Access\ViewerContext;
use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Service\AttachmentService;
use OCA\Projektwerk\Service\BlockedWordException;
use OCA\Projektwerk\Service\IdempotencyInProgressException;
use OCA\Projektwerk\Service\IdempotencyMismatchException;
use OCA\Projektwerk\Service\IdempotencyService;
use OCA\Projektwerk\Service\NoFolderException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\InvalidPathException;
use OCP\Files\NotFoundException;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Lock\LockedException;

/**
 * Anhaenge anhaengen und wieder loesen.
 *
 * **Kein Listenpfad**, wie beim {@see StepController} und beim
 * {@see CommentController}: Die Anhaenge kommen ueber `ticket#show` mit, aus
 * derselben gefilterten Ticketmenge (§5.8).
 *
 * {@see download()} dient der mobilen App (docs/mobile-api.md): gefilterte
 * Ticketmenge, dann Dateizugriff der Person; scheitert eines, 404 ohne Grund.
 *
 * **Ratenbegrenzung am Anhaengen.** Niedriger als bei den Kommentaren: Ein
 * Anhang kostet Platz, nicht nur eine Zeile, und die Kundenseite hat den
 * Knopf genauso wie die eigene.
 */
class AttachmentController extends Controller {

	public function __construct(
		IRequest $request,
		private AttachmentService $service,
		private BoardAccess $access,
		private IdempotencyService $idem,
		private ?string $userId,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Eine hochgeladene Datei anhaengen.
	 *
	 * Der Inhalt kommt als `multipart/form-data` unter `file` — nicht als
	 * Base64 im JSON-Rumpf: Das waere ein Drittel mehr Daten und laege
	 * vollstaendig im Arbeitsspeicher, waehrend `tmp_name` ein Datenstrom
	 * bleibt.
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 3600)]
	public function create(int $boardId, int $ticketId): JSONResponse {
		$datei = $this->request->getUploadedFile('file');

		if ($datei === null || ($datei['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			// Ein abgebrochener oder zu grosser Upload landet hier ebenso wie ein
			// fehlendes Feld. Alle drei sind eine Frage an den Aufruf, nicht an
			// die Rechte — und die Meldung nennt den haeufigsten Grund.
			return new JSONResponse(
				['error' => $this->l10n->t('Die Datei ist nicht vollständig angekommen. Möglicherweise ist sie zu groß.')],
				Http::STATUS_BAD_REQUEST,
			);
		}

		$strom = @fopen($datei['tmp_name'], 'rb');

		if ($strom === false) {
			return new JSONResponse(
				['error' => $this->l10n->t('Die hochgeladene Datei ließ sich nicht lesen.')],
				Http::STATUS_BAD_REQUEST,
			);
		}

		try {
			return $this->run(
				$boardId,
				fn (ViewerContext $viewer): mixed => $this->idem->once(
					$viewer->userId,
					$this->request->getHeader(IdempotencyService::HEADER),
					['attachment', $boardId, $ticketId, (string)($datei['name'] ?? ''), (string)hash_file('sha256', $datei['tmp_name'])],
					fn () => $this->service->create($viewer, $ticketId, (string)($datei['name'] ?? ''), $strom),
				),
				Http::STATUS_CREATED,
			);
		} finally {
			// `newFile` schliesst den Strom nicht zuverlaessig, und ein offener
			// Griff je Upload summiert sich auf einem Server, der lange laeuft.
			if (is_resource($strom)) {
				fclose($strom);
			}
		}
	}

	/**
	 * Die Datei ausliefern — immer als Download, nie zur Anzeige im Browser.
	 *
	 * **`attachment` und `nosniff`:** Die Datei stammt von Dritten, bis hin zu
	 * HTML oder SVG, und kaeme von der Ursprungsadresse der Nextcloud. Ohne
	 * beides wuerde ein Browser sie dort ausfuehren.
	 *
	 * **404 fuer alles Nicht-Erreichbare** — verborgener Vorgang, unbekannter
	 * Anhang, fehlende oder nicht freigegebene Datei: Die Antwort darf nicht
	 * verraten, welcher Fall vorliegt.
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 600, period: 3600)]
	public function download(int $boardId, int $attachmentId): Response {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$viewer = $this->access->contextFor($this->userId, $boardId);
			$file = $this->service->fileFor($viewer, $attachmentId);
			$stream = $file->fopen('rb');
		} catch (NotAMemberException|DoesNotExistException|NotPermittedException|NotFoundException) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		} catch (LockedException) {
			return new JSONResponse(
				['error' => $this->l10n->t('Die Datei ist gerade in Bearbeitung. Bitte in einem Moment erneut versuchen.')],
				Http::STATUS_CONFLICT,
			);
		}

		if (!is_resource($stream)) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		}

		$name = $file->getName();
		if ($file->getSize() === 0) {
			// StreamResponse wertet null kopierte Bytes als Fehler und antwortet mit 400.
			fclose($stream);
			$response = new DataDisplayResponse('');
		} else {
			$response = new StreamResponse($stream);
		}
		$response->addHeader('Content-Type', self::contentType($file->getMimeType()));
		$response->addHeader('Content-Length', (string)$file->getSize());
		$response->addHeader('Content-Disposition', self::disposition($name));
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Cache-Control', 'private, no-store');
		$response->addHeader('Content-Security-Policy', "default-src 'none'; sandbox");

		return $response;
	}

	private static function contentType(?string $mime): string {
		$mime = strtolower(trim((string)$mime));

		return $mime === '' || preg_match('#^(text/html|application/xhtml\+xml|image/svg\+xml|text/xml|application/xml)#', $mime) === 1
			? 'application/octet-stream'
			: $mime;
	}

	// Dateiname ist Fremdtext: Steuerzeichen raus, Anfuehrungszeichen maskiert, ASCII-Rueckfall plus UTF-8-Name (RFC 6266/8187).
	private static function disposition(string $name): string {
		$clean = (string)preg_replace('/[\x00-\x1F\x7F]/', '', $name);
		$ascii = (string)preg_replace('/[^\x20-\x7E]/', '_', $clean);

		return sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', addcslashes($ascii, '"\\'), rawurlencode($clean));
	}

	/**
	 * Die Verknuepfung loesen — **die Datei bleibt liegen** (§5.18).
	 */
	#[NoAdminRequired]
	public function destroy(int $boardId, int $attachmentId): JSONResponse {
		return $this->run($boardId, fn (ViewerContext $viewer): mixed
			=> $this->service->delete($viewer, $attachmentId));
	}

	/**
	 * Ein Schreibvorgang mit Betrachterkontext und uebersetzten Fehlern.
	 *
	 * **Was hier NICHT gefangen wird, ist Absicht.** Ein `GenericFileException`
	 * oder ein Speicherfehler wird 500 — das ist eine Stoerung des Servers und
	 * gehoert ins Log, nicht in eine hoefliche Meldung, die sie wie eine
	 * Kleinigkeit aussehen laesst.
	 *
	 * @param callable(ViewerContext): mixed $write
	 */
	private function run(int $boardId, callable $write, int $status = Http::STATUS_OK): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$viewer = $this->access->contextFor($this->userId, $boardId);

			return new JSONResponse($write($viewer), $status);
		} catch (NotAMemberException|DoesNotExistException) {
			// Dieselbe Antwort fuer Nichtmitglied, unbekanntes Board, verborgenen
			// Vorgang und unbekannten Anhang.
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		} catch (IdempotencyInProgressException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (IdempotencyMismatchException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (LockedException) {
			// **409, und die Meldung sagt „nochmal versuchen".** Nextcloud sperrt
			// eine Datei waehrend eines anderen Zugriffs; das ist voruebergehend
			// und weder ein Rechte- noch ein Eingabeproblem.
			//
			// Der Fang steht hier ausdruecklich, weil `LockedException` **nicht**
			// von `NotPermittedException` erbt — beide haengen direkt an
			// `\Exception`. Ohne diese Zeile schlaegt eine gesperrte Datei als
			// 500 durch, und der Browser zeigt „Antwort war kein JSON".
			return new JSONResponse(
				['error' => $this->l10n->t('Die Datei ist gerade in Bearbeitung. Bitte in einem Moment erneut versuchen.')],
				Http::STATUS_CONFLICT,
			);
		} catch (NotEnoughSpaceException) {
			// Speicherplatz ist ein Zustand des Kontos, kein Fehler im Aufruf —
			// aber die Meldung muss nennen, was zu tun ist, sonst sucht jemand
			// den Fehler in der App.
			return new JSONResponse(
				['error' => $this->l10n->t('Der Speicherplatz reicht nicht aus. Bitte im Projektordner aufräumen oder mehr Platz anfordern.')],
				Http::STATUS_CONFLICT,
			);
		} catch (NoFolderException|NotPermittedException|InvalidPathException $e) {
			// 400 und nicht 403: Es fehlt kein Recht — es gibt nur nichts, woran
			// der Anhang haengen koennte, der hinterlegte Ordner traegt nicht
			// mehr, oder der Name ist keiner. Die Begruendung zum ersten Fall
			// steht bei NoFolderException.
			//
			// `InvalidPathException` erbt ebenfalls direkt von `\Exception`, ist
			// hier also kein Beiwerk. Ihre Meldung ist die von Nextcloud und
			// nennt das verbotene Zeichen.
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(BlockedWordException::answer($e), Http::STATUS_BAD_REQUEST);
		}
	}
}
