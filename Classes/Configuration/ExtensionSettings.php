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
    private const MIN_RELEASE_REFRESH_INTERVAL = 3600;
    private const MAX_RELEASE_REFRESH_INTERVAL = 7 * 86400;
    private const MIN_MAJOR_REFRESH_INTERVAL = 86400;
    private const MAX_MAJOR_REFRESH_INTERVAL = 30 * 86400;
    private const MIN_RETRY_INTERVAL = 300;
    private const MAX_RETRY_INTERVAL = 86400;
    private const MAX_TEXT_LENGTH = 200;
    private const ENDPOINT_PATTERN = '#^(?:[A-Za-z0-9._~/-]|\{major\})+$#D';

    public function __construct(
        public string $apiBaseUrl = 'https://get.typo3.org/api/v1/',
        public string $majorEndpoint = 'major/',
        public string $latestReleaseEndpoint = 'major/{major}/release/latest',
        public string $latestSecurityReleaseEndpoint = 'major/{major}/release/latest/security',
        public int $httpTimeout = 20,
        public int $releaseRefreshInterval = 86400,
        public int $majorRefreshInterval = 7 * 86400,
        public int $retryInterval = 3600,
        public bool $fetchSupportedVersions = false,
        public BackendDisplay $backendDisplay = BackendDisplay::Header,
        public bool $showRemainingDays = true,
        public bool $headerForAllUsers = false,
        public int $warningThresholdDays = 90,
        public string $upToDateText = '',
        public string $outdatedText = '',
        public string $remainingDaysText = '',
        public string $warningText = '',
        public string $eltsText = '',
        /**
         * Settings with an invalid value, which were replaced by their default
         *
         * @var list<string>
         */
        public array $invalidSettings = [],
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
        $backendDisplay = BackendDisplay::tryFrom(self::string($configuration, 'backendDisplay', $defaults->backendDisplay->value))
            ?? $defaults->backendDisplay;

        $invalidSettings = [];
        $apiBaseUrl = self::string($configuration, 'apiBaseUrl', $defaults->apiBaseUrl);
        if (!self::isSecureUrl($apiBaseUrl)) {
            $apiBaseUrl = $defaults->apiBaseUrl;
            $invalidSettings[] = 'apiBaseUrl';
        }
        $majorEndpoint = self::endpoint($configuration, 'majorEndpoint', $defaults->majorEndpoint);
        if ($majorEndpoint === null) {
            $majorEndpoint = $defaults->majorEndpoint;
            $invalidSettings[] = 'majorEndpoint';
        }
        $latestReleaseEndpoint = self::endpoint($configuration, 'latestReleaseEndpoint', $defaults->latestReleaseEndpoint, '{major}');
        if ($latestReleaseEndpoint === null) {
            $latestReleaseEndpoint = $defaults->latestReleaseEndpoint;
            $invalidSettings[] = 'latestReleaseEndpoint';
        }
        $latestSecurityReleaseEndpoint = self::endpoint($configuration, 'latestSecurityReleaseEndpoint', $defaults->latestSecurityReleaseEndpoint, '{major}');
        if ($latestSecurityReleaseEndpoint === null) {
            $latestSecurityReleaseEndpoint = $defaults->latestSecurityReleaseEndpoint;
            $invalidSettings[] = 'latestSecurityReleaseEndpoint';
        }

        return new self(
            apiBaseUrl: rtrim($apiBaseUrl, '/') . '/',
            majorEndpoint: $majorEndpoint,
            latestReleaseEndpoint: $latestReleaseEndpoint,
            latestSecurityReleaseEndpoint: $latestSecurityReleaseEndpoint,
            httpTimeout: self::positiveInt($configuration, 'httpTimeout', $defaults->httpTimeout, max: self::MAX_HTTP_TIMEOUT),
            releaseRefreshInterval: self::interval($configuration, 'releaseRefreshInterval', $defaults->releaseRefreshInterval, self::MIN_RELEASE_REFRESH_INTERVAL, self::MAX_RELEASE_REFRESH_INTERVAL),
            majorRefreshInterval: self::interval($configuration, 'majorRefreshInterval', $defaults->majorRefreshInterval, self::MIN_MAJOR_REFRESH_INTERVAL, self::MAX_MAJOR_REFRESH_INTERVAL),
            retryInterval: self::interval($configuration, 'retryInterval', $defaults->retryInterval, self::MIN_RETRY_INTERVAL, self::MAX_RETRY_INTERVAL),
            fetchSupportedVersions: self::bool($configuration, 'fetchSupportedVersions', $defaults->fetchSupportedVersions),
            backendDisplay: $backendDisplay,
            showRemainingDays: self::bool($configuration, 'showRemainingDays', $defaults->showRemainingDays),
            headerForAllUsers: self::bool($configuration, 'headerForAllUsers', $defaults->headerForAllUsers),
            warningThresholdDays: self::positiveInt($configuration, 'warningThresholdDays', $defaults->warningThresholdDays, allowZero: true),
            upToDateText: self::text($configuration, 'upToDateText'),
            outdatedText: self::text($configuration, 'outdatedText'),
            remainingDaysText: self::text($configuration, 'remainingDaysText'),
            warningText: self::text($configuration, 'warningText'),
            eltsText: self::text($configuration, 'eltsText'),
            invalidSettings: $invalidSettings,
        );
    }

    public function showInHeader(): bool
    {
        return $this->backendDisplay === BackendDisplay::Header || $this->backendDisplay === BackendDisplay::Both;
    }

    public function showInDropdown(): bool
    {
        return $this->backendDisplay === BackendDisplay::Dropdown || $this->backendDisplay === BackendDisplay::Both;
    }

    public function isBelowWarningThreshold(int $remainingDays): bool
    {
        return $remainingDays <= $this->warningThresholdDays;
    }

    /**
     * HTTPS without credentials, as the URL is part of log and console messages. Without query and fragment, as the
     * endpoints are appended, and only printable ASCII: whitespace, control and bidirectional characters could forge
     * log entries. Internationalized domain names need their Punycode form.
     */
    private static function isSecureUrl(string $url): bool
    {
        if (preg_match('/[^\x21-\x7E]|[?#]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    /**
     * A path relative to the base URL, without parent directories.
     *
     * @param array<mixed> $configuration
     * @return string|null Null if the configured path is invalid
     */
    private static function endpoint(array $configuration, string $key, string $default, string $requiredPlaceholder = ''): ?string
    {
        $endpoint = ltrim(self::string($configuration, $key, $default), '/');
        $isValid = preg_match(self::ENDPOINT_PATTERN, $endpoint) === 1
            && preg_match('#(^|/)\.\.(/|$)#', $endpoint) !== 1
            && str_contains($endpoint, $requiredPlaceholder);
        return $isValid ? $endpoint : null;
    }

    /**
     * The lower limit keeps a frequently running scheduler task from flooding the API. Without an upper limit, a typo
     * could keep the data from being fetched again or marked as outdated.
     *
     * @param array<mixed> $configuration
     */
    private static function interval(array $configuration, string $key, int $default, int $min, int $max): int
    {
        return max($min, self::positiveInt($configuration, $key, $default, max: $max));
    }

    /**
     * Control characters would break the layout of the plain text email of the status report, bidirectional
     * controls could reorder the text. Texts that are invalid UTF-8 or too long fall back to the language file.
     *
     * @param array<mixed> $configuration
     */
    private static function text(array $configuration, string $key): string
    {
        $text = preg_replace(
            ['/[\p{Cc}\x{2028}\x{2029}]+/u', '/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '/ {2,}/'],
            [' ', '', ' '],
            self::string($configuration, $key, ''),
        );
        if (!is_string($text) || mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            return '';
        }
        return trim($text);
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
    private static function positiveInt(array $configuration, string $key, int $default, bool $allowZero = false, int $max = PHP_INT_MAX): int
    {
        $value = $configuration[$key] ?? null;
        if (!is_numeric($value)) {
            return $default;
        }
        // compared as float, as casting a number beyond the integer range to int is undefined
        $number = (float)$value;
        if ($number >= $max) {
            return $max;
        }
        if ($number < 0) {
            return $default;
        }
        $value = (int)$number;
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
