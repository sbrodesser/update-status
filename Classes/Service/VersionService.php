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
use Sbrodesser\UpdateStatus\Domain\Dto\ReleaseState;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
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

    public function __construct(
        private readonly StatusStorage $storage,
        private readonly StatusCalculator $calculator,
        private readonly StatusProvider $statusProvider,
        private readonly Context $context,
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
        $isUpToDate = match ($status->releaseState()) {
            ReleaseState::UpToDate, ReleaseState::UpToDateWithoutSupport => true,
            ReleaseState::Outdated, ReleaseState::OutdatedWithoutSecurityFixes => false,
            // A known update stays missing, whatever has been published since an outdated check
            ReleaseState::Unverified => $status->isUpToDate() === false ? false : null,
            ReleaseState::Unknown => null,
        };
        // A security release may have been published since an outdated check
        $isMissingSecurityFixes = $status->outdatedCheckAt instanceof \DateTimeImmutable && $status->isMissingSecurityFixes === false
            ? null
            : $status->isMissingSecurityFixes;
        $supportEnd = $status->supportEnd;

        return new InstalledVersion(
            $status->installedVersion,
            $status->latestRelease?->version,
            $isUpToDate,
            $supportEnd instanceof \DateTimeImmutable ? $this->calculator->supportPeriod($supportEnd, $this->now()) : null,
            $isMissingSecurityFixes,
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
        $today = $this->now();
        $majorVersions = [];
        foreach ($this->storage->getMajorVersions() as $data) {
            $number = (int)$data->key;
            if ($number < StatusCalculator::FIRST_MAJOR_WITHOUT_MINOR_IN_KEY) {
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
        $now = $this->now();
        $lifetime = max(1, $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp());
        $cacheDataCollector->restrictMaximumLifetime($lifetime);
        $cacheDataCollector->addCacheTags(new CacheTag(self::CACHE_TAG, $lifetime));
    }

    /**
     * @throws AspectNotFoundException
     */
    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');
        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
