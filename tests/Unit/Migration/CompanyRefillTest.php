<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Tests\Unit\Migration;

use OCA\Projektwerk\Migration\CompanyRefill;
use PHPUnit\Framework\TestCase;

/** Was der frühere Backfill mangels Wert am Projekt nicht übernahm, kommt aus den Boards. */
class CompanyRefillTest extends TestCase {

	/** Der Fall aus der Produktion: Projekt ohne Firmen, Board mit beiden. */
	public function testProjektOhneFirmenHoltSieAusDemBoard(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5)],
			[$this->board(6, 5, 'cpcMomentum GmbH', 'Innenministerium')],
			[
				$this->mitglied(1, 6, 5, 'external'),
				$this->mitglied(2, 6, null, 'internal'),
			],
		);

		$this->assertSame(['customer' => 'Innenministerium', 'org_internal' => 'cpcMomentum GmbH'], $plan['projects'][5]);
		$this->assertSame(['customer' => 'Innenministerium'], $plan['boards'][6]);
		$this->assertSame([1 => 'Innenministerium', 2 => 'cpcMomentum GmbH'], $plan['members']);
		$this->assertSame([], $plan['conflicts']);
	}

	public function testGesetzteWerteBleibenUnberuehrt(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5)],
			[$this->board(6, 5, 'cpcMomentum GmbH', 'Innenministerium', customer: 'Anderer Kunde')],
			[$this->mitglied(1, 6, 5, 'external', 'Nect')],
		);

		$this->assertArrayNotHasKey(6, $plan['boards'], 'Ein gesetzter Kunde am Board bleibt.');
		$this->assertSame([], $plan['members'], 'Eine gesetzte Firma am Mitglied bleibt.');
	}

	/** Hatte das Projekt einen Altwert, lief der Backfill schon; ein leerer Kunde ist dann gewollt. */
	public function testProjektMitAltwertWirdNichtNachgefuellt(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5, orgInternal: 'cpcMomentum GmbH', orgExternal: 'Innenministerium')],
			[$this->board(6, 5, 'cpcMomentum GmbH', 'Innenministerium')],
			[$this->mitglied(1, 6, 5, 'external')],
		);

		$this->assertSame([], $plan['projects']);
		$this->assertSame([], $plan['boards']);
		$this->assertSame([], $plan['members']);
	}

	public function testGesetzterKundeAmProjektBleibt(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5, orgInternal: 'cpcMomentum GmbH', customer: 'Kunde Neu')],
			[$this->board(6, 5, 'cpcMomentum GmbH', 'Kunde Alt', customer: 'Kunde Neu')],
			[$this->mitglied(1, 6, 5, 'external')],
		);

		$this->assertSame([], $plan['projects']);
		$this->assertSame([], $plan['members']);
	}

	public function testEigeneFirmaErreichtBoardsUndInterneMitglieder(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5, orgExternal: 'Kunde', customer: 'Kunde')],
			[
				$this->board(6, 5, 'cpcMomentum GmbH', 'Kunde', customer: 'Kunde'),
				$this->board(7, 5, null, null, customer: 'Kunde'),
			],
			[
				$this->mitglied(1, 7, 5, 'internal'),
				$this->mitglied(2, 7, null, 'external'),
			],
		);

		$this->assertSame(['org_internal' => 'cpcMomentum GmbH'], $plan['projects'][5]);
		$this->assertSame([7 => ['org_internal' => 'cpcMomentum GmbH']], $plan['boards']);
		$this->assertSame([1 => 'cpcMomentum GmbH'], $plan['members']);
	}

	public function testWiderspruechlicheEigeneFirmaWirdNurGemeldet(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5, orgExternal: 'Kunde', customer: 'Kunde')],
			[$this->board(6, 5, 'Firma A', 'Kunde'), $this->board(7, 5, 'Firma B', 'Kunde')],
			[$this->mitglied(1, 6, 5, 'internal')],
		);

		$this->assertSame([], $plan['projects']);
		$this->assertSame([], $plan['members']);
		$this->assertCount(1, $plan['conflicts']);
	}

	public function testWiderspruechlicheBoardsWerdenNurGemeldet(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5)],
			[
				$this->board(6, 5, 'cpcMomentum GmbH', 'Kunde A'),
				$this->board(7, 5, 'cpcMomentum GmbH', 'Kunde B'),
			],
			[$this->mitglied(1, 6, 5, 'external')],
		);

		$this->assertSame(['org_internal' => 'cpcMomentum GmbH'], $plan['projects'][5]);
		$this->assertSame([], $plan['boards']);
		$this->assertSame([], $plan['members'], 'Ohne eindeutigen Kunden bekommt kein externes Mitglied eine Firma.');
		$this->assertCount(1, $plan['conflicts']);
		$this->assertStringContainsString('5', $plan['conflicts'][0]);
	}

	public function testLeereBoardwerteZaehlenNicht(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5)],
			[
				$this->board(6, 5, null, 'Innenministerium'),
				$this->board(7, 5, '', ''),
			],
			[],
		);

		$this->assertSame(['customer' => 'Innenministerium'], $plan['projects'][5]);
		$this->assertSame([6 => ['customer' => 'Innenministerium'], 7 => ['customer' => 'Innenministerium']], $plan['boards']);
		$this->assertSame([], $plan['conflicts']);
	}

	public function testMitgliedFremderProjekteBleibtUnberuehrt(): void {
		$plan = CompanyRefill::plan(
			[$this->projekt(5), $this->projekt(8, orgExternal: 'X', orgInternal: 'Y')],
			[$this->board(6, 5, null, 'Innenministerium'), $this->board(9, 8, 'Y', 'X')],
			[$this->mitglied(1, 9, 8, 'external')],
		);

		$this->assertSame([], $plan['members']);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function projekt(int $id, ?string $orgInternal = null, ?string $orgExternal = null, ?string $customer = null): array {
		return ['id' => $id, 'org_internal' => $orgInternal, 'org_external' => $orgExternal, 'customer' => $customer];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function board(int $id, ?int $projectId, ?string $orgInternal, ?string $orgExternal, ?string $customer = null): array {
		return ['id' => $id, 'project_id' => $projectId, 'org_internal' => $orgInternal, 'org_external' => $orgExternal, 'customer' => $customer];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function mitglied(int $id, int $boardId, ?int $projectId, string $role, ?string $company = null): array {
		return ['id' => $id, 'board_id' => $boardId, 'project_id' => $projectId, 'role' => $role, 'company' => $company];
	}
}
