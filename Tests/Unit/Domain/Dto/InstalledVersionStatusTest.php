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
        $release = new Release($latest, new \DateTimeImmutable('2026-11-17'), true, false);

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

    private function createStatus(string $installedVersion, ?Release $release, ?int $remainingDays): InstalledVersionStatus
    {
        return new InstalledVersionStatus($installedVersion, '14', $release, null, false, $remainingDays);
    }
}
