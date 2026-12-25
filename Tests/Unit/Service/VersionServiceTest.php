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
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersion;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Service\StatusCalculator;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\VersionService;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class VersionServiceTest extends UnitTestCase
{
    use TestDataTrait;

    private const TODAY = '2026-11-30 12:00:00';

    private StatusStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = new StatusStorage($this->createInMemoryRegistry());
    }

    #[Test]
    public function installedVersionContainsLatestReleaseAndSupport(): void
    {
        $status = $this->createStatus('14.3.10', new \DateTimeImmutable('2029-06-30T00:00:00+02:00'));

        $installedVersion = $this->createSubject($status)->getInstalledVersion();

        self::assertNotNull($installedVersion);
        self::assertSame('14.3.10', $installedVersion->version);
        self::assertSame('14.3.12', $installedVersion->latestRelease);
        self::assertFalse($installedVersion->isUpToDate);
        self::assertSame('2029-06-30', $installedVersion->support?->endDate->format('Y-m-d'));
        self::assertTrue($installedVersion->support->isActive);
        self::assertSame(943, $installedVersion->support->remainingDays);
    }

    #[Test]
    public function supportOfInstalledVersionIsTheRegularSupportAlsoInEltsPeriod(): void
    {
        $status = $this->createStatus('12.4.52', new \DateTimeImmutable('2026-04-30T00:00:00+02:00'));

        $support = $this->createSubject($status)->getInstalledVersion()?->support;

        self::assertSame('2026-04-30', $support?->endDate->format('Y-m-d'));
        self::assertFalse($support->isActive);
    }

    #[Test]
    public function installedVersionIsUnknownWithoutStatus(): void
    {
        self::assertNull($this->createSubject()->getInstalledVersion());
    }

    #[Test]
    public function installedVersionWithoutKnownValuesContainsNull(): void
    {
        $status = new InstalledVersionStatus('14.2.0', '14', null, null, null);

        $installedVersion = $this->createSubject($status)->getInstalledVersion();

        self::assertNotNull($installedVersion);
        self::assertNull($installedVersion->latestRelease);
        self::assertNull($installedVersion->isUpToDate);
        self::assertNull($installedVersion->support);
    }

    /**
     * @return iterable<string, array{string, bool, bool|null}>
     */
    public static function upToDateDataProvider(): iterable
    {
        yield 'latest release, current data' => ['14.3.12', false, true];
        yield 'latest release, outdated data' => ['14.3.12', true, null];
        yield 'older release, current data' => ['14.3.11', false, false];
        yield 'older release, outdated data' => ['14.3.11', true, false];
    }

    #[Test]
    #[DataProvider('upToDateDataProvider')]
    public function installedVersionIsOnlyUpToDateWithCurrentData(string $version, bool $isDataOutdated, ?bool $expected): void
    {
        $outdatedCheckAt = $isDataOutdated ? new \DateTimeImmutable('2026-11-01') : null;
        $status = $this->createStatus($version, outdatedCheckAt: $outdatedCheckAt);

        self::assertSame($expected, $this->createSubject($status)->getInstalledVersion()?->isUpToDate);
    }

    /**
     * @return iterable<string, array{string, bool|null}>
     */
    public static function missingSecurityFixesDataProvider(): iterable
    {
        yield 'update with security fixes available' => ['14.3.11', true];
        yield 'only updates without security fixes available' => ['14.3.11', false];
        yield 'unknown' => ['14.3.11', null];
        yield 'up to date' => ['14.3.12', false];
    }

    #[Test]
    #[DataProvider('missingSecurityFixesDataProvider')]
    public function installedVersionTellsWhetherSecurityFixesAreMissing(string $version, ?bool $isMissingSecurityFixes): void
    {
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $status = new InstalledVersionStatus($version, '14', $release, null, null, isMissingSecurityFixes: $isMissingSecurityFixes);

        $installedVersion = $this->createSubject($status)->getInstalledVersion();

        self::assertNotNull($installedVersion);
        self::assertSame($isMissingSecurityFixes, $installedVersion->isMissingSecurityFixes);
        self::assertSame($version === '14.3.12', $installedVersion->isUpToDate);
    }

    /**
     * @return iterable<string, array{string, bool|null, bool|null}>
     */
    public static function outdatedSecurityFixesDataProvider(): iterable
    {
        yield 'update with security fixes available' => ['14.3.11', true, true];
        yield 'only updates without security fixes were available' => ['14.3.11', false, null];
        yield 'unknown' => ['14.3.11', null, null];
        yield 'was up to date' => ['14.3.12', false, null];
    }

    /**
     * A security release can have been published since the last check, but missing security fixes stay missing.
     */
    #[Test]
    #[DataProvider('outdatedSecurityFixesDataProvider')]
    public function missingSecurityFixesAreNotRuledOutByOutdatedData(string $version, ?bool $isMissingSecurityFixes, ?bool $expected): void
    {
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $status = new InstalledVersionStatus(
            $version,
            '14',
            $release,
            null,
            null,
            outdatedCheckAt: new \DateTimeImmutable('2026-11-01'),
            isMissingSecurityFixes: $isMissingSecurityFixes,
        );

        $installedVersion = $this->createSubject($status)->getInstalledVersion();

        self::assertNotNull($installedVersion);
        self::assertSame($expected, $installedVersion->isMissingSecurityFixes);
        self::assertSame($version === '14.3.12' ? null : false, $installedVersion->isUpToDate);
    }

    #[Test]
    public function majorVersionContainsSupportPeriods(): void
    {
        $this->storeMajorVersions();

        $majorVersion = $this->createSubject()->getMajorVersions()[2];

        self::assertSame(12, $majorVersion->number);
        self::assertSame('TYPO3 12 ELTS', $majorVersion->title);
        self::assertSame('12.4', $majorVersion->ltsVersion);
        self::assertSame('2026-04-30', $majorVersion->ltsSupport->endDate->format('Y-m-d'));
        self::assertFalse($majorVersion->ltsSupport->isActive);
        self::assertSame(-214, $majorVersion->ltsSupport->remainingDays);
        self::assertSame('2030-04-30', $majorVersion->eltsSupport?->endDate->format('Y-m-d'));
        self::assertTrue($majorVersion->eltsSupport->isActive);
        self::assertSame(1247, $majorVersion->eltsSupport->remainingDays);
    }

    #[Test]
    public function majorVersionsAreSortedAndStartWithTypo3Version7(): void
    {
        $majorVersions = [];
        foreach ([6.2, 7, 14, 4.5, 15, 13] as $version) {
            $majorVersions[] = ['version' => $version, 'maintained_until' => '2030-12-31T00:00:00+01:00'];
        }
        $this->storage->setMajorVersions($majorVersions, 0);

        $numbers = array_map(
            static fn(MajorVersion $majorVersion): int => $majorVersion->number,
            $this->createSubject()->getMajorVersions()
        );

        self::assertSame([15, 14, 13, 7], $numbers);
    }

    #[Test]
    public function majorVersionBeforeLtsReleaseIsIncluded(): void
    {
        $this->storage->setMajorVersions([['version' => 15, 'maintained_until' => '2030-12-31T00:00:00+01:00']], 0);

        $majorVersion = $this->createSubject()->getMajorVersions()[0];

        self::assertNull($majorVersion->ltsVersion);
        self::assertTrue($majorVersion->ltsSupport->isActive);
        self::assertNull($majorVersion->eltsSupport);
    }

    #[Test]
    public function latestReleasesContainStoredReleasesNewestFirst(): void
    {
        $this->storage->setLatestReleases(
            [
                '13' => ['version' => '13.4.40', 'date' => '2026-11-17T10:47:48+01:00'],
                '14' => ['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00'],
            ],
            '14.3.12',
            0
        );

        self::assertSame([14 => '14.3.12', 13 => '13.4.40'], $this->createSubject()->getLatestReleases());
    }

    #[Test]
    public function listsAreEmptyWithoutData(): void
    {
        self::assertSame([], $this->createSubject()->getMajorVersions());
        self::assertSame([], $this->createSubject()->getLatestReleases());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function pageCacheDataProvider(): iterable
    {
        yield 'noon' => [self::TODAY, 43200];
        yield 'last second of the day' => ['2026-11-30 23:59:59', 1];
        yield 'day with 25 hours' => ['2026-10-25 01:00:00', 86400];
    }

    #[Test]
    #[DataProvider('pageCacheDataProvider')]
    public function registerPageCacheLimitsLifetimeToMidnightAndAddsCacheTag(string $today, int $expectedLifetime): void
    {
        $cacheDataCollector = new CacheDataCollector();
        $request = (new ServerRequest())->withAttribute('frontend.cache.collector', $cacheDataCollector);

        $this->createSubject(today: $today)->registerPageCache($request);

        self::assertSame($expectedLifetime, $cacheDataCollector->resolveLifetime());
        $tagNames = array_map(static fn(CacheTag $cacheTag): string => $cacheTag->name, $cacheDataCollector->getCacheTags());
        self::assertSame([VersionService::CACHE_TAG], $tagNames);
    }

    #[Test]
    public function registerPageCacheIgnoresRequestsWithoutCacheDataCollector(): void
    {
        $request = new ServerRequest();

        $this->createSubject()->registerPageCache($request);

        self::assertSame([], $request->getAttributes());
    }

    private function storeMajorVersions(): void
    {
        $majorVersions = self::loadJsonFixture('major.json');
        $this->storage->setMajorVersions(array_values(array_filter($majorVersions, is_array(...))), 0);
    }

    private function createStatus(
        string $installedVersion,
        ?\DateTimeImmutable $supportEnd = null,
        ?\DateTimeImmutable $outdatedCheckAt = null,
    ): InstalledVersionStatus {
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        return new InstalledVersionStatus($installedVersion, '14', $release, $supportEnd, null, outdatedCheckAt: $outdatedCheckAt);
    }

    private function createSubject(?InstalledVersionStatus $status = null, string $today = self::TODAY): VersionService
    {
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);
        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable($today, new \DateTimeZone('Europe/Berlin'))));
        return new VersionService($this->storage, new StatusCalculator(), $statusProvider, $context);
    }
}
