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
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Exception\ReleaseNotFoundException;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\Exception\LockCreateException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;

/**
 * @internal
 */
readonly class UpdateService
{
    private const LOCK_ID = 'update_status_update';
    private const MAX_RELEASE_REQUESTS = 10;
    /**
     * get.typo3.org lists about 25 major versions. The stored list is parsed on each backend request.
     */
    private const MAX_MAJOR_VERSIONS_IN_RESPONSE = 100;
    private const RETRY_INTERVAL_WITHOUT_DATA = 300;
    private const INTERVAL_TOLERANCE = 60;
    private const MAX_ERROR_MESSAGE_LENGTH = 500;

    public function __construct(
        private Typo3ApiClient $apiClient,
        private StatusStorage $storage,
        private StatusCalculator $calculator,
        private ExtensionSettings $settings,
        private Typo3Version $typo3Version,
        private Context $context,
        private LockFactory $lockFactory,
        private LoggerInterface $logger,
        private CacheManager $cacheManager,
        private float $maxDuration = 30.0,
    ) {}

    /**
     * @throws ApiException
     * @throws LockCreateException
     */
    public function update(bool $force = false): UpdateResult
    {
        $now = $this->now();
        $updateMajorVersions = $force || $this->isMajorVersionDataStale($now);
        $isCurrent = !$updateMajorVersions && !$this->isReleaseDataStale($now);
        if ($isCurrent && $this->storage->getLastErrorAt() === 0 && !$this->storage->isPageCacheOutdated()) {
            return UpdateResult::Current;
        }

        // Acquired before using the stored error, as a running update is stored as failed until it succeeds
        $locker = $this->acquireLock();
        if (!$locker instanceof LockingStrategyInterface) {
            return UpdateResult::Locked;
        }

        try {
            if ($isCurrent) {
                // e.g. after a failed update with --force
                $this->storage->clearError();
                return UpdateResult::Current;
            }
            if (!$force && $this->isWaitingForRetry($now)) {
                return UpdateResult::WaitingForRetry;
            }
            $this->fetchData($updateMajorVersions, $now);
            return UpdateResult::Updated;
        } finally {
            try {
                $this->flushOutdatedPageCache();
            } finally {
                $locker->release();
            }
        }
    }

    /**
     * @throws ApiException
     */
    private function fetchData(bool $updateMajorVersions, \DateTimeImmutable $now): void
    {
        $startedAt = microtime(true);
        $this->storage->startAttempt($now->getTimestamp());
        try {
            // The installed major version comes first, so no error of the other requests hides an available update
            $installedRelease = null;
            $error = null;
            try {
                $installedRelease = $this->requestLatestRelease($this->installedMajorKey());
                if ($installedRelease instanceof Release) {
                    $this->storeInstalledRelease($installedRelease, $now);
                }
                $this->fetchLatestSecurityRelease($startedAt);
            } catch (ApiException $exception) {
                $error = $exception;
            }
            if ($updateMajorVersions) {
                try {
                    $this->fetchMajorVersions($now, $startedAt);
                } catch (ApiException $exception) {
                    $error ??= $exception;
                }
            }
            if ($error instanceof ApiException) {
                throw $error;
            }
            $this->fetchLatestReleases($installedRelease, $now, $startedAt);
            $this->storage->clearError();
        } catch (ApiException $exception) {
            $this->storage->setLastErrorMessage($this->shortenErrorMessage($exception->getMessage()));
            $logContext = ['message' => $exception->getMessage(), 'exception' => $exception];
            $this->logger->warning('Updating TYPO3 release data failed: {message}', $logContext);
            throw $exception;
        }
    }

    /**
     * Data can be stored even if one of the requests failed. A failed flush is repeated by the next run.
     */
    private function flushOutdatedPageCache(): void
    {
        if ($this->storage->isPageCacheOutdated()) {
            $this->cacheManager->flushCachesInGroupByTag('pages', VersionService::CACHE_TAG);
            $this->storage->markPageCacheAsFlushed();
        }
    }

    /**
     * The message can contain parts of the response. It is shown in the status report and sent in its plain text email.
     */
    private function shortenErrorMessage(string $message): string
    {
        $message = (string)preg_replace('/\p{Cc}+/u', ' ', mb_scrub($message, 'UTF-8'));
        return mb_substr($message, 0, self::MAX_ERROR_MESSAGE_LENGTH, 'UTF-8');
    }

    /**
     * @return LockingStrategyInterface|null The acquired lock, null if another process holds it
     * @throws LockCreateException
     */
    private function acquireLock(): ?LockingStrategyInterface
    {
        $lockMode = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $locker = $this->lockFactory->createLocker(self::LOCK_ID, $lockMode);
        try {
            return $locker->acquire($lockMode) ? $locker : null;
        } catch (LockAcquireWouldBlockException) {
            return null;
        }
    }

    /**
     * @throws ApiException
     */
    private function fetchMajorVersions(\DateTimeImmutable $now, float $startedAt): void
    {
        $this->assertWithinMaxDuration($startedAt);
        $rawMajorVersions = $this->apiClient->fetchMajorVersions();
        if (count($rawMajorVersions) > self::MAX_MAJOR_VERSIONS_IN_RESPONSE) {
            $message = sprintf('Unexpected API response: More than %d major versions.', self::MAX_MAJOR_VERSIONS_IN_RESPONSE);
            throw new ApiException($message, 1796299211);
        }
        $majorVersions = [];
        foreach ($rawMajorVersions as $rawMajorVersion) {
            $majorVersion = $this->parseApiData(static fn(): MajorVersionData => MajorVersionData::fromArray($rawMajorVersion));
            if (isset($majorVersions[$majorVersion->key])) {
                throw new ApiException(sprintf('Unexpected API response: TYPO3 %s is listed twice.', $majorVersion->key), 1796299210);
            }
            $majorVersions[$majorVersion->key] = $majorVersion->toArray();
        }
        $this->storage->setMajorVersions(array_values($majorVersions), $now->getTimestamp());
    }

    /**
     * @return Release|ReleaseNotFoundException|null Null if the endpoint lists no release for the major version
     * @throws ApiException
     */
    private function requestLatestRelease(string $majorVersionKey): Release|ReleaseNotFoundException|null
    {
        try {
            $rawRelease = $this->apiClient->fetchLatestRelease($majorVersionKey);
        } catch (ReleaseNotFoundException $exception) {
            return $exception;
        }
        return $rawRelease !== null ? $this->createRelease($rawRelease, $majorVersionKey) : null;
    }

    /**
     * Stored without "includesSupportedVersions", so the releases of the other major versions are fetched by the next
     * run if their requests fail. Until then, their stored releases are kept.
     */
    private function storeInstalledRelease(Release $release, \DateTimeImmutable $now): void
    {
        $latestReleases = $this->settings->fetchSupportedVersions
            ? array_map(static fn(Release $storedRelease): array => $storedRelease->toArray(), $this->storage->getLatestReleases())
            : [];
        $latestReleases[$this->installedMajorKey()] = $release->toArray();
        $this->storage->setLatestReleases($latestReleases, $this->typo3Version->getVersion(), $now->getTimestamp());
    }

    /**
     * @param Release|ReleaseNotFoundException|null $installedRelease Result of the request for the installed major version
     * @throws ApiException
     */
    private function fetchLatestReleases(Release|ReleaseNotFoundException|null $installedRelease, \DateTimeImmutable $now, float $startedAt): void
    {
        $ltsMajorVersions = $this->storedLtsMajorVersions();
        $latestReleases = $this->storedReleasesOfUnsupportedVersions($ltsMajorVersions, $now);
        $majorVersionKeys = $this->majorVersionKeysToFetch($ltsMajorVersions, $now);
        $notFoundMajorVersionKeys = [];
        foreach ($majorVersionKeys as $majorVersionKey) {
            if ($majorVersionKey === $this->installedMajorKey()) {
                $release = $installedRelease;
            } else {
                $this->assertWithinMaxDuration($startedAt);
                $release = $this->requestLatestRelease($majorVersionKey);
            }
            if ($release instanceof ReleaseNotFoundException) {
                $notFoundMajorVersionKeys[] = $majorVersionKey;
                continue;
            }
            if (!$release instanceof Release) {
                $this->assertNoStoredRelease($majorVersionKey);
                continue;
            }
            $latestReleases[$majorVersionKey] = $release->toArray();
        }
        $this->assertLatestReleaseEndpointExists($majorVersionKeys, $notFoundMajorVersionKeys);
        array_walk($notFoundMajorVersionKeys, $this->assertNoStoredRelease(...));

        $this->storage->setLatestReleases(
            $latestReleases,
            $this->typo3Version->getVersion(),
            $now->getTimestamp(),
            $this->settings->fetchSupportedVersions,
        );
    }

    /**
     * Only needed for an update of the installed version that is not a security release itself. Fetched together with
     * each latest release, as the type of an earlier release can be corrected afterwards. Fetching all releases instead
     * would transfer far more data every day.
     *
     * @throws ApiException
     */
    private function fetchLatestSecurityRelease(float $startedAt): void
    {
        $latestRelease = $this->updateThatIsNoSecurityRelease();
        if (!$latestRelease instanceof Release) {
            return;
        }
        $majorVersionKey = $this->installedMajorKey();
        $this->assertWithinMaxDuration($startedAt);
        try {
            $rawRelease = $this->apiClient->fetchLatestSecurityRelease($majorVersionKey);
        } catch (ReleaseNotFoundException $exception) {
            $message = sprintf('Unexpected API response: The latest security release of TYPO3 %s returned HTTP 404.', $majorVersionKey);
            throw new ApiException($message, 1796939686, $exception);
        }
        $securityVersion = $rawRelease !== null ? $this->createRelease($rawRelease, $majorVersionKey)->version : null;
        $previousCheck = $this->storage->getSecurityReleaseCheck();
        if ($securityVersion === null && $previousCheck?->majorVersionKey === $majorVersionKey && $previousCheck->securityVersion !== null) {
            $message = sprintf('Unexpected API response: No security release of TYPO3 %s, although one is stored.', $majorVersionKey);
            throw new ApiException($message, 1798200003);
        }

        $this->storage->setSecurityReleaseCheck(new SecurityReleaseCheck($majorVersionKey, $latestRelease->version, $securityVersion));
    }

    /**
     * The stored latest release of the installed major version, if it is an update, but no security release itself.
     */
    private function updateThatIsNoSecurityRelease(): ?Release
    {
        $latestRelease = $this->storage->getLatestRelease($this->installedMajorKey());
        if (!$latestRelease instanceof Release
            || $latestRelease->isSecurityRelease === true
            || version_compare($this->typo3Version->getVersion(), $latestRelease->version, '>=')
        ) {
            return null;
        }
        return $latestRelease;
    }

    private function isSecurityReleaseCheckMissing(): bool
    {
        $latestRelease = $this->updateThatIsNoSecurityRelease();
        return $latestRelease instanceof Release
            && $this->storage->getSecurityReleaseCheck()?->isFor($this->installedMajorKey(), $latestRelease->version) !== true;
    }

    /**
     * A major version does not lose its releases. Keeping the stored release without an error would hide that the
     * data is no longer verified, removing it would hide the release state.
     *
     * @throws ApiException
     */
    private function assertNoStoredRelease(string $majorVersionKey): void
    {
        if ($this->storage->getLatestRelease($majorVersionKey) instanceof Release) {
            $message = sprintf('Unexpected API response: No latest release of TYPO3 %s, although one is stored.', $majorVersionKey);
            throw new ApiException($message, 1796980001);
        }
    }

    /**
     * A major version that is not listed yet, e.g. an installed development version, has no release. If the endpoint
     * answers HTTP 404 for all requested major versions, including listed ones, the API has changed.
     *
     * @param list<string> $majorVersionKeys
     * @param list<string> $notFoundMajorVersionKeys
     * @throws ApiException
     */
    private function assertLatestReleaseEndpointExists(array $majorVersionKeys, array $notFoundMajorVersionKeys): void
    {
        if ($notFoundMajorVersionKeys !== $majorVersionKeys) {
            return;
        }
        $listedMajorVersionKeys = array_filter(
            $notFoundMajorVersionKeys,
            fn(string $majorVersionKey): bool => $this->storage->getMajorVersion($majorVersionKey) instanceof MajorVersionData,
        );
        if ($listedMajorVersionKeys === []) {
            return;
        }
        $message = sprintf(
            'Unexpected API response: The latest release of TYPO3 %s returned HTTP 404, although the major version is listed.',
            implode(', ', $listedMajorVersionKeys),
        );
        throw new ApiException($message, 1796299212);
    }

    /**
     * Only LTS versions are fetched in addition to the installed major version, and only if enabled.
     *
     * @return list<MajorVersionData>
     */
    private function storedLtsMajorVersions(): array
    {
        if (!$this->settings->fetchSupportedVersions) {
            return [];
        }
        return array_values(array_filter(
            $this->storage->getMajorVersions(),
            static fn(MajorVersionData $majorVersion): bool => $majorVersion->isLts(),
        ));
    }

    /**
     * There are no new releases after the end of support, so the stored ones stay the latest.
     *
     * @param list<MajorVersionData> $ltsMajorVersions
     * @return array<string, array<string, mixed>>
     */
    private function storedReleasesOfUnsupportedVersions(array $ltsMajorVersions, \DateTimeImmutable $now): array
    {
        $releases = [];
        foreach ($ltsMajorVersions as $majorVersion) {
            if ($this->calculator->isSupported($majorVersion, $now)) {
                continue;
            }
            $storedRelease = $this->storage->getLatestRelease($majorVersion->key);
            if ($storedRelease instanceof Release) {
                $releases[$majorVersion->key] = $storedRelease->toArray();
            }
        }
        return $releases;
    }

    /**
     * The installed major version and the supported LTS versions.
     *
     * @param list<MajorVersionData> $ltsMajorVersions
     * @return list<string>
     */
    private function majorVersionKeysToFetch(array $ltsMajorVersions, \DateTimeImmutable $now): array
    {
        $majorVersionKeys = [$this->installedMajorKey()];
        foreach ($ltsMajorVersions as $majorVersion) {
            if ($this->calculator->isSupported($majorVersion, $now)) {
                $majorVersionKeys[] = $majorVersion->key;
            }
        }
        return array_slice(array_values(array_unique($majorVersionKeys)), 0, self::MAX_RELEASE_REQUESTS);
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
        $release = $this->parseApiData(static fn(): Release => Release::fromArray($rawRelease));
        if ($this->calculator->majorKey($release->version) !== $majorVersionKey) {
            $message = sprintf('Unexpected API response: Release does not belong to TYPO3 %s.', $majorVersionKey);
            throw new ApiException($message, 1796299202);
        }
        return $release;
    }

    /**
     * Turns any exception of the factory, e.g. for a missing or invalid value, into an ApiException.
     *
     * @template T of object
     * @param \Closure(): T $factory
     * @return T
     * @throws ApiException
     */
    private function parseApiData(\Closure $factory): object
    {
        try {
            return $factory();
        } catch (\Exception $exception) {
            throw new ApiException('Unexpected API response: ' . $exception->getMessage(), 1764504106, $exception);
        }
    }

    /**
     * Without stored data nothing is shown, so the next attempt follows earlier.
     */
    private function isWaitingForRetry(\DateTimeImmutable $now): bool
    {
        $retryInterval = $this->settings->retryInterval;
        if ($this->storage->getLatestReleasesFetchedAt() === 0) {
            $retryInterval = min($retryInterval, self::RETRY_INTERVAL_WITHOUT_DATA);
        }
        $lastErrorAt = $this->storage->getLastErrorAt();
        return $lastErrorAt > 0 && !$this->hasPassed($retryInterval, $lastErrorAt, $now);
    }

    private function isMajorVersionDataStale(\DateTimeImmutable $now): bool
    {
        $fetchedAt = $this->storage->getMajorVersionsFetchedAt();
        if ($this->hasPassed($this->settings->majorRefreshInterval, $fetchedAt, $now)) {
            return true;
        }
        // e.g. after a TYPO3 major upgrade; the retry interval keeps unknown (development) majors from fetching on every call
        $isInstalledMajorVersionKnown = $this->storage->getMajorVersion($this->installedMajorKey()) instanceof MajorVersionData;
        return !$isInstalledMajorVersionKnown && $this->hasPassed($this->settings->retryInterval, $fetchedAt, $now);
    }

    private function isReleaseDataStale(\DateTimeImmutable $now): bool
    {
        return $this->hasPassed($this->settings->releaseRefreshInterval, $this->storage->getLatestReleasesFetchedAt(), $now)
            || !$this->storage->hasReleaseInformation($this->typo3Version->getVersion())
            || $this->storage->includesSupportedVersions() !== $this->settings->fetchSupportedVersions
            // e.g. after fetching the latest security release failed
            || $this->isSecurityReleaseCheckMissing();
    }

    /**
     * The tolerance keeps an hourly cron job that starts a few seconds earlier than before from skipping an hour. A
     * later timestamp was stored with a wrong clock and would prevent all requests until then.
     */
    private function hasPassed(int $interval, int $timestamp, \DateTimeImmutable $now): bool
    {
        $age = $now->getTimestamp() - $timestamp;
        return $age >= $interval - self::INTERVAL_TOLERANCE || $age < -self::INTERVAL_TOLERANCE;
    }

    private function installedMajorKey(): string
    {
        return $this->calculator->majorKey($this->typo3Version->getVersion());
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
