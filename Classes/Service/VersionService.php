<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Service;

use Psr\Http\Message\ServerRequestInterface;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersion;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersion;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;

/**
 * Releases and support periods of TYPO3 for other extensions. Only reads stored data, never sends requests.
 *
 * @api
 */
class VersionService
{
    /**
     * Page cache entries with this tag are flushed when new data is fetched.
     *
     * @internal
     */
    public const CACHE_TAG = 'update_status';

    /**
     * Up to TYPO3 6.2, get.typo3.org lists each minor version as a major version.
     */
    private const OLDEST_MAJOR_VERSION = 7;

    public function __construct(
        private readonly StatusStorage $storage,
        private readonly StatusCalculator $calculator,
        private readonly StatusProvider $statusProvider,
    ) {}

    /**
     * Null for development versions and as long as no data has been fetched.
     *
     * @throws AspectNotFoundException
     */
    public function getInstalledVersion(): ?InstalledVersion
    {
        $status = $this->statusProvider->getInstalledVersionStatus();
        if (!$status instanceof InstalledVersionStatus) {
            return null;
        }
        $isUpToDate = $status->isUpToDate();
        if ($isUpToDate === true && $status->outdatedCheckAt instanceof \DateTimeImmutable) {
            $isUpToDate = null;
        }
        $supportEnd = $status->supportEnd;

        return new InstalledVersion(
            $status->installedVersion,
            $status->latestRelease?->version,
            $isUpToDate,
            $supportEnd instanceof \DateTimeImmutable ? $this->calculator->supportPeriod($supportEnd, $this->statusProvider->today()) : null,
        );
    }

    /**
     * All major versions since TYPO3 7, newest first, including those without support.
     *
     * @return list<MajorVersion>
     * @throws AspectNotFoundException
     */
    public function getMajorVersions(): array
    {
        $today = $this->statusProvider->today();
        $majorVersions = [];
        foreach ($this->storage->getMajorVersions() as $data) {
            $number = (int)$data->key;
            if ($number < self::OLDEST_MAJOR_VERSION) {
                continue;
            }
            $eltsUntil = $data->eltsUntil;
            $majorVersions[] = new MajorVersion(
                $number,
                $data->title,
                $data->ltsVersion,
                $this->calculator->supportPeriod($data->maintainedUntil, $today),
                $eltsUntil instanceof \DateTimeImmutable ? $this->calculator->supportPeriod($eltsUntil, $today) : null,
            );
        }
        usort($majorVersions, static fn(MajorVersion $a, MajorVersion $b): int => $b->number <=> $a->number);
        return $majorVersions;
    }

    /**
     * Latest releases by major version, newest first, e.g. [14 => '14.3.12'].
     * Contains only the installed major version, unless "fetchSupportedVersions" is enabled in the extension configuration.
     *
     * @return array<int, string>
     */
    public function getLatestReleases(): array
    {
        $latestReleases = [];
        foreach ($this->storage->getLatestReleases() as $majorVersion => $release) {
            $latestReleases[(int)$majorVersion] = $release->version;
        }
        krsort($latestReleases);
        return $latestReleases;
    }

    /**
     * Lets the page cache expire at midnight, when the remaining days change, and flushes it when new data is fetched.
     * Call it while rendering cached frontend output that shows data of this service, even if there is no data yet.
     *
     * @throws AspectNotFoundException
     */
    public function registerPageCache(ServerRequestInterface $request): void
    {
        $cacheDataCollector = $request->getAttribute('frontend.cache.collector');
        if (!$cacheDataCollector instanceof CacheDataCollector) {
            return;
        }
        $now = $this->statusProvider->today();
        $lifetime = max(1, $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp());
        $cacheDataCollector->restrictMaximumLifetime($lifetime);
        $cacheDataCollector->addCacheTags(new CacheTag(self::CACHE_TAG, $lifetime));
    }
}
