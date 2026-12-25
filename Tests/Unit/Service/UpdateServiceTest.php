<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\NullLogger;
use Sbrodesser\UpdateStatus\Api\Typo3ApiClient;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Exception\ReleaseNotFoundException;
use Sbrodesser\UpdateStatus\Service\StatusCalculator;
use Sbrodesser\UpdateStatus\Service\UpdateResult;
use Sbrodesser\UpdateStatus\Service\UpdateService;
use Sbrodesser\UpdateStatus\Service\VersionService;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\Exception\LockCreateException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UpdateServiceTest extends UnitTestCase
{
    use TestDataTrait;

    private const NOW = '2026-11-30 12:00:00';

    private Typo3ApiClient&Stub $apiClient;
    private StatusStorage $storage;
    private CacheManager&Stub $cacheManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->apiClient = self::createStub(Typo3ApiClient::class);
        $this->storage = new StatusStorage($this->createInMemoryRegistry());
        $this->cacheManager = self::createStub(CacheManager::class);
    }

    #[Test]
    public function updateFetchesAllDataIfNothingIsStored(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $fetchedMajorVersions = [];
        $apiClient->method('fetchLatestRelease')->willReturnCallback(
            function (string $majorVersion) use (&$fetchedMajorVersions): array {
                $fetchedMajorVersions[] = $majorVersion;
                return $this->releaseFixture($majorVersion . '.4.99');
            }
        );

        $subject = $this->createSubject('12.4.50', fetchSupportedVersions: true);
        self::assertSame(UpdateResult::Updated, $subject->update());

        // installed major first, then all LTS versions with (E)LTS support on 2026-11-30
        self::assertSame(['12', '14', '13', '11', '10'], $fetchedMajorVersions);
        self::assertSame('13.4.99', $this->storage->getLatestRelease('13')?->version);
        self::assertTrue($this->storage->hasReleaseInformation('12.4.50'));
        self::assertSame(strtotime(self::NOW), $this->storage->getLatestReleasesFetchedAt());
        self::assertSame(strtotime(self::NOW), $this->storage->getMajorVersionsFetchedAt());
    }

    #[Test]
    public function updateDoesNothingWhileDataIsCurrent(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12');
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $apiClient->expects($this->never())->method('fetchLatestRelease');

        self::assertSame(UpdateResult::Current, $this->createSubject('14.3.12')->update());
    }

    #[Test]
    public function updateOnlyFetchesLatestReleasesAfterOneDay(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $apiClient->expects($this->atLeastOnce())->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.13'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
        self::assertSame('14.3.13', $this->storage->getLatestRelease('14')?->version);
    }

    /**
     * @return iterable<string, array{int, int, UpdateResult}>
     */
    public static function refreshIntervalDataProvider(): iterable
    {
        yield 'releases, more than a minute before the interval' => [0, 10739, UpdateResult::Current];
        yield 'releases, hourly cron job that starts two seconds earlier' => [0, 10798, UpdateResult::Updated];
        yield 'major versions, more than a minute before the interval' => [604739, 0, UpdateResult::Current];
        yield 'major versions, hourly cron job that starts two seconds earlier' => [604798, 0, UpdateResult::Updated];
    }

    /**
     * Otherwise an hourly cron job would often fetch the data an hour later than configured.
     */
    #[Test]
    #[DataProvider('refreshIntervalDataProvider')]
    public function updateFetchesDataUpToAMinuteBeforeTheRefreshInterval(int $majorAge, int $releaseAge, UpdateResult $expected): void
    {
        $this->storeCurrentData('14.3.12', $majorAge, $releaseAge);
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame($expected, $this->createSubject('14.3.12')->update());
    }

    /**
     * @return iterable<string, array{int, int, UpdateResult}>
     */
    public static function futureTimestampDataProvider(): iterable
    {
        yield 'major versions, one year' => [-31536000, 0, UpdateResult::Updated];
        yield 'releases, one year' => [0, -31536000, UpdateResult::Updated];
        yield 'both, clocks of two servers differ slightly' => [-60, -60, UpdateResult::Current];
    }

    /**
     * Otherwise nothing would be fetched until that date.
     */
    #[Test]
    #[DataProvider('futureTimestampDataProvider')]
    public function updateFetchesDataStoredWithAWrongClock(int $majorAge, int $releaseAge, UpdateResult $expected): void
    {
        $this->storeCurrentData('14.3.12', $majorAge, $releaseAge);
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));
        $subject = $this->createSubject('14.3.12');

        self::assertSame($expected, $subject->update());
        self::assertSame(UpdateResult::Current, $subject->update());
    }

    #[Test]
    public function errorStoredWithAWrongClockDoesNotPreventRequests(): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->storage->startAttempt(strtotime(self::NOW) + 31536000);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
    }

    #[Test]
    public function updateFetchesLatestReleasesAfterTypo3Update(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.11');
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $apiClient->expects($this->atLeastOnce())->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
    }

    /**
     * @return iterable<string, array{bool, list<int>}>
     */
    public static function fetchSupportedVersionsDataProvider(): iterable
    {
        yield 'enabled' => [true, [14, 13, 12, 11, 10]];
        yield 'disabled' => [false, [14]];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('fetchSupportedVersionsDataProvider')]
    public function updateFetchesLatestReleasesAfterFetchSupportedVersionsChanged(bool $fetchSupportedVersions, array $expected): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12', includesSupportedVersions: !$fetchSupportedVersions);
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $apiClient->method('fetchLatestRelease')->willReturnCallback(
            fn(string $majorVersion): array => $this->releaseFixture($majorVersion . '.3.12')
        );
        $subject = $this->createSubject('14.3.12', fetchSupportedVersions: $fetchSupportedVersions);

        $results = [$subject->update(), $subject->update()];

        self::assertSame([UpdateResult::Updated, UpdateResult::Current], $results);
        self::assertSame($expected, array_keys($this->storage->getLatestReleases()));
    }

    #[Test]
    public function updateFetchesMajorVersionsAfterOneWeek(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12', majorAge: 604800);
        $apiClient->expects($this->once())->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
    }

    /**
     * @return iterable<string, array{int, int, UpdateResult}>
     */
    public static function installedMajorVersionDataProvider(): iterable
    {
        yield 'unknown, before the retry interval' => [13, 3539, UpdateResult::Current];
        yield 'unknown, up to a minute before the retry interval' => [13, 3540, UpdateResult::Updated];
        yield 'unknown, after the retry interval' => [13, 3600, UpdateResult::Updated];
        yield 'known, after the retry interval' => [14, 3600, UpdateResult::Current];
    }

    /**
     * e.g. after a TYPO3 major upgrade
     */
    #[Test]
    #[DataProvider('installedMajorVersionDataProvider')]
    public function updateFetchesMajorVersionsEarlierIfTheInstalledOneIsUnknown(int $storedMajorVersion, int $majorAge, UpdateResult $expected): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12');
        $majorVersions = [['version' => $storedMajorVersion, 'maintained_until' => '2029-06-30T00:00:00+02:00']];
        $this->storage->setMajorVersions($majorVersions, strtotime(self::NOW) - $majorAge);
        $apiClient->expects($this->exactly($expected === UpdateResult::Updated ? 1 : 0))
            ->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame($expected, $this->createSubject('14.3.12')->update());
    }

    #[Test]
    public function forcedUpdateFetchesCurrentData(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12');
        $apiClient->expects($this->once())->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update(true));
    }

    #[Test]
    public function updateFlushesPageCacheIfDataChanged(): void
    {
        $cacheManager = $this->mockCacheManager();
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.13'));
        $cacheManager->expects($this->once())->method('flushCachesInGroupByTag')->with('pages', VersionService::CACHE_TAG);

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
    }

    #[Test]
    public function updateFlushesPageCacheIfOnlyMajorVersionsWereStored(): void
    {
        $cacheManager = $this->mockCacheManager();
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willThrowException(new ApiException('timeout', 1));
        $cacheManager->expects($this->once())->method('flushCachesInGroupByTag')->with('pages', VersionService::CACHE_TAG);
        $this->expectException(ApiException::class);

        $this->createSubject('14.3.12')->update();
    }

    #[Test]
    public function updateKeepsPageCacheIfDataIsUnchanged(): void
    {
        $cacheManager = $this->mockCacheManager();
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));
        $subject = $this->createSubject('14.3.12');
        // only the first update stores new data
        $cacheManager->expects($this->once())->method('flushCachesInGroupByTag');

        self::assertSame(UpdateResult::Updated, $subject->update(true));
        self::assertSame(UpdateResult::Updated, $subject->update(true));
    }

    #[Test]
    public function failedFlushOfThePageCacheIsRepeatedByTheNextRun(): void
    {
        $cacheManager = $this->mockCacheManager();
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.13'));
        $flushes = 0;
        $cacheManager->expects($this->exactly(2))->method('flushCachesInGroupByTag')->willReturnCallback(
            static function () use (&$flushes): void {
                if (++$flushes === 1) {
                    throw new \RuntimeException('Cache backend not available', 1798200001);
                }
            }
        );
        $subject = $this->createSubject('14.3.12');

        try {
            $subject->update();
            self::fail('RuntimeException expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1798200001, $exception->getCode());
        }

        self::assertSame(UpdateResult::Current, $subject->update());
        self::assertSame(UpdateResult::Current, $subject->update());
    }

    #[Test]
    public function lockIsReleasedIfFlushingThePageCacheFails(): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.13'));
        $this->cacheManager->method('flushCachesInGroupByTag')->willThrowException(new \RuntimeException('Cache backend not available', 1798200001));
        $locker = $this->createMock(LockingStrategyInterface::class);
        $locker->method('acquire')->willReturn(true);
        $locker->expects($this->once())->method('release');
        $lockFactory = self::createStub(LockFactory::class);
        $lockFactory->method('createLocker')->willReturn($locker);
        $this->expectExceptionCode(1798200001);

        $this->createSubject('14.3.12', $lockFactory)->update();
    }

    #[Test]
    public function failedUpdateKeepsStoredDataAndWaitsForRetryInterval(): void
    {
        $apiClient = $this->mockApiClient();
        $cacheManager = $this->mockCacheManager();
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $apiClient->expects($this->once())->method('fetchLatestRelease')->willThrowException(new ApiException('timeout', 1));
        $cacheManager->expects($this->never())->method('flushCachesInGroupByTag');
        $subject = $this->createSubject('14.3.12');

        try {
            $subject->update();
            self::fail('ApiException expected');
        } catch (ApiException) {
        }

        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
        self::assertSame(strtotime(self::NOW), $this->storage->getLastErrorAt());
        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
    }

    #[Test]
    public function failedUpdateStoresTheErrorUntilAnUpdateSucceeds(): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $error = new ApiException("cURL error 28:\n" . str_repeat('ä', 600), 1);
        $this->apiClient->method('fetchLatestRelease')->willThrowException($error);

        try {
            $this->createSubject('14.3.12')->update();
            self::fail('ApiException expected');
        } catch (ApiException) {
        }

        self::assertSame('cURL error 28: ' . str_repeat('ä', 485), $this->storage->getLastErrorMessage());

        $this->apiClient = self::createStub(Typo3ApiClient::class);
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.12'));
        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update(true));
        self::assertSame(0, $this->storage->getLastErrorAt());
        self::assertSame('', $this->storage->getLastErrorMessage());
    }

    /**
     * e.g. after a failed update with --force
     */
    #[Test]
    public function storedErrorIsRemovedWhileDataIsCurrent(): void
    {
        $this->storeCurrentData('14.3.12');
        $this->storage->startAttempt(strtotime(self::NOW) - 60);
        $this->storage->setLastErrorMessage('timeout');

        self::assertSame(UpdateResult::Current, $this->createSubject('14.3.12')->update());
        self::assertSame(0, $this->storage->getLastErrorAt());
        self::assertSame('', $this->storage->getLastErrorMessage());
    }

    #[Test]
    public function errorMessageWithInvalidUtf8IsStored(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willThrowException(new ApiException("Invalid \xC3\x28 response", 1));

        try {
            $this->createSubject('14.3.12')->update();
            self::fail('ApiException expected');
        } catch (ApiException) {
        }

        self::assertSame('Invalid ?( response', $this->storage->getLastErrorMessage());
    }

    /**
     * @return iterable<string, array{bool, int, UpdateResult}>
     */
    public static function retryDataProvider(): iterable
    {
        yield 'no data, after less than 4 minutes' => [false, 239, UpdateResult::WaitingForRetry];
        yield 'no data, after 4 minutes' => [false, 240, UpdateResult::Updated];
        yield 'outdated data, after 5 minutes' => [true, 300, UpdateResult::WaitingForRetry];
        yield 'outdated data, more than a minute before the retry interval' => [true, 3539, UpdateResult::WaitingForRetry];
        yield 'outdated data, hourly cron job that starts two seconds earlier' => [true, 3598, UpdateResult::Updated];
        yield 'outdated data, after the retry interval' => [true, 3600, UpdateResult::Updated];
    }

    #[Test]
    #[DataProvider('retryDataProvider')]
    public function failedUpdateIsRetriedEarlierWithoutStoredData(bool $hasData, int $secondsSinceError, UpdateResult $expected): void
    {
        if ($hasData) {
            $this->storeCurrentData('14.3.12', releaseAge: 86400);
        }
        $this->storage->setLastErrorAt(strtotime(self::NOW) - $secondsSinceError);
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        self::assertSame($expected, $this->createSubject('14.3.12')->update());
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function missingLatestReleaseDataProvider(): iterable
    {
        yield 'first run' => [false, 300];
        yield 'after an upgrade to a new major version' => [true, 3600];
    }

    #[Test]
    #[DataProvider('missingLatestReleaseDataProvider')]
    public function missingLatestReleaseIsFetchedByALaterRun(bool $isUpgrade, int $retryInterval): void
    {
        if ($isUpgrade) {
            $this->storage->setMajorVersions([['version' => 13, 'maintained_until' => '2027-12-31T00:00:00+01:00']], strtotime(self::NOW) - 86400);
            $this->storage->setLatestReleases(['13' => $this->releaseFixture('13.4.40')], '13.4.40', strtotime(self::NOW) - 60);
        }
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willThrowException(new ApiException('timeout', 1));

        try {
            $this->createSubject('14.3.12')->update();
            self::fail('ApiException expected');
        } catch (ApiException) {
        }
        self::assertSame('14.3', $this->storage->getMajorVersion('14')?->ltsVersion);
        self::assertNull($this->storage->getLatestRelease('14'));

        $this->apiClient = self::createStub(Typo3ApiClient::class);
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.12'));
        $subject = $this->createSubject('14.3.12');
        $this->storage->setLastErrorAt(strtotime(self::NOW) - $retryInterval + 61);
        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());

        $this->storage->setLastErrorAt(strtotime(self::NOW) - $retryInterval);
        self::assertSame(UpdateResult::Updated, $subject->update());
        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
    }

    /**
     * A new security release must be shown even if the support periods can't be fetched, e.g. because of an unexpected entry.
     */
    #[Test]
    public function failedMajorVersionsKeepTheInstalledMajorVersionUpToDate(): void
    {
        $this->storeCurrentData('14.3.12', majorAge: 604800, releaseAge: 86400);
        $this->apiClient->method('fetchMajorVersions')->willReturn([...$this->majorVersionsFixture(), ['version' => 15.0, 'maintained_until' => null]]);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.13'));
        $subject = $this->createSubject('14.3.12');

        try {
            $subject->update();
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame(1764504106, $exception->getCode());
        }

        self::assertSame('14.3.13', $this->storage->getLatestRelease('14')?->version);
        self::assertSame(strtotime(self::NOW), $this->storage->getLatestReleasesFetchedAt());
        self::assertSame('14.3', $this->storage->getMajorVersion('14')?->ltsVersion);
        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
    }

    #[Test]
    public function failedReleaseOfAnotherMajorVersionKeepsTheInstalledOneUpToDateAndIsRetried(): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400, includesSupportedVersions: true);
        $storedReleases = ['14' => $this->releaseFixture('14.3.12'), '13' => $this->releaseFixture('13.4.40')];
        $this->storage->setLatestReleases($storedReleases, '14.3.12', strtotime(self::NOW) - 86400, true);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback(
            fn(string $majorVersion): array => $majorVersion === '13'
                ? throw new ApiException('timeout', 1)
                : $this->releaseFixture($majorVersion . '.3.13')
        );

        try {
            $this->createSubject('14.3.12', fetchSupportedVersions: true)->update();
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame('timeout', $exception->getMessage());
        }

        self::assertSame('14.3.13', $this->storage->getLatestRelease('14')?->version);
        self::assertSame('13.4.40', $this->storage->getLatestRelease('13')?->version);

        $this->apiClient = self::createStub(Typo3ApiClient::class);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback(
            fn(string $majorVersion): array => $this->releaseFixture($majorVersion . '.4.99')
        );
        $subject = $this->createSubject('14.3.12', fetchSupportedVersions: true);
        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
        $this->storage->setLastErrorAt(strtotime(self::NOW) - 3600);
        self::assertSame(UpdateResult::Updated, $subject->update());
        self::assertSame('13.4.99', $this->storage->getLatestRelease('13')?->version);
    }

    #[Test]
    public function errorOfTheInstalledMajorVersionIsReportedFirst(): void
    {
        $this->apiClient->method('fetchLatestRelease')->willThrowException(new ApiException('latest release', 1));
        $this->apiClient->method('fetchMajorVersions')->willThrowException(new ApiException('major versions', 2));
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('latest release');

        $this->createSubject('14.3.12')->update();
    }

    #[Test]
    public function invalidApiResponseIsNotStored(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn([['title' => 'broken']]);
        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1764504106);

        try {
            $this->createSubject('14.3.12')->update();
        } finally {
            self::assertSame([], $this->storage->getMajorVersions());
        }
    }

    /**
     * @return iterable<string, array{list<array<mixed>>, int}>
     */
    public static function suspiciousMajorVersionListDataProvider(): iterable
    {
        $majorVersion = ['version' => 14.0, 'lts' => 14.3, 'maintained_until' => '2029-06-30T00:00:00+02:00'];
        yield 'duplicate major version' => [[$majorVersion, ['version' => '14'] + $majorVersion], 1796299210];
        $majorVersions = [];
        for ($version = 1; $version <= 101; $version++) {
            $majorVersions[] = ['version' => $version % 100, 'maintained_until' => '2029-06-30T00:00:00+02:00'];
        }
        yield 'more than 100 major versions' => [$majorVersions, 1796299211];
    }

    /**
     * @param list<array<mixed>> $majorVersions
     */
    #[Test]
    #[DataProvider('suspiciousMajorVersionListDataProvider')]
    public function suspiciousListOfMajorVersionsIsNotStored(array $majorVersions, int $expectedCode): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn($majorVersions);
        $this->expectException(ApiException::class);
        $this->expectExceptionCode($expectedCode);

        try {
            $this->createSubject('14.3.12')->update();
        } finally {
            self::assertSame([], $this->storage->getMajorVersions());
        }
    }

    #[Test]
    public function latestReleaseOfAnotherMajorVersionIsRejected(): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('12.4.1'));
        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299202);

        try {
            $this->createSubject('14.3.12')->update();
        } finally {
            self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function fetchSupportedVersionsSwitchDataProvider(): iterable
    {
        yield 'only installed major version' => [false];
        yield 'with supported versions' => [true];
    }

    #[Test]
    #[DataProvider('fetchSupportedVersionsSwitchDataProvider')]
    public function missingLatestReleasesOfAllListedMajorVersionsAreAnError(bool $fetchSupportedVersions): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->apiClient->method('fetchLatestRelease')->willThrowException(new ReleaseNotFoundException('Not found', 1796299213));

        try {
            $this->createSubject('14.3.12', fetchSupportedVersions: $fetchSupportedVersions)->update();
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame(1796299212, $exception->getCode());
            self::assertStringNotContainsString('setting', $exception->getMessage());
        }
        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
    }

    #[Test]
    public function missingReleaseOfAnUnlistedMajorVersionIsNoError(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willThrowException(new ReleaseNotFoundException('Not found', 1796299213));

        self::assertSame(UpdateResult::Updated, $this->createSubject('15.0.0-dev')->update());
        self::assertNull($this->storage->getLatestRelease('15'));
    }

    #[Test]
    public function missingReleaseOfSomeMajorVersionsIsNoError(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback(
            fn(string $majorVersion): array => $majorVersion === '14'
                ? $this->releaseFixture('14.3.12')
                : throw new ReleaseNotFoundException('Not found', 1796299213)
        );

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12', fetchSupportedVersions: true)->update());
        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
        self::assertNull($this->storage->getLatestRelease('13'));
    }

    /**
     * @return iterable<string, array{bool, \Closure(string): (array<mixed>|null)}>
     */
    public static function vanishedReleaseDataProvider(): iterable
    {
        $noRelease = static fn(string $majorVersion): ?array => null;
        $notFound = static fn(string $majorVersion): never => throw new ReleaseNotFoundException('Not found', 1796299213);
        yield 'empty list' => [false, $noRelease];
        yield 'empty list, with supported versions' => [true, $noRelease];
        yield 'HTTP 404, with supported versions' => [true, $notFound];
    }

    /**
     * @param \Closure(string): (array<mixed>|null) $fetchLatestRelease
     */
    #[Test]
    #[DataProvider('vanishedReleaseDataProvider')]
    public function vanishedLatestReleaseKeepsStoredDataAndWaitsForRetryInterval(bool $fetchSupportedVersions, \Closure $fetchLatestRelease): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400, includesSupportedVersions: $fetchSupportedVersions);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback(
            fn(string $majorVersion): ?array => $majorVersion === '14' ? $fetchLatestRelease($majorVersion) : $this->releaseFixture($majorVersion . '.4.1'),
        );
        $subject = $this->createSubject('14.3.12', fetchSupportedVersions: $fetchSupportedVersions);

        try {
            $subject->update();
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame(1796980001, $exception->getCode());
        }

        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
        self::assertSame(strtotime(self::NOW) - 86400, $this->storage->getLatestReleasesFetchedAt());
        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
    }

    #[Test]
    public function onlyTheInstalledMajorVersionIsFetchedByDefault(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->expects($this->once())->method('fetchLatestRelease')->with('14')->willReturn($this->releaseFixture('14.3.12'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
    }

    /**
     * @return iterable<string, array{bool, string|null}>
     */
    public static function unsupportedVersionDataProvider(): iterable
    {
        yield 'kept for the API' => [true, '9.5.55'];
        yield 'removed by default' => [false, null];
    }

    #[Test]
    #[DataProvider('unsupportedVersionDataProvider')]
    public function storedReleaseOfUnsupportedVersion(bool $fetchSupportedVersions, ?string $expected): void
    {
        $this->storeCurrentData('14.3.12');
        $this->storage->setLatestReleases(['9' => $this->releaseFixture('9.5.55')], '14.3.12', 0);
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback($this->releaseOf14('14.3.12'));

        $this->createSubject('14.3.12', fetchSupportedVersions: $fetchSupportedVersions)->update();

        self::assertSame($expected, $this->storage->getLatestRelease('9')?->version);
        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
    }

    #[Test]
    public function releasesOfMajorVersionsBeforeTheLtsReleaseAreNotFetched(): void
    {
        $majorVersions = [
            ['version' => 15.0, 'maintained_until' => '2030-12-31T00:00:00+01:00'],
            ...$this->majorVersionsFixture(),
        ];
        $this->apiClient->method('fetchMajorVersions')->willReturn($majorVersions);
        $fetchedMajorVersions = [];
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback(
            function (string $majorVersion) use (&$fetchedMajorVersions): array {
                $fetchedMajorVersions[] = $majorVersion;
                return $this->releaseFixture($majorVersion . '.3.12');
            }
        );

        $this->createSubject('14.3.12', fetchSupportedVersions: true)->update();

        self::assertSame(['14', '13', '12', '11', '10'], $fetchedMajorVersions);
    }

    #[Test]
    public function onlyRequiredFieldsAreStored(): void
    {
        $majorVersion = [
            'version' => 14.0,
            'title' => 'TYPO3 14 LTS',
            'maintained_until' => '2029-06-30T00:00:00+02:00',
            'elts_until' => '2032-06-30T00:00:00+02:00',
            'lts' => 14.3,
        ];
        $this->apiClient->method('fetchMajorVersions')->willReturn([$majorVersion + ['description' => str_repeat('a', 1000)]]);
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.12'));

        $this->createSubject('14.3.12')->update();

        $entries = $this->registryEntries['update_status'];
        self::assertSame([[
            'version' => '14',
            'title' => 'TYPO3 14 LTS',
            'maintained_until' => '2029-06-30T00:00:00+02:00',
            'elts_until' => '2032-06-30T00:00:00+02:00',
            'lts' => '14.3',
        ]], $entries['majorVersions']);
        self::assertSame([
            14 => ['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00', 'type' => 'security'],
        ], $entries['latestReleases']);
        self::assertSame(['version' => '14.3.12'], $entries['installedRelease']);
        self::assertSame('14.3', $this->storage->getMajorVersion('14')?->ltsVersion);
        self::assertSame('14.3.12', $this->storage->getLatestRelease('14')?->version);
    }

    #[Test]
    public function errorTimeIsSetDuringTheRequestsAndResetAfterSuccess(): void
    {
        $lastErrorAt = null;
        $this->apiClient->method('fetchMajorVersions')->willReturnCallback(function () use (&$lastErrorAt): array {
            $lastErrorAt = $this->storage->getLastErrorAt();
            return $this->majorVersionsFixture();
        });

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
        self::assertSame(strtotime(self::NOW), $lastErrorAt);
        self::assertSame(0, $this->storage->getLastErrorAt());
    }

    #[Test]
    public function databaseErrorWhileStoringWaitsForRetryInterval(): void
    {
        $registry = self::createStub(Registry::class);
        $registry->method('get')->willReturnCallback(
            fn(string $namespace, string $key, mixed $default = null): mixed => $this->registryEntries[$namespace][$key] ?? $default
        );
        $registry->method('set')->willReturnCallback(function (string $namespace, string $key, mixed $value): void {
            if ($key === 'majorVersions') {
                throw new \RuntimeException('Data too long', 1796299205);
            }
            $this->registryEntries[$namespace][$key] = $value;
        });
        $this->storage = new StatusStorage($registry);
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $subject = $this->createSubject('14.3.12');

        try {
            $subject->update();
            self::fail('RuntimeException expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1796299205, $exception->getCode());
        }

        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
    }

    #[Test]
    public function lockErrorSendsNoRequests(): void
    {
        $lockFactory = self::createStub(LockFactory::class);
        $lockFactory->method('createLocker')->willThrowException(new LockCreateException('No lock', 1796299206));
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $this->expectException(LockCreateException::class);

        $this->createSubject('14.3.12', $lockFactory)->update();
    }

    #[Test]
    public function lockIsReleasedWhileWaitingForRetry(): void
    {
        $this->storage->startAttempt(strtotime(self::NOW));
        $locker = $this->createMock(LockingStrategyInterface::class);
        $locker->method('acquire')->willReturn(true);
        $locker->expects($this->once())->method('release');
        $lockFactory = self::createStub(LockFactory::class);
        $lockFactory->method('createLocker')->willReturn($locker);

        self::assertSame(UpdateResult::WaitingForRetry, $this->createSubject('14.3.12', $lockFactory)->update());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function occupiedLockDataProvider(): iterable
    {
        yield 'lock is refused' => [false];
        yield 'lock would block' => [true];
    }

    #[Test]
    #[DataProvider('occupiedLockDataProvider')]
    public function nothingIsFetchedWhileAnotherProcessUpdates(bool $throwsException): void
    {
        // set by the other process, which is running and has not failed
        $this->storage->startAttempt(strtotime(self::NOW) - 5);
        $locker = $this->createMock(LockingStrategyInterface::class);
        $acquire = $locker->expects($this->once())->method('acquire');
        if ($throwsException) {
            $acquire->willThrowException(new LockAcquireWouldBlockException('Occupied', 1));
        } else {
            $acquire->willReturn(false);
        }
        $locker->expects($this->never())->method('release');
        $lockFactory = self::createStub(LockFactory::class);
        $lockFactory->method('createLocker')->willReturn($locker);
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $apiClient->expects($this->never())->method('fetchLatestRelease');

        self::assertSame(UpdateResult::Locked, $this->createSubject('14.3.12', $lockFactory)->update());
        self::assertSame(strtotime(self::NOW) - 5, $this->storage->getLastErrorAt());
    }

    /**
     * The error is set during the requests, see errorTimeIsSetDuringTheRequestsAndResetAfterSuccess().
     */
    #[Test]
    public function errorOfARunningForcedUpdateIsKeptWhileDataIsCurrent(): void
    {
        $this->storeCurrentData('14.3.12');
        $this->storage->startAttempt(strtotime(self::NOW) - 5);
        $locker = self::createStub(LockingStrategyInterface::class);
        $locker->method('acquire')->willReturn(false);
        $lockFactory = self::createStub(LockFactory::class);
        $lockFactory->method('createLocker')->willReturn($locker);

        self::assertSame(UpdateResult::Locked, $this->createSubject('14.3.12', $lockFactory)->update());
        self::assertSame(strtotime(self::NOW) - 5, $this->storage->getLastErrorAt());
    }

    #[Test]
    public function noLockIsNeededWhileDataIsCurrent(): void
    {
        $this->storeCurrentData('14.3.12');
        $lockFactory = $this->createMock(LockFactory::class);
        $lockFactory->expects($this->never())->method('createLocker');

        self::assertSame(UpdateResult::Current, $this->createSubject('14.3.12', $lockFactory)->update());
    }

    #[Test]
    public function latestReleasesAreFetchedForTenMajorVersionsAtMost(): void
    {
        $majorVersions = [];
        for ($version = 99; $version > 10; $version--) {
            $majorVersions[] = ['version' => $version, 'maintained_until' => '2029-06-30T00:00:00+02:00', 'lts' => $version + 0.4];
        }
        $this->apiClient->method('fetchMajorVersions')->willReturn($majorVersions);
        $fetchedMajorVersions = [];
        $this->apiClient->method('fetchLatestRelease')->willReturnCallback(
            static function (string $majorVersion) use (&$fetchedMajorVersions): null {
                $fetchedMajorVersions[] = $majorVersion;
                return null;
            }
        );

        $this->createSubject('14.3.12', fetchSupportedVersions: true)->update();

        self::assertSame(['14', '99', '98', '97', '96', '95', '94', '93', '92', '91'], $fetchedMajorVersions);
    }

    #[Test]
    public function updateIsAbortedIfTheRequestsTakeTooLong(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchLatestRelease')->willReturnCallback(function (): array {
            usleep(20000);
            return $this->releaseFixture('14.3.12');
        });
        $apiClient->expects($this->never())->method('fetchMajorVersions');
        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299207);

        $this->createSubject('14.3.12', maxDuration: 0.01)->update();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function noSecurityRequestDataProvider(): iterable
    {
        yield 'up to date' => ['14.3.13', 'regular'];
        yield 'latest release is a security release' => ['14.3.11', 'security'];
    }

    #[Test]
    #[DataProvider('noSecurityRequestDataProvider')]
    public function latestSecurityReleaseIsOnlyFetchedIfNeeded(string $installedVersion, string $latestType): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.13', $latestType));
        $apiClient->expects($this->never())->method('fetchLatestSecurityRelease');

        $this->createSubject($installedVersion)->update();

        self::assertNull($this->storage->getSecurityReleaseCheck());
    }

    /**
     * @return iterable<string, array{array<mixed>|null, string|null}>
     */
    public static function securityReleaseDataProvider(): iterable
    {
        yield 'security release' => [['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00', 'type' => 'security'], '14.3.12'];
        yield 'no security release yet' => [null, null];
    }

    /**
     * @param array<mixed>|null $securityRelease
     */
    #[Test]
    #[DataProvider('securityReleaseDataProvider')]
    public function latestSecurityReleaseIsFetchedForAnUpdateWithoutSecurityFixes(?array $securityRelease, ?string $expected): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.13', 'regular'));
        $apiClient->expects($this->once())->method('fetchLatestSecurityRelease')->with('14')->willReturn($securityRelease);

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.11')->update());

        self::assertEquals(new SecurityReleaseCheck('14', '14.3.13', $expected), $this->storage->getSecurityReleaseCheck());
    }

    #[Test]
    public function latestSecurityReleaseIsNotFetchedWhileDataIsCurrent(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.11', latestType: 'regular');
        $this->storage->setSecurityReleaseCheck(new SecurityReleaseCheck('14', '14.3.12', '14.3.10'));
        $this->storage->markPageCacheAsFlushed();
        $apiClient->expects($this->never())->method('fetchLatestRelease');
        $apiClient->expects($this->never())->method('fetchLatestSecurityRelease');

        self::assertSame(UpdateResult::Current, $this->createSubject('14.3.11')->update());
    }

    /**
     * The type of a release between the installed and the latest one can be corrected afterwards.
     */
    #[Test]
    public function latestSecurityReleaseIsFetchedAgainTogetherWithTheLatestRelease(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.10', releaseAge: 86400, latestType: 'regular');
        $this->storage->setSecurityReleaseCheck(new SecurityReleaseCheck('14', '14.3.12', '14.3.9'));
        $apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.12', 'regular'));
        $apiClient->expects($this->once())->method('fetchLatestSecurityRelease')->with('14')->willReturn($this->releaseFixture('14.3.11'));

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.10')->update());

        self::assertEquals(new SecurityReleaseCheck('14', '14.3.12', '14.3.11'), $this->storage->getSecurityReleaseCheck());
    }

    /**
     * @return iterable<string, array{\Closure(): null}>
     */
    public static function failedSecurityRecheckDataProvider(): iterable
    {
        yield 'request fails' => [static fn(): never => throw new ApiException('timeout', 1)];
        yield 'empty list, although a security release is known' => [static fn(): null => null];
    }

    /**
     * Otherwise a wrong answer would turn a missing security fix into a harmless update.
     *
     * @param \Closure(): null $fetchLatestSecurityRelease
     */
    #[Test]
    #[DataProvider('failedSecurityRecheckDataProvider')]
    public function knownSecurityReleaseIsKeptIfFetchingItAgainFails(\Closure $fetchLatestSecurityRelease): void
    {
        $this->storeCurrentData('14.3.10', releaseAge: 86400, latestType: 'regular');
        $check = new SecurityReleaseCheck('14', '14.3.12', '14.3.11');
        $this->storage->setSecurityReleaseCheck($check);
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.12', 'regular'));
        $this->apiClient->method('fetchLatestSecurityRelease')->willReturnCallback($fetchLatestSecurityRelease);

        try {
            $this->createSubject('14.3.10')->update();
            self::fail('ApiException expected');
        } catch (ApiException) {
        }

        self::assertEquals($check, $this->storage->getSecurityReleaseCheck());
        self::assertSame(strtotime(self::NOW), $this->storage->getLatestReleasesFetchedAt());
    }

    #[Test]
    public function missingSecurityReleaseIsNoErrorAfterAnUpgradeToANewMajorVersion(): void
    {
        $this->storeCurrentData('14.3.11', releaseAge: 86400, latestType: 'regular');
        $this->storage->setSecurityReleaseCheck(new SecurityReleaseCheck('13', '13.4.41', '13.4.40'));
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.12', 'regular'));
        $this->apiClient->method('fetchLatestSecurityRelease')->willReturn(null);

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.11')->update());
        self::assertEquals(new SecurityReleaseCheck('14', '14.3.12', null), $this->storage->getSecurityReleaseCheck());
    }

    #[Test]
    public function latestSecurityReleaseIsFetchedAgainForANewLatestRelease(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.11', releaseAge: 86400, latestType: 'regular');
        $this->storage->setSecurityReleaseCheck(new SecurityReleaseCheck('14', '14.3.12', '14.3.10'));
        $apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.13', 'regular'));
        $apiClient->expects($this->once())->method('fetchLatestSecurityRelease')->willReturn(
            ['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00', 'type' => 'security']
        );

        $this->createSubject('14.3.11')->update();

        self::assertEquals(new SecurityReleaseCheck('14', '14.3.13', '14.3.12'), $this->storage->getSecurityReleaseCheck());
    }

    #[Test]
    public function failedSecurityRequestKeepsTheLatestReleaseAndIsRetried(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.13', 'regular'));
        $this->apiClient->method('fetchLatestSecurityRelease')->willThrowException(new ApiException('timeout', 1));
        $subject = $this->createSubject('14.3.11');

        try {
            $subject->update();
            self::fail('ApiException expected');
        } catch (ApiException) {
        }

        self::assertSame('14.3.13', $this->storage->getLatestRelease('14')?->version);
        self::assertNull($this->storage->getSecurityReleaseCheck());
        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
        $this->storage->setLastErrorAt(strtotime(self::NOW) - 3600);
        $this->expectException(ApiException::class);
        $subject->update();
    }

    #[Test]
    public function missingSecurityReleaseEndpointIsAnError(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.13', 'regular'));
        $this->apiClient->method('fetchLatestSecurityRelease')->willThrowException(new ReleaseNotFoundException('Not found', 1796299213));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796939686);
        $this->createSubject('14.3.11')->update();
    }

    #[Test]
    public function securityReleaseOfAnotherMajorVersionIsRejected(): void
    {
        $this->apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $this->apiClient->method('fetchLatestRelease')->willReturn($this->releaseFixture('14.3.13', 'regular'));
        $this->apiClient->method('fetchLatestSecurityRelease')->willReturn($this->releaseFixture('13.4.40'));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299202);
        $this->createSubject('14.3.11')->update();
    }

    private function mockApiClient(): Typo3ApiClient&MockObject
    {
        $apiClient = $this->createMock(Typo3ApiClient::class);
        $this->apiClient = $apiClient;
        return $apiClient;
    }

    private function mockCacheManager(): CacheManager&MockObject
    {
        $cacheManager = $this->createMock(CacheManager::class);
        $this->cacheManager = $cacheManager;
        return $cacheManager;
    }

    private function storeCurrentData(
        string $installedVersion,
        int $majorAge = 0,
        int $releaseAge = 0,
        bool $includesSupportedVersions = false,
        ?string $latestType = null,
    ): void {
        $now = strtotime(self::NOW);
        $this->storage->setMajorVersions($this->majorVersionsFixture(), $now - $majorAge);
        $latestReleases = ['14' => $this->releaseFixture('14.3.12', $latestType)];
        $this->storage->setLatestReleases($latestReleases, $installedVersion, $now - $releaseAge, $includesSupportedVersions);
        $this->storage->markPageCacheAsFlushed();
    }

    /**
     * @return list<array<mixed>>
     */
    private function majorVersionsFixture(): array
    {
        $majorVersions = self::loadJsonFixture('major.json');
        return array_values(array_filter($majorVersions, is_array(...)));
    }

    /**
     * @return array<mixed>
     */
    private function releaseFixture(string $version, ?string $type = null): array
    {
        $release = ['version' => $version] + self::loadJsonFixture('latest-release-14.json');
        if ($type !== null) {
            $release['type'] = $type;
        }
        return $release;
    }

    /**
     * @return \Closure(string): (array<mixed>|null)
     */
    private function releaseOf14(string $version): \Closure
    {
        return fn(string $majorVersion): ?array => $majorVersion === '14' ? $this->releaseFixture($version) : null;
    }

    private function createSubject(
        string $installedVersion,
        ?LockFactory $lockFactory = null,
        float $maxDuration = 10.0,
        bool $fetchSupportedVersions = false,
    ): UpdateService {
        $typo3Version = self::createStub(Typo3Version::class);
        $typo3Version->method('getVersion')->willReturn($installedVersion);
        $context = new Context();
        $now = new \DateTimeImmutable(self::NOW);
        $context->setAspect('date', new DateTimeAspect($now));
        $locker = self::createStub(LockingStrategyInterface::class);
        $locker->method('acquire')->willReturn(true);
        if (!$lockFactory instanceof LockFactory) {
            $lockFactory = self::createStub(LockFactory::class);
            $lockFactory->method('createLocker')->willReturn($locker);
        }

        return new UpdateService(
            $this->apiClient,
            $this->storage,
            new StatusCalculator(),
            new ExtensionSettings(fetchSupportedVersions: $fetchSupportedVersions),
            $typo3Version,
            $context,
            $lockFactory,
            new NullLogger(),
            $this->cacheManager,
            $maxDuration,
        );
    }
}
