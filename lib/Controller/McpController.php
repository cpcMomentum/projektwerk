<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Controller;

use OCA\Projektwerk\AppInfo\Application;
use OCA\Projektwerk\Mcp\Core\EndpointResponse;
use OCA\Projektwerk\Mcp\Core\McpEndpoint;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Der MCP-Endpunkt (Streamable HTTP, nur POST, nur JSON).
 *
 * `#[PublicPage]` und `#[NoCSRFRequired]` sind hier die dokumentierte Ausnahme der Hausregel:
 * Die Anmeldung ist ein Bearer-Token ohne Cookie-Sitzung, und erst die App kann mit der
 * `resource_metadata`-Challenge antworten. Siehe docs/nextcloud-fallstricke.md.
 */
class McpController extends Controller {

	public function __construct(
		IRequest $request,
		private McpEndpoint $endpoint,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	// Die einzige Bremse für Anfragen mit erfundenen Tokens; der Fehlerzähler des Kerns zählt je Token.
	#[AnonRateLimit(limit: 600, period: 60)]
	public function handle(): Response {
		return self::toResponse($this->endpoint->handle(
			$this->request->getHeader('Authorization'),
			$this->request->getHeader('Origin'),
			[
				'protocolVersion' => $this->request->getHeader('MCP-Protocol-Version'),
				'method' => $this->request->getHeader('Mcp-Method'),
				'name' => $this->request->getHeader('Mcp-Name'),
			],
		));
	}

	/**
	 * GET und DELETE gehören zu älteren Revisionen (SSE-Strom, Sitzungsende) und gibt es hier nicht.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 60)]
	public function methodNotAllowed(): Response {
		return self::toResponse($this->endpoint->methodNotAllowed());
	}

	private static function toResponse(EndpointResponse $result): Response {
		$response = $result->body === null ? new Response() : new JSONResponse($result->body);
		$response->setStatus($result->status);
		foreach ($result->headers as $name => $value) {
			$response->addHeader($name, $value);
		}

		return $response;
	}
}
