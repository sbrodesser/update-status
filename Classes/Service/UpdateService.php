<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Service;

use Psr\Log\LoggerInterface;
use Sbrodesser\UpdateStatus\Api\Typo3ApiClient;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\Exception\LockCreateException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;

/**
 * @internal
 */
class UpdateService
{
    private const LOCK_ID = 'update_status_update';
    private const MAX_MAJOR_VERSIONS = 10;

    public function __construct(
        private readonly Typo3ApiClient $apiClient,
        private readonly StatusStorage $storage,
        private readonly StatusCalculator $calculator,
        private readonly ExtensionSettings $settings,
        private readonly Typo3Version $typo3Version,
        private readonly Context $context,
        private readonly LockFactory $lockFactory,
        private readonly LoggerInterface $logger,
        private readonly CacheManager $cacheManager,
        private readonly float $maxDuration = 10.0,
    ) {}

    /**
     * @throws ApiException
     * @throws LockCreateException
     */
    public function update(bool $force = false): UpdateResult
    {
        $now = $this->now();
        $updateMajorVersions = $force || $this->isMajorVersionDataStale($now);
        if (!$updateMajorVersions && !$this->isReleaseDataStale($now)) {
            return UpdateResult::Current;
        }
        $lastErrorAt = $this->storage->getLastErrorAt();
        $isWaitingForRetry = $lastErrorAt > 0 && $now->getTimestamp() - $lastErrorAt < $this->settings->retryInterval;
        if (!$force && $isWaitingForRetry) {
            return UpdateResult::WaitingForRetry;
        }

        // Set in advance, so errors that can't be caught here (e.g. the memory limit) wait for the retry interval as well
        $this->storage->setLastErrorAt($now->getTimestamp());
        $lockMode = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $locker = $this->lockFactory->createLocker(self::LOCK_ID, $lockMode);
        try {
            if (!$locker->acquire($lockMode)) {
                return UpdateResult::Locked;
            }
        } catch (LockAcquireWouldBlockException) {
            return UpdateResult::Locked;
        }

        $startedAt = microtime(true);
        $changed = false;
        try {
            if ($updateMajorVersions) {
                $changed = $this->fetchMajorVersions($now);
            }
            $changed = $this->fetchLatestReleases($now, $startedAt, $force) || $changed;
            $this->storage->setLastErrorAt(0);
            return UpdateResult::Updated;
        } catch (ApiException $exception) {
            $logContext = ['message' => $exception->getMessage(), 'exception' => $exception];
            $this->logger->warning('Updating TYPO3 release data failed: {message}', $logContext);
            throw $exception;
        } finally {
            $locker->release();
            // The major versions can be stored even if fetching the latest releases failed
            if ($changed) {
                $this->cacheManager->flushCachesInGroupByTag('pages', VersionService::CACHE_TAG);
            }
        }
    }

    /**
     * @return bool Whether the stored major versions changed
     * @throws ApiException
     */
    private function fetchMajorVersions(\DateTimeImmutable $now): bool
    {
        $majorVersions = [];
        foreach ($this->apiClient->fetchMajorVersions() as $rawMajorVersion) {
            $createMajorVersion = static fn(): MajorVersionData => MajorVersionData::fromArray($rawMajorVersion);
            $majorVersions[] = $this->assertValid($createMajorVersion)->toArray();
        }
        return $this->storage->setMajorVersions($majorVersions, $now->getTimestamp());
    }

    /**
     * @return bool Whether the stored releases changed
     * @throws ApiException
     */
    private function fetchLatestReleases(\DateTimeImmutable $now, float $startedAt, bool $force): bool
    {
        $installedVersion = $this->typo3Version->getVersion();
        $installedMajorVersionKey = $this->calculator->majorKey($installedVersion);
        $majorVersionKeys = [$installedMajorVersionKey];
        $latestReleases = [];
        $majorVersions = $this->settings->fetchSupportedVersions ? $this->storage->getMajorVersions() : [];
        foreach ($majorVersions as $majorVersion) {
            if (!$majorVersion->isLts()) {
                continue;
            }
            if ($this->calculator->isSupported($majorVersion, true, $now)) {
                $majorVersionKeys[] = $majorVersion->key;
                continue;
            }
            // There are no new releases after the end of support, so the stored one stays the latest
            $storedRelease = $this->storage->getLatestRelease($majorVersion->key);
            if ($storedRelease instanceof Release) {
                $latestReleases[$majorVersion->key] = $storedRelease->toArray();
            }
        }

        $latestInstalledMajorRelease = null;
        $majorVersionKeys = array_slice(array_unique($majorVersionKeys), 0, self::MAX_MAJOR_VERSIONS);
        foreach ($majorVersionKeys as $majorVersionKey) {
            $this->assertWithinMaxDuration($startedAt);
            $rawRelease = $this->apiClient->fetchLatestRelease($majorVersionKey);
            if ($rawRelease === null) {
                continue;
            }
            $release = $this->createRelease($rawRelease, $majorVersionKey);
            $latestReleases[$majorVersionKey] = $release->toArray();
            if ($majorVersionKey === $installedMajorVersionKey) {
                $latestInstalledMajorRelease = $release;
            }
        }

        $installedVersionIsElts = $this->isInstalledVersionElts($installedVersion, $latestInstalledMajorRelease, $startedAt, $force);
        return $this->storage->setLatestReleases(
            $latestReleases,
            $installedVersion,
            $installedVersionIsElts,
            $now->getTimestamp(),
            $this->settings->fetchSupportedVersions,
        );
    }

    /**
     * Only asks the API if the latest release does not answer it: All releases before a regular one are regular as well.
     *
     * @throws ApiException
     */
    private function isInstalledVersionElts(string $installedVersion, ?Release $latestRelease, float $startedAt, bool $force): bool
    {
        if ($this->calculator->isDevelopmentVersion($installedVersion)) {
            return false;
        }
        if ($latestRelease instanceof Release) {
            $comparison = version_compare($installedVersion, $latestRelease->version);
            if ($comparison === 0 || ($comparison < 0 && !$latestRelease->isElts)) {
                return $latestRelease->isElts;
            }
        }
        if (!$force && $this->storage->hasReleaseInformation($installedVersion)) {
            return $this->storage->isEltsRelease($installedVersion);
        }

        $this->assertWithinMaxDuration($startedAt);
        $rawRelease = $this->apiClient->fetchRelease($installedVersion);
        $majorVersionKey = $this->calculator->majorKey($installedVersion);
        return $rawRelease !== null && $this->createRelease($rawRelease, $majorVersionKey)->isElts;
    }

    /**
     * Checked before each request, so the last one can exceed the limit by its own timeout.
     *
     * @throws ApiException
     */
    private function assertWithinMaxDuration(float $startedAt): void
    {
        if (microtime(true) - $startedAt > $this->maxDuration) {
            throw new ApiException(sprintf('Requests took longer than %d seconds.', $this->maxDuration), 1796299207);
        }
    }

    /**
     * @param array<mixed> $rawRelease
     * @throws ApiException
     */
    private function createRelease(array $rawRelease, string $majorVersionKey): Release
    {
        $createRelease = static fn(): Release => Release::fromArray($rawRelease);
        $release = $this->assertValid($createRelease);
        if ($this->calculator->majorKey($release->version) !== $majorVersionKey) {
            $message = sprintf('Unexpected API response: Release does not belong to TYPO3 %s.', $majorVersionKey);
            throw new ApiException($message, 1796299202);
        }
        return $release;
    }

    /**
     * @template T of object
     * @param \Closure(): T $factory
     * @return T
     */
    private function assertValid(\Closure $factory): object
    {
        try {
            return $factory();
        } catch (\Exception $exception) {
            throw new ApiException('Unexpected API response: ' . $exception->getMessage(), 1764504106, $exception);
        }
    }

    private function isMajorVersionDataStale(\DateTimeImmutable $now): bool
    {
        $age = $now->getTimestamp() - $this->storage->getMajorVersionsFetchedAt();
        if ($age >= $this->settings->majorRefreshInterval) {
            return true;
        }
        // e.g. after a TYPO3 major upgrade; the retry interval keeps unknown (development) majors from fetching on every call
        $installedVersion = $this->typo3Version->getVersion();
        $installedMajorVersion = $this->calculator->majorKey($installedVersion);
        $isInstalledMajorVersionKnown = $this->storage->getMajorVersion($installedMajorVersion) instanceof MajorVersionData;
        return !$isInstalledMajorVersionKnown && $age >= $this->settings->retryInterval;
    }

    private function isReleaseDataStale(\DateTimeImmutable $now): bool
    {
        $age = $now->getTimestamp() - $this->storage->getLatestReleasesFetchedAt();
        $installedVersion = $this->typo3Version->getVersion();
        return $age >= $this->settings->releaseRefreshInterval
            || !$this->storage->hasReleaseInformation($installedVersion)
            || $this->storage->includesSupportedVersions() !== $this->settings->fetchSupportedVersions;
    }

    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');
        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
