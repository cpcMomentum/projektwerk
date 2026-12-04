<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\SetupCheck;

use OCA\Projektwerk\Mcp\Core\McpDiagnosis;
use OCA\Projektwerk\Mcp\Core\McpSettings;
use OCP\IL10N;
use OCP\SetupCheck\ISetupCheck;
use OCP\SetupCheck\SetupResult;

/**
 * Meldet, woran der eingeschaltete MCP-Endpunkt still scheitert. Die Prüfungen liefert der Kern als Kennungen.
 */
class McpSetupCheck implements ISetupCheck {

	public function __construct(
		private McpSettings $settings,
		private McpDiagnosis $diagnosis,
		private IL10N $l10n,
	) {
	}

	public function getCategory(): string {
		return 'system';
	}

	public function getName(): string {
		return $this->l10n->t('ProjektWerk: MCP-Endpunkt für KI-Werkzeuge');
	}

	public function run(): SetupResult {
		if (!$this->settings->isSwitchedOn()) {
			return SetupResult::success($this->l10n->t('Der MCP-Endpunkt ist ausgeschaltet.'));
		}

		$problems = [];
		foreach ($this->diagnosis->problems() as $problem => $values) {
			$problems[] = $this->text($problem, $values);
		}

		if ($problems === []) {
			return SetupResult::success($this->l10n->t('Der MCP-Endpunkt ist eingeschaltet und vollständig eingerichtet.'));
		}

		return SetupResult::warning(implode("\n\n", $problems));
	}

	/**
	 * @param list<string> $values
	 */
	private function text(string $problem, array $values): string {
		return match ($problem) {
			McpDiagnosis::NO_LICENSE => $this->l10n->t('Der KI-Zugriff über MCP ist Teil von WerkPlus. Ohne WerkPlus-Lizenz weist der Endpunkt jede Anfrage ab, die Einstellungen bleiben gespeichert.'),
			McpDiagnosis::NO_OIDC => $this->l10n->t('Die App „OpenID Connect Provider“ (oidc) ist nicht aktiv. Ohne sie kann sich niemand am MCP-Endpunkt anmelden.'),
			McpDiagnosis::NO_CLIENTS => $this->l10n->t('Es ist kein zugelassener oidc-Client eingetragen (mcp_allowed_clients). Der Endpunkt bleibt geschlossen.'),
			McpDiagnosis::NO_RESOURCE_URL => $this->l10n->t('Die kanonische Endpunkt-URL fehlt (mcp_resource_url). Der Endpunkt bleibt geschlossen. Schalte den KI-Zugriff in ProjektWerk unter Verwaltung › KI-Zugriff aus und wieder ein, dann wird sie gesetzt.'),
			McpDiagnosis::NO_DISTRIBUTED_CACHE => $this->l10n->t('Es ist kein verteilter Cache eingerichtet (memcache.distributed). Die Begrenzung fehlgeschlagener Anmeldungen am MCP-Endpunkt wirkt dann nicht.'),
			McpDiagnosis::NO_AUDIT_LOG => $this->l10n->t('Die App „Auditing / Logging“ (admin_audit) ist nicht aktiv. Änderungen über KI-Werkzeuge werden dann nicht im Audit-Log festgehalten.'),
			McpDiagnosis::SHORT_REFRESH => $this->l10n->t('Die Verlängerung von oidc-Tokens läuft nach %s Sekunden ab (refresh_expire_time). Wer ein über OAuth verbundenes KI-Werkzeug länger nicht nutzt, muss sich danach neu anmelden. Empfohlen sind mindestens 30 Tage.', $values),
			// Neue Kennung aus einer neueren Kit-Version: lieber roh zeigen als verschweigen.
			default => $problem,
		};
	}
}
