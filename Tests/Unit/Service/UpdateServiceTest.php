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
use Sbrodesser\UpdateStatus\Exception\ApiException;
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
                return ['elts' => $majorVersion === '12'] + $this->releaseFixture($majorVersion . '.4.99');
            }
        );
        $apiClient->expects($this->once())->method('fetchRelease')->with('12.4.50')->willReturn(
            ['elts' => true] + $this->releaseFixture('12.4.50')
        );

        $subject = $this->createSubject('12.4.50', fetchSupportedVersions: true);
        self::assertSame(UpdateResult::Updated, $subject->update());

        // installed major first, then all LTS versions with (E)LTS support on 2026-11-30
        self::assertSame(['12', '14', '13', '11', '10'], $fetchedMajorVersions);
        self::assertSame('13.4.99', $this->storage->getLatestRelease('13')?->version);
        self::assertTrue($this->storage->isEltsRelease('12.4.50'));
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

        self::assertSame(UpdateResult::Updated, $this->createSubject('14.3.12')->update());
    }

    #[Test]
    public function forcedUpdateFetchesCurrentData(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12');
        $apiClient->expects($this->once())->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());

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

    #[Test]
    public function installedReleaseOfAnotherMajorVersionIsRejected(): void
    {
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $this->apiClient->method('fetchLatestRelease')->willReturn(['elts' => true] + $this->releaseFixture('14.3.13'));
        $this->apiClient->method('fetchRelease')->willReturn($this->releaseFixture('12.4.1'));
        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299202);

        $this->createSubject('14.3.11')->update();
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
     * @return iterable<string, array{string, string, bool, bool}>
     */
    public static function eltsOfLatestReleaseDataProvider(): iterable
    {
        yield 'latest ELTS release is installed' => ['14.3.50', '14.3.50', true, true];
        yield 'latest regular release is installed' => ['14.3.12', '14.3.12', false, false];
        yield 'older release, latest is regular' => ['14.3.11', '14.3.12', false, false];
    }

    #[Test]
    #[DataProvider('eltsOfLatestReleaseDataProvider')]
    public function installedReleaseIsNotFetchedIfTheLatestReleaseIsSufficient(string $installed, string $latest, bool $latestIsElts, bool $expected): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturn(['elts' => $latestIsElts] + $this->releaseFixture($latest));
        $apiClient->expects($this->never())->method('fetchRelease');

        $this->createSubject($installed)->update();

        self::assertSame($expected, $this->storage->isEltsRelease($installed));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function unclearEltsDataProvider(): iterable
    {
        yield 'older release, latest is ELTS' => ['14.3.45', '14.3.50', true];
        yield 'newer than the latest release of the API' => ['14.3.46', '14.3.45', false];
    }

    #[Test]
    #[DataProvider('unclearEltsDataProvider')]
    public function installedReleaseIsFetchedOnceIfTheLatestReleaseIsNotSufficient(string $installed, string $latest, bool $latestIsElts): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.12', releaseAge: 86400);
        $apiClient->method('fetchLatestRelease')->willReturn(['elts' => $latestIsElts] + $this->releaseFixture($latest));
        $apiClient->expects($this->once())->method('fetchRelease')->with($installed)->willReturn(['elts' => true] + $this->releaseFixture($installed));
        $subject = $this->createSubject($installed);

        self::assertSame(UpdateResult::Updated, $subject->update());
        $this->storage->setLatestReleases([], $installed, true, 0);
        self::assertSame(UpdateResult::Updated, $subject->update());
        self::assertTrue($this->storage->isEltsRelease($installed));
    }

    #[Test]
    public function forcedUpdateFetchesTheInstalledReleaseAgain(): void
    {
        $apiClient = $this->mockApiClient();
        $this->storeCurrentData('14.3.46');
        $apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->method('fetchLatestRelease')->willReturn(['elts' => true] + $this->releaseFixture('14.3.50'));
        $apiClient->expects($this->once())->method('fetchRelease')->willReturn(['elts' => true] + $this->releaseFixture('14.3.46'));

        $this->createSubject('14.3.46')->update(true);

        self::assertTrue($this->storage->isEltsRelease('14.3.46'));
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
        $this->storage->setLatestReleases(['9' => $this->releaseFixture('9.5.55')], '14.3.12', false, 0);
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
    public function developmentVersionIsNeverElts(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchMajorVersions')->willReturn($this->majorVersionsFixture());
        $apiClient->expects($this->never())->method('fetchRelease');

        $this->createSubject('15.0.0-dev')->update();

        self::assertFalse($this->storage->isEltsRelease('15.0.0-dev'));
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
            14 => ['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00', 'type' => 'security', 'elts' => false],
        ], $entries['latestReleases']);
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
    public function lockErrorWaitsForRetryInterval(): void
    {
        $lockFactory = $this->createMock(LockFactory::class);
        $lockFactory->expects($this->once())->method('createLocker')->willThrowException(new LockCreateException('No lock', 1796299206));
        $subject = $this->createSubject('14.3.12', $lockFactory);

        try {
            $subject->update();
            self::fail('LockCreateException expected');
        } catch (LockCreateException) {
        }

        self::assertSame(UpdateResult::WaitingForRetry, $subject->update());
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
    }

    #[Test]
    public function latestReleasesAreFetchedForTenMajorVersionsAtMost(): void
    {
        $majorVersions = [];
        for ($version = 100; $version > 10; $version--) {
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

        self::assertSame(['14', '100', '99', '98', '97', '96', '95', '94', '93', '92'], $fetchedMajorVersions);
    }

    #[Test]
    public function updateIsAbortedIfTheRequestsTakeTooLong(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->method('fetchMajorVersions')->willReturnCallback(function (): array {
            usleep(20000);
            return $this->majorVersionsFixture();
        });
        $apiClient->expects($this->never())->method('fetchLatestRelease');
        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299207);

        $this->createSubject('14.3.12', maxDuration: 0.01)->update();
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

    private function storeCurrentData(string $installedVersion, int $majorAge = 0, int $releaseAge = 0, bool $includesSupportedVersions = false): void
    {
        $now = strtotime(self::NOW);
        $this->storage->setMajorVersions($this->majorVersionsFixture(), $now - $majorAge);
        $latestReleases = ['14' => $this->releaseFixture('14.3.12')];
        $this->storage->setLatestReleases($latestReleases, $installedVersion, false, $now - $releaseAge, $includesSupportedVersions);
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
    private function releaseFixture(string $version): array
    {
        return ['version' => $version] + self::loadJsonFixture('latest-release-14.json');
    }

    /**
     * @return \Closure(string): (array<mixed>|null)
     */
    private function releaseOf14(string $version): \Closure
    {
        return fn(string $majorVersion): ?array => $majorVersion === '14' ? $this->releaseFixture($version) : null;
    }

    private function createSubject(string $installedVersion, ?LockFactory $lockFactory = null, float $maxDuration = 10.0, bool $fetchSupportedVersions = false): UpdateService
    {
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
