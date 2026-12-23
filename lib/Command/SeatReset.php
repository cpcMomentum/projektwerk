<?php

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Projektwerk\Command;

use OCA\Projektwerk\License\Seat\SeatService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

// Only needed when a stored value has an unknown format, which the app never overwrites.
class SeatReset extends Command {

	public function __construct(
		private SeatService $seatService,
		private IUserManager $users,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('projektwerk:seat:reset')
			->setDescription('Remove the stored mobile-subscription seat of one user.')
			->addArgument('user', InputArgument::REQUIRED, 'User id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = (string)$input->getArgument('user');
		if ($user === '') {
			$output->writeln('<error>Bitte eine Benutzer-ID angeben.</error>');
			return 1;
		}
		$account = $this->users->get($user);
		if ($account === null) {
			$output->writeln('<error>Unbekannte Benutzer-ID.</error>');
			return 1;
		}
		$this->seatService->reset($account->getUID());
		$output->writeln('<info>Platz zurueckgesetzt: ' . OutputFormatter::escape($user) . '</info>');
		return 0;
	}
}
