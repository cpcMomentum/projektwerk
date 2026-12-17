<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\License;

use OCA\Projektwerk\License\Seat\MobileStatusResolver;
use OCA\Projektwerk\License\Seat\SeatClient;
use OCA\Projektwerk\License\Seat\SeatService;
use OCA\Projektwerk\License\Seat\SeatStore;
use OCA\Projektwerk\License\Seat\SeatTokenVerifier;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

// Die einzige Stelle mit ProjektWerk-Besonderheiten fuer den Platz: Kennung, Flag, keine Bestandsnutzer. Alles unter Seat/ ist app-neutral.
final class ProjektwerkSeat {

	public const APP = 'projektwerk';
	public const MOBILE_FLAG = 'pw_mobile';
	public const ALLOWS_EXISTING = false;

	/** @param array<string, string> $publicKeys kid => PEM; nur Tests reichen eine andere Liste herein */
	public static function create(ContainerInterface $container, array $publicKeys = EntitlementKeys::PUBLIC_KEYS): SeatService {
		$config = $container->get(IConfig::class);
		return new SeatService(
			new SeatStore($container->get(IUserConfig::class), self::APP),
			new SeatClient($container->get(IClientService::class)),
			new SeatTokenVerifier(self::APP, self::MOBILE_FLAG, self::ALLOWS_EXISTING, $publicKeys),
			new MobileStatusResolver(),
			$container->get(ITimeFactory::class),
			$container->get(LoggerInterface::class),
			static fn (): string => InstanceId::derive($config->getSystemValueString('instanceid')),
			self::APP,
		);
	}
}
