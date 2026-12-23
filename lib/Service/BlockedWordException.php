<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

/** Die Wortsperre lehnt einen Text ab. */
class BlockedWordException extends \InvalidArgumentException {

	private const CODE = 'blocked_word';

	/** @return array{error: string, code?: string} die Antwort auf eine ungültige Eingabe; der Code sagt Apps, dass sie den Satz zeigen sollen */
	public static function answer(\InvalidArgumentException $e): array {
		return $e instanceof self
			? ['error' => $e->getMessage(), 'code' => self::CODE]
			: ['error' => $e->getMessage()];
	}
}
