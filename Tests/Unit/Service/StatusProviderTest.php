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
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Service\StatusCalculator;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class StatusProviderTest extends UnitTestCase
{
    use TestDataTrait;

    private StatusStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = new StatusStorage($this->createInMemoryRegistry());
        $majorVersions = self::loadJsonFixture('major.json');
        $majorVersions = array_values(array_filter($majorVersions, is_array(...)));
        $this->storage->setMajorVersions($majorVersions, 0);
    }

    #[Test]
    public function communityVersionCountsDaysUntilEndOfMaintenance(): void
    {
        $this->storeReleases('13.4.39', false);

        $status = $this->createSubject('13.4.39')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertFalse($status->isElts);
        self::assertFalse($status->isUpToDate());
        self::assertSame('13.4.40', $status->latestRelease?->version);
        // 2026-11-30 until 2027-12-31
        self::assertSame(396, $status->remainingDays);
        self::assertSame('2027-12-31', $status->supportEnd?->format('Y-m-d'));
    }

    #[Test]
    public function eltsVersionCountsDaysUntilEndOfElts(): void
    {
        $this->storeReleases('12.4.52', true);

        $status = $this->createSubject('12.4.52')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertTrue($status->isElts);
        self::assertTrue($status->isUpToDate());
        // 2026-11-30 until 2030-04-30
        self::assertSame(1247, $status->remainingDays);
        self::assertSame('2030-04-30', $status->supportEnd?->format('Y-m-d'));
        self::assertTrue($status->hasSecuritySupport());
    }

    #[Test]
    public function communityVersionOfEltsBranchHasNoSecuritySupport(): void
    {
        $this->storeReleases('12.4.30', false);

        $status = $this->createSubject('12.4.30')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertFalse($status->isElts);
        self::assertFalse($status->hasSecuritySupport());
    }

    #[Test]
    public function supportPeriodOfTheLtsVersionDoesNotApplyToOtherMinorVersions(): void
    {
        $this->storeReleases('13.3.1', false);

        $status = $this->createSubject('13.3.1')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertFalse($status->isUpToDate());
        self::assertNull($status->hasSecuritySupport());
        self::assertNull($status->supportEnd);
    }

    #[Test]
    public function eltsFlagOfAnotherVersionIsIgnored(): void
    {
        $this->storeReleases('12.4.51', true);

        $status = $this->createSubject('12.4.52')->getInstalledVersionStatus();

        self::assertFalse($status?->isElts);
    }

    #[Test]
    public function developmentVersionHasNoStatus(): void
    {
        self::assertNull($this->createSubject('15.0.0-dev')->getInstalledVersionStatus());
    }

    #[Test]
    public function unknownMajorVersionHasNoStatus(): void
    {
        self::assertNull($this->createSubject('99.0.0')->getInstalledVersionStatus());
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function ageDataProvider(): iterable
    {
        yield 'exactly 7 days' => [7 * 86400, 86400, false];
        yield 'more than 7 days' => [7 * 86400 + 1, 86400, true];
        yield 'twice the refresh interval' => [10 * 86400, 5 * 86400, false];
        yield 'more than twice the refresh interval' => [10 * 86400 + 1, 5 * 86400, true];
    }

    #[Test]
    #[DataProvider('ageDataProvider')]
    public function outdatedDataIsMarked(int $age, int $refreshInterval, bool $expected): void
    {
        $fetchedAt = (new \DateTimeImmutable('2026-11-30 12:00:00', new \DateTimeZone('Europe/Berlin')))->getTimestamp() - $age;
        $this->storeReleases('13.4.40', false, $fetchedAt);
        $settings = new ExtensionSettings(releaseRefreshInterval: $refreshInterval);

        $status = $this->createSubject('13.4.40', $settings)->getInstalledVersionStatus();

        self::assertSame($expected ? $fetchedAt : null, $status?->outdatedCheckAt?->getTimestamp());
    }

    private function storeReleases(string $installedVersion, bool $installedVersionIsElts, int $fetchedAt = 0): void
    {
        $this->storage->setLatestReleases(
            [
                '13' => ['version' => '13.4.40', 'date' => '2026-11-17T10:47:48+01:00', 'type' => 'security', 'elts' => false],
                '12' => ['version' => '12.4.52', 'date' => '2026-11-17T11:01:25+01:00', 'type' => 'security', 'elts' => true],
            ],
            $installedVersion,
            $installedVersionIsElts,
            $fetchedAt
        );
    }

    private function createSubject(string $installedVersion, ExtensionSettings $settings = new ExtensionSettings()): StatusProvider
    {
        $typo3Version = self::createStub(Typo3Version::class);
        $typo3Version->method('getVersion')->willReturn($installedVersion);
        $context = new Context();
        $today = new \DateTimeImmutable('2026-11-30 12:00:00', new \DateTimeZone('Europe/Berlin'));
        $context->setAspect('date', new DateTimeAspect($today));

        return new StatusProvider($this->storage, new StatusCalculator(), $typo3Version, $context, $settings);
    }
}
