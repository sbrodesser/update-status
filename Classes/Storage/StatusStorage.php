<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Storage;

use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
use TYPO3\CMS\Core\Registry;

/**
 * @internal
 */
readonly class StatusStorage
{
    private const REGISTRY_NAMESPACE = 'update_status';
    private const MAJOR_VERSIONS = 'majorVersions';
    private const MAJOR_VERSIONS_FETCHED_AT = 'majorVersionsFetchedAt';
    private const LATEST_RELEASES = 'latestReleases';
    private const LATEST_RELEASES_FETCHED_AT = 'latestReleasesFetchedAt';
    private const INCLUDES_SUPPORTED_VERSIONS = 'includesSupportedVersions';
    private const INSTALLED_RELEASE = 'installedRelease';
    private const LAST_ERROR_AT = 'lastErrorAt';
    private const LAST_ERROR_MESSAGE = 'lastErrorMessage';
    private const SECURITY_RELEASE_CHECK = 'securityReleaseCheck';
    private const PAGE_CACHE_OUTDATED = 'pageCacheOutdated';

    public function __construct(
        private Registry $registry,
    ) {}

    /**
     * @param list<array<mixed>> $majorVersions Data for MajorVersionData::fromArray()
     */
    public function setMajorVersions(array $majorVersions, int $fetchedAt): void
    {
        $this->setPageData(self::MAJOR_VERSIONS, $majorVersions);
        $this->set(self::MAJOR_VERSIONS_FETCHED_AT, $fetchedAt);
    }

    /**
     * @return list<MajorVersionData>
     */
    public function getMajorVersions(): array
    {
        $majorVersions = [];
        foreach ($this->getArray(self::MAJOR_VERSIONS) as $data) {
            if (!is_array($data)) {
                continue;
            }
            try {
                $majorVersions[] = MajorVersionData::fromArray($data);
            } catch (\Exception) {
                continue;
            }
        }
        return $majorVersions;
    }

    public function getMajorVersion(string $key): ?MajorVersionData
    {
        foreach ($this->getMajorVersions() as $majorVersion) {
            if ($majorVersion->key === $key) {
                return $majorVersion;
            }
        }
        return null;
    }

    public function getMajorVersionsFetchedAt(): int
    {
        return $this->getInt(self::MAJOR_VERSIONS_FETCHED_AT);
    }

    /**
     * @param array<array-key, array<mixed>> $latestReleases Data for Release::fromArray() by major version key (numeric keys become int)
     */
    public function setLatestReleases(
        array $latestReleases,
        string $installedVersion,
        int $fetchedAt,
        bool $includesSupportedVersions = false,
    ): void {
        $this->setPageData(self::LATEST_RELEASES, $latestReleases);
        $this->setPageData(self::INSTALLED_RELEASE, ['version' => $installedVersion]);
        $this->set(self::INCLUDES_SUPPORTED_VERSIONS, $includesSupportedVersions);
        $this->set(self::LATEST_RELEASES_FETCHED_AT, $fetchedAt);
    }

    /**
     * @return array<array-key, Release> By major version key (numeric keys become int)
     */
    public function getLatestReleases(): array
    {
        $latestReleases = [];
        foreach ($this->getArray(self::LATEST_RELEASES) as $majorVersionKey => $data) {
            if (!is_array($data)) {
                continue;
            }
            try {
                $latestReleases[$majorVersionKey] = Release::fromArray($data);
            } catch (\Exception) {
                continue;
            }
        }
        return $latestReleases;
    }

    public function getLatestRelease(string $majorVersionKey): ?Release
    {
        return $this->getLatestReleases()[$majorVersionKey] ?? null;
    }

    public function getLatestReleasesFetchedAt(): int
    {
        return $this->getInt(self::LATEST_RELEASES_FETCHED_AT);
    }

    /**
     * Whether the latest releases were fetched with "fetchSupportedVersions" enabled.
     */
    public function includesSupportedVersions(): bool
    {
        return $this->getBool(self::INCLUDES_SUPPORTED_VERSIONS);
    }

    /**
     * Whether the latest releases were fetched for this version, so an update of TYPO3 fetches them again.
     */
    public function hasReleaseInformation(string $version): bool
    {
        $installedRelease = $this->getArray(self::INSTALLED_RELEASE);
        return ($installedRelease['version'] ?? null) === $version;
    }

    public function setSecurityReleaseCheck(SecurityReleaseCheck $check): void
    {
        $this->setPageData(self::SECURITY_RELEASE_CHECK, $check->toArray());
    }

    public function getSecurityReleaseCheck(): ?SecurityReleaseCheck
    {
        $data = $this->getArray(self::SECURITY_RELEASE_CHECK);
        if ($data === []) {
            return null;
        }
        try {
            return SecurityReleaseCheck::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Whether data that pages can show changed since the last flush of their cache.
     */
    public function isPageCacheOutdated(): bool
    {
        return $this->getBool(self::PAGE_CACHE_OUTDATED);
    }

    public function markPageCacheAsFlushed(): void
    {
        $this->set(self::PAGE_CACHE_OUTDATED, false);
    }

    /**
     * Stores the attempt as failed until clearError() is called, so errors that can't be caught (e.g. the memory
     * limit) count as well.
     */
    public function startAttempt(int $timestamp): void
    {
        $this->setLastErrorAt($timestamp);
        $this->setLastErrorMessage('');
    }

    public function clearError(): void
    {
        $this->setLastErrorAt(0);
        $this->setLastErrorMessage('');
    }

    public function setLastErrorAt(int $timestamp): void
    {
        $this->set(self::LAST_ERROR_AT, $timestamp);
    }

    public function getLastErrorAt(): int
    {
        return $this->getInt(self::LAST_ERROR_AT);
    }

    public function setLastErrorMessage(string $message): void
    {
        $this->set(self::LAST_ERROR_MESSAGE, $message);
    }

    public function getLastErrorMessage(): string
    {
        $message = $this->registry->get(self::REGISTRY_NAMESPACE, self::LAST_ERROR_MESSAGE);
        return is_string($message) ? $message : '';
    }

    /**
     * Marks the page cache as outdated first, so the flush is not lost if the process is terminated afterwards.
     */
    private function setPageData(string $key, mixed $value): void
    {
        if ($this->registry->get(self::REGISTRY_NAMESPACE, $key) !== $value) {
            $this->set(self::PAGE_CACHE_OUTDATED, true);
        }
        $this->set($key, $value);
    }

    private function set(string $key, mixed $value): void
    {
        $this->registry->set(self::REGISTRY_NAMESPACE, $key, $value);
    }

    /**
     * @return array<mixed>
     */
    private function getArray(string $key): array
    {
        $value = $this->registry->get(self::REGISTRY_NAMESPACE, $key, []);
        return is_array($value) ? $value : [];
    }

    private function getInt(string $key): int
    {
        $value = $this->registry->get(self::REGISTRY_NAMESPACE, $key, 0);
        return is_int($value) ? $value : 0;
    }

    private function getBool(string $key): bool
    {
        return $this->registry->get(self::REGISTRY_NAMESPACE, $key) === true;
    }
}
