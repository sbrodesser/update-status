<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Domain\Dto;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Domain\Dto\ReleaseState;
use Sbrodesser\UpdateStatus\Domain\Dto\SupportState;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class InstalledVersionStatusTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function upToDateDataProvider(): iterable
    {
        yield 'same version' => ['14.3.12', '14.3.12', true];
        yield 'newer than latest release' => ['14.3.13', '14.3.12', true];
        yield 'older patch release' => ['14.3.11', '14.3.12', false];
        yield 'numeric instead of string comparison' => ['13.4.9', '13.4.40', false];
    }

    #[Test]
    #[DataProvider('upToDateDataProvider')]
    public function isUpToDateComparesVersions(string $installed, string $latest, bool $expected): void
    {
        $release = new Release($latest, new \DateTimeImmutable('2026-11-17'));

        self::assertSame($expected, $this->createStatus($installed, $release, null)->isUpToDate());
    }

    #[Test]
    public function isUpToDateIsUnknownWithoutLatestRelease(): void
    {
        self::assertNull($this->createStatus('14.3.12', null, 10)->isUpToDate());
    }

    #[Test]
    public function hasSecuritySupportDependsOnRemainingDays(): void
    {
        self::assertTrue($this->createStatus('14.3.12', null, 0)->hasSecuritySupport());
        self::assertFalse($this->createStatus('14.3.12', null, -1)->hasSecuritySupport());
        self::assertNull($this->createStatus('14.3.12', null, null)->hasSecuritySupport());
    }

    /**
     * @return iterable<string, array{int|null, int|null, bool}>
     */
    public static function eltsPeriodDataProvider(): iterable
    {
        yield 'regular support' => [0, 900, false];
        yield 'first day of ELTS' => [-1, 900, true];
        yield 'last day of ELTS' => [-900, 0, true];
        yield 'after ELTS' => [-901, -1, false];
        yield 'no ELTS' => [-1, null, false];
        yield 'unknown support' => [null, null, false];
    }

    #[Test]
    #[DataProvider('eltsPeriodDataProvider')]
    public function eltsPeriodIsBetweenEndOfMaintenanceAndEndOfElts(?int $remainingDays, ?int $eltsRemainingDays, bool $expected): void
    {
        $status = $this->createStatus('14.3.12', null, $remainingDays, $eltsRemainingDays);

        self::assertSame($expected, $status->isEltsPeriod());
    }

    #[Test]
    public function supersededMinorVersionHasNoSecuritySupportAndNoEltsPeriod(): void
    {
        $status = new InstalledVersionStatus('14.2.0', '14', null, null, null, new \DateTimeImmutable('2032-06-30'), 900, null, true);

        self::assertFalse($status->hasSecuritySupport());
        self::assertFalse($status->isEltsPeriod());
    }

    /**
     * A security release can have been published since the last check, just as if the installed version was up to date.
     */
    #[Test]
    public function updateWithoutSecurityFixesIsUnverifiedIfDataIsTooOld(): void
    {
        $status = new InstalledVersionStatus(
            '14.3.11',
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            10,
            outdatedCheckAt: new \DateTimeImmutable('2026-11-20'),
            isMissingSecurityFixes: false,
        );

        self::assertSame(ReleaseState::Unverified, $status->releaseState());
    }

    /**
     * @return iterable<string, array{string, string|null, int|null, bool, bool, ReleaseState}>
     */
    public static function releaseStateDataProvider(): iterable
    {
        yield 'no latest release' => ['14.3.12', null, 10, false, false, ReleaseState::Unknown];
        yield 'up to date' => ['14.3.12', '14.3.12', 10, false, false, ReleaseState::UpToDate];
        yield 'up to date with unknown support' => ['14.3.12', '14.3.12', null, false, false, ReleaseState::UpToDate];
        yield 'up to date, data too old' => ['14.3.12', '14.3.12', 10, true, false, ReleaseState::Unverified];
        yield 'up to date without support, data too old' => ['14.3.12', '14.3.12', -1, true, false, ReleaseState::Unverified];
        yield 'up to date without support' => ['14.3.12', '14.3.12', -1, false, false, ReleaseState::UpToDateWithoutSupport];
        yield 'up to date, superseded minor version' => ['14.2.0', '14.2.0', 10, false, true, ReleaseState::UpToDateWithoutSupport];
        yield 'outdated' => ['14.3.11', '14.3.12', 10, false, false, ReleaseState::Outdated];
        yield 'outdated, data too old' => ['14.3.11', '14.3.12', 10, true, false, ReleaseState::Outdated];
    }

    #[Test]
    #[DataProvider('releaseStateDataProvider')]
    public function releaseStateCombinesVersionComparisonAgeOfDataAndSupport(
        string $installed,
        ?string $latest,
        ?int $remainingDays,
        bool $isDataTooOld,
        bool $isSupersededMinorVersion,
        ReleaseState $expected,
    ): void {
        $status = new InstalledVersionStatus(
            $installed,
            '14',
            $latest !== null ? new Release($latest, new \DateTimeImmutable('2026-11-17')) : null,
            null,
            $remainingDays,
            outdatedCheckAt: $isDataTooOld ? new \DateTimeImmutable('2026-11-01') : null,
            isSupersededMinorVersion: $isSupersededMinorVersion,
        );

        self::assertSame($expected, $status->releaseState());
    }

    /**
     * @return iterable<string, array{bool|null, ReleaseState}>
     */
    public static function missingSecurityFixesDataProvider(): iterable
    {
        yield 'security fixes missing' => [true, ReleaseState::Outdated];
        yield 'unknown whether security fixes are missing' => [null, ReleaseState::Outdated];
        yield 'no security fixes missing' => [false, ReleaseState::OutdatedWithoutSecurityFixes];
    }

    #[Test]
    #[DataProvider('missingSecurityFixesDataProvider')]
    public function updateWithoutSecurityFixesHasItsOwnState(?bool $isMissingSecurityFixes, ReleaseState $expected): void
    {
        $status = new InstalledVersionStatus(
            '14.3.11',
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            10,
            isMissingSecurityFixes: $isMissingSecurityFixes,
        );

        self::assertSame($expected, $status->releaseState());
    }

    /**
     * @return iterable<string, array{int|null, int|null, bool, SupportState}>
     */
    public static function supportStateDataProvider(): iterable
    {
        yield 'unknown' => [null, null, false, SupportState::Unknown];
        yield 'regular support' => [10, 900, false, SupportState::Active];
        yield 'last day of regular support' => [0, 900, false, SupportState::Active];
        yield 'ELTS period' => [-1, 900, false, SupportState::Elts];
        yield 'after ELTS' => [-901, -1, false, SupportState::Ended];
        yield 'no ELTS' => [-1, null, false, SupportState::Ended];
        yield 'superseded minor version' => [10, 900, true, SupportState::Ended];
        yield 'superseded minor version with unknown support' => [null, null, true, SupportState::Ended];
    }

    #[Test]
    #[DataProvider('supportStateDataProvider')]
    public function supportStateDistinguishesRegularSupportEltsAndEnd(
        ?int $remainingDays,
        ?int $eltsRemainingDays,
        bool $isSupersededMinorVersion,
        SupportState $expected,
    ): void {
        $status = new InstalledVersionStatus(
            '14.3.12',
            '14',
            null,
            null,
            $remainingDays,
            $eltsRemainingDays !== null ? new \DateTimeImmutable('2032-06-30') : null,
            $eltsRemainingDays,
            isSupersededMinorVersion: $isSupersededMinorVersion,
        );

        self::assertSame($expected, $status->supportState());
    }

    private function createStatus(string $installedVersion, ?Release $release, ?int $remainingDays, ?int $eltsRemainingDays = null): InstalledVersionStatus
    {
        $eltsEnd = $eltsRemainingDays !== null ? new \DateTimeImmutable('2032-06-30') : null;
        return new InstalledVersionStatus($installedVersion, '14', $release, null, $remainingDays, $eltsEnd, $eltsRemainingDays);
    }
}
