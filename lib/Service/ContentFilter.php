<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Projektwerk\Service;

use OCA\Projektwerk\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Die Wortsperre der Instanz: Texte mit einem gesperrten Wort nimmt der Server nicht an.
 *
 * Verglichen werden ganze Wörter, ohne Groß- und Kleinschreibung, damit ein gesperrtes Wort nicht mitten
 * in einem harmlosen anschlägt.
 */
class ContentFilter {

	public const KEY = 'blocked_words';
	public const MAX_WORDS = 500;
	public const MAX_WORD_LENGTH = 100;

	public function __construct(
		private IAppConfig $config,
		private IL10N $l10n,
	) {
	}

	/** @return list<string> */
	public function words(): array {
		return array_values(array_filter($this->config->getValueArray(Application::APP_ID, self::KEY, []), 'is_string'));
	}

	/**
	 * @param array<mixed> $words
	 * @return list<string> die gespeicherte Liste
	 * @throws \InvalidArgumentException
	 */
	public function save(array $words): array {
		$clean = [];
		foreach ($words as $word) {
			if (!is_string($word) || !mb_check_encoding($word, 'UTF-8')) {
				throw new \InvalidArgumentException($this->l10n->t('Die Wortliste ist ungültig.'));
			}
			$word = trim($word);
			if ($word === '') {
				continue;
			}
			if (mb_strlen($word) > self::MAX_WORD_LENGTH) {
				throw new \InvalidArgumentException($this->l10n->t('Ein gesperrtes Wort darf höchstens %s Zeichen lang sein.', [self::MAX_WORD_LENGTH]));
			}
			$clean[mb_strtolower($word)] = $word;
		}
		if (count($clean) > self::MAX_WORDS) {
			throw new \InvalidArgumentException($this->l10n->t('Es sind höchstens %s gesperrte Wörter möglich.', [self::MAX_WORDS]));
		}
		$list = array_values($clean);
		$this->config->setValueArray(Application::APP_ID, self::KEY, $list);

		return $list;
	}

	/**
	 * @throws BlockedWordException      der Text enthält ein gesperrtes Wort
	 * @throws \InvalidArgumentException der Text ist nicht lesbar
	 */
	public function assertAllowed(?string $text): void {
		if ($text === null || $text === '') {
			return;
		}
		$words = $this->words();
		if ($words === []) {
			return;
		}
		// Unsichtbare Zeichen im Wort würden die Sperre umgehen; ungültiges UTF-8 ließe sich gar nicht prüfen.
		$text = mb_check_encoding($text, 'UTF-8') ? preg_replace('/\p{Cf}+/u', '', $text) : null;
		if ($text === null) {
			throw new \InvalidArgumentException($this->l10n->t('Der Text enthält ungültige Zeichen.'));
		}
		foreach ($words as $word) {
			if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '(?![\p{L}\p{N}])/iu', $text) !== 0) {
				throw new BlockedWordException($this->l10n->t('Der Text enthält ein Wort, das in dieser Nextcloud gesperrt ist: %s.', [$word]));
			}
		}
	}
}
