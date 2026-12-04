<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Mcp;

use OCA\Projektwerk\Mcp\Core\ToolProvider;
use OCA\Projektwerk\Mcp\Tools\AddAttachment;
use OCA\Projektwerk\Mcp\Tools\AddComment;
use OCA\Projektwerk\Mcp\Tools\AddDependency;
use OCA\Projektwerk\Mcp\Tools\AddStep;
use OCA\Projektwerk\Mcp\Tools\AttachFile;
use OCA\Projektwerk\Mcp\Tools\CloseTicket;
use OCA\Projektwerk\Mcp\Tools\CreateTicket;
use OCA\Projektwerk\Mcp\Tools\GetTicket;
use OCA\Projektwerk\Mcp\Tools\LinkFile;
use OCA\Projektwerk\Mcp\Tools\ListActivity;
use OCA\Projektwerk\Mcp\Tools\ListBoards;
use OCA\Projektwerk\Mcp\Tools\ListColumns;
use OCA\Projektwerk\Mcp\Tools\ListMembers;
use OCA\Projektwerk\Mcp\Tools\ListTickets;
use OCA\Projektwerk\Mcp\Tools\MoveTicket;
use OCA\Projektwerk\Mcp\Tools\RemoveDependency;
use OCA\Projektwerk\Mcp\Tools\SearchTickets;
use OCA\Projektwerk\Mcp\Tools\TransferToGithub;
use OCA\Projektwerk\Mcp\Tools\UpdateStep;
use OCA\Projektwerk\Mcp\Tools\UpdateTicket;

/** Die Werkzeuge von ProjektWerk; sortiert wird im Kern. */
class ProjektWerkTools implements ToolProvider {

	public function __construct(
		private ListBoards $listBoards,
		private ListColumns $listColumns,
		private ListTickets $listTickets,
		private GetTicket $getTicket,
		private ListMembers $listMembers,
		private CreateTicket $createTicket,
		private UpdateTicket $updateTicket,
		private MoveTicket $moveTicket,
		private CloseTicket $closeTicket,
		private AddStep $addStep,
		private UpdateStep $updateStep,
		private AddComment $addComment,
		private AddAttachment $addAttachment,
		private AttachFile $attachFile,
		private TransferToGithub $transferToGithub,
		private AddDependency $addDependency,
		private RemoveDependency $removeDependency,
		private LinkFile $linkFile,
		private SearchTickets $searchTickets,
		private ListActivity $listActivity,
	) {
	}

	public function tools(): iterable {
		return [
			$this->listBoards, $this->listColumns, $this->listTickets, $this->getTicket, $this->listMembers,
			$this->createTicket, $this->updateTicket, $this->moveTicket, $this->closeTicket, $this->addStep,
			$this->updateStep, $this->addComment, $this->addAttachment, $this->attachFile, $this->transferToGithub,
			$this->addDependency, $this->removeDependency, $this->linkFile, $this->searchTickets, $this->listActivity,
		];
	}
}
