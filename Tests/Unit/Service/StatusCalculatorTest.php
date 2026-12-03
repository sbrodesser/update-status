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
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Service\StatusCalculator;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class StatusCalculatorTest extends UnitTestCase
{
    private StatusCalculator $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new StatusCalculator();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function majorKeyDataProvider(): iterable
    {
        yield 'current LTS' => ['14.3.12', '14'];
        yield 'two digit patch' => ['13.4.40', '13'];
        yield 'development version' => ['15.0.0-dev', '15'];
        yield 'old branch with minor' => ['6.2.14', '6.2'];
    }

    #[Test]
    #[DataProvider('majorKeyDataProvider')]
    public function majorKeyReturnsBranchOfVersion(string $version, string $expected): void
    {
        self::assertSame($expected, $this->subject->majorKey($version));
    }

    #[Test]
    public function isDevelopmentVersionDetectsDevSuffix(): void
    {
        self::assertTrue($this->subject->isDevelopmentVersion('15.0.0-dev'));
        self::assertFalse($this->subject->isDevelopmentVersion('14.3.12'));
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function remainingDaysDataProvider(): iterable
    {
        yield 'end in the future' => ['2026-11-30 15:00:00', '2026-12-31T00:00:00+01:00', 31];
        yield 'end tomorrow' => ['2026-11-30 23:59:00', '2026-12-01T00:00:00+01:00', 1];
        yield 'end today' => ['2026-11-30 08:00:00', '2026-11-30T00:00:00+01:00', 0];
        yield 'end yesterday' => ['2026-11-30 08:00:00', '2026-11-29T00:00:00+01:00', -1];
        yield 'end in different time zone' => ['2026-06-29 12:00:00', '2026-06-30T00:00:00+02:00', 1];
    }

    #[Test]
    #[DataProvider('remainingDaysDataProvider')]
    public function remainingDaysCountsCalendarDays(string $today, string $end, int $expected): void
    {
        $todayDate = new \DateTimeImmutable($today, new \DateTimeZone('Europe/Berlin'));

        $endDate = new \DateTimeImmutable($end);

        self::assertSame($expected, $this->subject->remainingDays($endDate, $todayDate));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function timeZoneDataProvider(): iterable
    {
        yield 'same as the API' => ['Europe/Berlin'];
        yield 'UTC' => ['UTC'];
        yield 'west of the API' => ['America/New_York'];
        yield 'east of the API' => ['Asia/Tokyo'];
    }

    #[Test]
    #[DataProvider('timeZoneDataProvider')]
    public function lastDayIsTheDateOfTheApiInEveryTimeZone(string $timeZone): void
    {
        $today = new \DateTimeImmutable('2027-12-31 12:00:00', new \DateTimeZone($timeZone));
        $end = new \DateTimeImmutable('2027-12-31T00:00:00+01:00');

        self::assertSame(0, $this->subject->remainingDays($end, $today));
    }

    #[Test]
    public function supportEndIsTheEndOfElts(): void
    {
        $majorVersion = $this->createMajorVersion('2026-04-30', '2030-04-30');

        self::assertSame('2030-04-30', $this->subject->supportEnd($majorVersion)->format('Y-m-d'));
    }

    #[Test]
    public function supportEndFallsBackToMaintenanceDateWithoutEltsDate(): void
    {
        $majorVersion = $this->createMajorVersion('2026-04-30', null);

        self::assertSame('2026-04-30', $this->subject->supportEnd($majorVersion)->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string|null, string, bool}>
     */
    public static function isSupportedDataProvider(): iterable
    {
        yield 'regular support' => ['2030-04-30', '2026-04-30', true];
        yield 'ELTS period' => ['2030-04-30', '2026-11-30', true];
        yield 'last day of ELTS' => ['2030-04-30', '2030-04-30', true];
        yield 'after ELTS' => ['2030-04-30', '2030-05-01', false];
        yield 'after support without ELTS' => [null, '2026-05-01', false];
    }

    #[Test]
    #[DataProvider('isSupportedDataProvider')]
    public function isSupportedUntilEndOfElts(?string $eltsUntil, string $today, bool $expected): void
    {
        $majorVersion = $this->createMajorVersion('2026-04-30', $eltsUntil);

        self::assertSame($expected, $this->subject->isSupported($majorVersion, new \DateTimeImmutable($today . ' 12:00:00')));
    }

    /**
     * @return iterable<string, array{string, bool, int}>
     */
    public static function supportPeriodDataProvider(): iterable
    {
        yield 'end in the future' => ['2027-12-31', true, 396];
        yield 'last day' => ['2026-11-30', true, 0];
        yield 'ended yesterday' => ['2026-11-29', false, -1];
        yield 'ended long ago' => ['2025-11-19', false, -376];
    }

    #[Test]
    #[DataProvider('supportPeriodDataProvider')]
    public function supportPeriodEndsAfterTheLastDay(string $end, bool $isActive, int $remainingDays): void
    {
        $today = new \DateTimeImmutable('2026-11-30 15:00:00', new \DateTimeZone('Europe/Berlin'));

        $supportPeriod = $this->subject->supportPeriod(new \DateTimeImmutable($end . 'T00:00:00+01:00'), $today);

        self::assertSame($end, $supportPeriod->endDate->format('Y-m-d'));
        self::assertSame($isActive, $supportPeriod->isActive);
        self::assertSame($remainingDays, $supportPeriod->remainingDays);
    }

    #[Test]
    #[DataProvider('timeZoneDataProvider')]
    public function endDateIsMidnightInTheTimeZoneOfToday(string $timeZone): void
    {
        $today = new \DateTimeImmutable('2026-11-30 15:00:00', new \DateTimeZone($timeZone));

        $endDate = $this->subject->supportPeriod(new \DateTimeImmutable('2027-12-31T00:00:00+01:00'), $today)->endDate;

        self::assertSame('2027-12-31 00:00:00 ' . $timeZone, $endDate->format('Y-m-d H:i:s e'));
    }

    /**
     * @return iterable<string, array{string, string|null, bool}>
     */
    public static function ltsReleaseDataProvider(): iterable
    {
        yield 'LTS version' => ['14.3.12', '14.3', true];
        yield 'minor version before' => ['14.2.0', '14.3', false];
        yield 'minor version with the same first digit' => ['14.30.0', '14.3', false];
        yield 'no LTS version yet' => ['15.1.0', null, false];
    }

    #[Test]
    #[DataProvider('ltsReleaseDataProvider')]
    public function isLtsReleaseComparesMinorVersion(string $version, ?string $ltsVersion, bool $expected): void
    {
        $majorVersion = new MajorVersionData('14', 'TYPO3 14', $ltsVersion, new \DateTimeImmutable('2029-06-30'), null);

        self::assertSame($expected, $this->subject->isLtsRelease($version, $majorVersion));
    }

    /**
     * @return iterable<string, array{string, string|null, string|null, bool}>
     */
    public static function supersededMinorVersionDataProvider(): iterable
    {
        yield 'LTS version' => ['14.3.0', '14.3', '14.3.12', false];
        yield 'minor version before the LTS version' => ['14.2.0', '14.3', '14.3.12', true];
        yield 'minor version before the LTS version without known release' => ['14.2.0', '14.3', null, true];
        yield 'latest sprint release' => ['14.2.0', null, '14.2.0', false];
        yield 'patch release of the latest sprint release' => ['14.2.1', null, '14.2.0', false];
        yield 'sprint release before the latest one' => ['14.1.0', null, '14.2.0', true];
        yield 'numeric instead of string comparison' => ['14.9.0', null, '14.10.0', true];
        yield 'pre-release of the next sprint release' => ['14.1.0', null, '14.2.0-rc1', true];
        yield 'newer than the known release' => ['14.3.0', null, '14.2.0', false];
        yield 'nothing known' => ['14.2.0', null, null, false];
    }

    #[Test]
    #[DataProvider('supersededMinorVersionDataProvider')]
    public function minorVersionIsSupersededByLtsVersionOrNewerSprintRelease(string $version, ?string $ltsVersion, ?string $latestRelease, bool $expected): void
    {
        $majorVersion = new MajorVersionData('14', 'TYPO3 14', $ltsVersion, new \DateTimeImmutable('2029-06-30'), null);
        $release = $latestRelease !== null ? new Release($latestRelease, new \DateTimeImmutable('2026-11-17')) : null;

        self::assertSame($expected, $this->subject->isSupersededMinorVersion($version, $majorVersion, $release));
    }

    #[Test]
    public function minorVersionIsNotSupersededWithoutMajorVersionData(): void
    {
        self::assertFalse($this->subject->isSupersededMinorVersion('14.2.0', null, null));
        self::assertTrue($this->subject->isSupersededMinorVersion('14.2.0', null, new Release('14.3.1', new \DateTimeImmutable('2026-11-17'))));
    }

    private function createMajorVersion(string $maintainedUntil, ?string $eltsUntil): MajorVersionData
    {
        return new MajorVersionData(
            '12',
            'TYPO3 12 ELTS',
            '12.4',
            new \DateTimeImmutable($maintainedUntil),
            $eltsUntil !== null ? new \DateTimeImmutable($eltsUntil) : null,
        );
    }
}
