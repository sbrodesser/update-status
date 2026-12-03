<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Storage;

use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use TYPO3\CMS\Core\Registry;

/**
 * @internal
 */
class StatusStorage
{
    private const MAJOR_VERSIONS = 'majorVersions';
    private const MAJOR_VERSIONS_FETCHED_AT = 'majorVersionsFetchedAt';
    private const LATEST_RELEASES = 'latestReleases';
    private const LATEST_RELEASES_FETCHED_AT = 'latestReleasesFetchedAt';
    private const INCLUDES_SUPPORTED_VERSIONS = 'includesSupportedVersions';
    private const INSTALLED_RELEASE = 'installedRelease';
    private const LAST_ERROR_AT = 'lastErrorAt';

    public function __construct(
        private readonly Registry $registry,
    ) {}

    /**
     * @param list<array<mixed>> $majorVersions Data for MajorVersionData::fromArray()
     * @return bool Whether the stored major versions changed
     */
    public function setMajorVersions(array $majorVersions, int $fetchedAt): bool
    {
        $changed = $this->set(self::MAJOR_VERSIONS, $majorVersions);
        $this->set(self::MAJOR_VERSIONS_FETCHED_AT, $fetchedAt);
        return $changed;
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
     * @return bool Whether the stored latest releases or the installed release changed
     */
    public function setLatestReleases(
        array $latestReleases,
        string $installedVersion,
        bool $installedVersionIsElts,
        int $fetchedAt,
        bool $includesSupportedVersions = false,
    ): bool {
        $releasesChanged = $this->set(self::LATEST_RELEASES, $latestReleases);
        $installedReleaseChanged = $this->set(self::INSTALLED_RELEASE, ['version' => $installedVersion, 'elts' => $installedVersionIsElts]);
        $this->set(self::INCLUDES_SUPPORTED_VERSIONS, $includesSupportedVersions);
        $this->set(self::LATEST_RELEASES_FETCHED_AT, $fetchedAt);
        return $releasesChanged || $installedReleaseChanged;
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
        return $this->registry->get(ExtensionSettings::EXTENSION_KEY, self::INCLUDES_SUPPORTED_VERSIONS) === true;
    }

    /**
     * Only answers for the version the data was fetched for, so an update of TYPO3 is not mistaken for ELTS.
     */
    public function isEltsRelease(string $version): bool
    {
        $installedRelease = $this->getArray(self::INSTALLED_RELEASE);
        $isSameVersion = ($installedRelease['version'] ?? null) === $version;
        return $isSameVersion && ($installedRelease['elts'] ?? false) === true;
    }

    public function hasReleaseInformation(string $version): bool
    {
        $installedRelease = $this->getArray(self::INSTALLED_RELEASE);
        return ($installedRelease['version'] ?? null) === $version;
    }

    public function setLastErrorAt(int $timestamp): void
    {
        $this->set(self::LAST_ERROR_AT, $timestamp);
    }

    public function getLastErrorAt(): int
    {
        return $this->getInt(self::LAST_ERROR_AT);
    }

    /**
     * @return bool Whether the value differs from the stored one
     */
    private function set(string $key, mixed $value): bool
    {
        $changed = $this->registry->get(ExtensionSettings::EXTENSION_KEY, $key) !== $value;
        $this->registry->set(ExtensionSettings::EXTENSION_KEY, $key, $value);
        return $changed;
    }

    /**
     * @return array<mixed>
     */
    private function getArray(string $key): array
    {
        $value = $this->registry->get(ExtensionSettings::EXTENSION_KEY, $key, []);
        return is_array($value) ? $value : [];
    }

    private function getInt(string $key): int
    {
        $value = $this->registry->get(ExtensionSettings::EXTENSION_KEY, $key, 0);
        return is_int($value) ? $value : 0;
    }
}
