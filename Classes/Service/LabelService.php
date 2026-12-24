<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Service;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * @internal
 */
readonly class LabelService
{
    private const LANGUAGE_FILE = 'LLL:EXT:update_status/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * Replaces %s and %d in the configured text or, if empty, in the label of the language file.
     * Configured texts can contain other percent signs, so sprintf() is not suitable.
     */
    public function format(string $key, string $configuredText = '', string|int|null $argument = null): string
    {
        $text = $configuredText;
        if ($text === '') {
            $text = $this->getLanguageService()->sL(self::LANGUAGE_FILE . $key);
        }
        return $argument === null ? $text : strtr($text, ['%s' => (string)$argument, '%d' => (string)$argument]);
    }

    /**
     * Medium date in the locale of the backend user, e.g. "Apr 30, 2030" or "30.04.2030".
     * Formatted in the time zone of the date, so midnight of the API stays on its day.
     */
    public function formatDate(\DateTimeImmutable $date): string
    {
        $formatter = new \IntlDateFormatter(
            $this->getLocale(),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            $date->getTimezone(),
        );
        $formatted = $formatter->format($date);
        return is_string($formatted) && $formatted !== '' ? $formatted : $date->format('Y-m-d');
    }

    /**
     * Date without year and time in the locale of the backend user, e.g. "Dec 24, 2:00 PM" or "24.12., 14:00".
     * The month is only a number if it is one in formatDate(), as "5/6" would be ambiguous in English.
     */
    public function formatDateTime(\DateTimeImmutable $date): string
    {
        $locale = $this->getLocale();
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, $date->getTimezone());
        $skeleton = str_contains((string)$formatter->getPattern(), 'MMM') ? 'MMMdjmm' : 'MMddjmm';
        $formatter->setPattern((string)(new \IntlDatePatternGenerator($locale))->getBestPattern($skeleton));
        $formatted = $formatter->format($date);
        return is_string($formatted) && $formatted !== '' ? $formatted : $date->format('Y-m-d H:i');
    }

    public function labelReference(string $key): string
    {
        return self::LANGUAGE_FILE . $key;
    }

    private function getLocale(): string
    {
        $locale = (string)($this->getLanguageService()->getLocale() ?? 'en');
        return $locale === 'C' ? 'en' : $locale;
    }

    private function getLanguageService(): LanguageService
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        return $languageService instanceof LanguageService ? $languageService : $this->languageServiceFactory->create('default');
    }
}
