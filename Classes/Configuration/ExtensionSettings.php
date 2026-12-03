<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Configuration;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * @internal
 */
final readonly class ExtensionSettings
{
    public const EXTENSION_KEY = 'update_status';

    private const MAX_HTTP_TIMEOUT = 30;
    private const MIN_INTERVAL = 60;

    public const DISPLAY_HEADER = 'header';
    public const DISPLAY_DROPDOWN = 'dropdown';
    public const DISPLAY_BOTH = 'both';
    public const DISPLAY_NONE = 'none';

    public function __construct(
        public string $apiBaseUrl = 'https://get.typo3.org/api/v1/',
        public string $majorEndpoint = 'major/',
        public string $latestReleaseEndpoint = 'major/{major}/release/latest',
        public string $releaseEndpoint = 'release/{version}',
        public int $httpTimeout = 3,
        public int $releaseRefreshInterval = 86400,
        public int $majorRefreshInterval = 604800,
        public int $retryInterval = 3600,
        public bool $lazyRefresh = true,
        public bool $fetchSupportedVersions = false,
        public string $backendDisplay = self::DISPLAY_HEADER,
        public bool $showRemainingDays = true,
        public bool $headerForAllUsers = false,
        public int $warningThresholdDays = 90,
        public string $upToDateText = '',
        public string $outdatedText = '',
        public string $remainingDaysText = '',
        public string $warningText = '',
    ) {}

    public static function fromExtensionConfiguration(ExtensionConfiguration $extensionConfiguration): self
    {
        try {
            $configuration = $extensionConfiguration->get(self::EXTENSION_KEY);
        } catch (\Throwable) {
            $configuration = [];
        }
        return self::fromArray(is_array($configuration) ? $configuration : []);
    }

    /**
     * @param array<mixed> $configuration
     */
    public static function fromArray(array $configuration): self
    {
        $defaults = new self();
        $backendDisplay = self::string($configuration, 'backendDisplay', $defaults->backendDisplay);
        $backendDisplays = [self::DISPLAY_HEADER, self::DISPLAY_DROPDOWN, self::DISPLAY_BOTH, self::DISPLAY_NONE];
        if (!in_array($backendDisplay, $backendDisplays, true)) {
            $backendDisplay = $defaults->backendDisplay;
        }

        $apiBaseUrl = self::string($configuration, 'apiBaseUrl', $defaults->apiBaseUrl);
        if (!self::isSecureUrl($apiBaseUrl)) {
            $apiBaseUrl = $defaults->apiBaseUrl;
        }
        $majorEndpoint = self::string($configuration, 'majorEndpoint', $defaults->majorEndpoint);
        $latestReleaseEndpoint = self::string($configuration, 'latestReleaseEndpoint', $defaults->latestReleaseEndpoint);
        $releaseEndpoint = self::string($configuration, 'releaseEndpoint', $defaults->releaseEndpoint);

        return new self(
            rtrim($apiBaseUrl, '/') . '/',
            ltrim($majorEndpoint, '/'),
            ltrim($latestReleaseEndpoint, '/'),
            ltrim($releaseEndpoint, '/'),
            min(self::MAX_HTTP_TIMEOUT, self::positiveInt($configuration, 'httpTimeout', $defaults->httpTimeout)),
            max(self::MIN_INTERVAL, self::positiveInt($configuration, 'releaseRefreshInterval', $defaults->releaseRefreshInterval)),
            max(self::MIN_INTERVAL, self::positiveInt($configuration, 'majorRefreshInterval', $defaults->majorRefreshInterval)),
            max(self::MIN_INTERVAL, self::positiveInt($configuration, 'retryInterval', $defaults->retryInterval)),
            self::bool($configuration, 'lazyRefresh', $defaults->lazyRefresh),
            self::bool($configuration, 'fetchSupportedVersions', $defaults->fetchSupportedVersions),
            $backendDisplay,
            self::bool($configuration, 'showRemainingDays', $defaults->showRemainingDays),
            self::bool($configuration, 'headerForAllUsers', $defaults->headerForAllUsers),
            self::positiveInt($configuration, 'warningThresholdDays', $defaults->warningThresholdDays, true),
            self::string($configuration, 'upToDateText', ''),
            self::string($configuration, 'outdatedText', ''),
            self::string($configuration, 'remainingDaysText', ''),
            self::string($configuration, 'warningText', ''),
        );
    }

    public function showInHeader(): bool
    {
        return $this->backendDisplay === self::DISPLAY_HEADER || $this->backendDisplay === self::DISPLAY_BOTH;
    }

    public function showInDropdown(): bool
    {
        return $this->backendDisplay === self::DISPLAY_DROPDOWN || $this->backendDisplay === self::DISPLAY_BOTH;
    }

    /**
     * HTTPS without credentials, as the URL is part of log and console messages.
     */
    private static function isSecureUrl(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    /**
     * @param array<mixed> $configuration
     */
    private static function string(array $configuration, string $key, string $default): string
    {
        $value = $configuration[$key] ?? null;
        if (!is_scalar($value)) {
            return $default;
        }
        $value = trim((string)$value);
        return $value === '' ? $default : $value;
    }

    /**
     * @param array<mixed> $configuration
     */
    private static function positiveInt(array $configuration, string $key, int $default, bool $allowZero = false): int
    {
        $value = $configuration[$key] ?? null;
        if (!is_numeric($value)) {
            return $default;
        }
        $value = (int)$value;
        return $value > 0 || ($allowZero && $value === 0) ? $value : $default;
    }

    /**
     * @param array<mixed> $configuration
     */
    private static function bool(array $configuration, string $key, bool $default): bool
    {
        $value = $configuration[$key] ?? null;
        if (!is_scalar($value) || $value === '') {
            return $default;
        }
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}
