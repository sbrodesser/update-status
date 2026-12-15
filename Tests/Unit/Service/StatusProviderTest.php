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
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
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
    public function versionCountsDaysUntilEndOfMaintenance(): void
    {
        $this->storeReleases('13.4.39');

        $status = $this->createSubject('13.4.39')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertFalse($status->isUpToDate());
        self::assertSame('13.4.40', $status->latestRelease?->version);
        // 2026-11-30 until 2027-12-31
        self::assertSame(396, $status->remainingDays);
        self::assertSame('2027-12-31', $status->supportEnd?->format('Y-m-d'));
        self::assertTrue($status->hasSecuritySupport());
        self::assertFalse($status->isEltsPeriod());
    }

    #[Test]
    public function eltsPeriodStartsAfterEndOfMaintenance(): void
    {
        $this->storeReleases('12.4.52');

        $status = $this->createSubject('12.4.52')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertTrue($status->isUpToDate());
        // 2026-04-30 until 2026-11-30
        self::assertSame(-214, $status->remainingDays);
        self::assertSame('2026-04-30', $status->supportEnd?->format('Y-m-d'));
        self::assertSame('2030-04-30', $status->eltsEnd?->format('Y-m-d'));
        self::assertSame(1247, $status->eltsRemainingDays);
        self::assertFalse($status->hasSecuritySupport());
        self::assertTrue($status->isEltsPeriod());
    }

    #[Test]
    public function eltsPeriodEndsAfterEndOfElts(): void
    {
        $status = $this->createSubject('9.5.31')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertSame('2025-09-30', $status->eltsEnd?->format('Y-m-d'));
        self::assertFalse($status->hasSecuritySupport());
        self::assertFalse($status->isEltsPeriod());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function supersededMinorVersionDataProvider(): iterable
    {
        yield 'during regular support of the LTS version' => ['13.3.1'];
        yield 'during ELTS of the LTS version' => ['12.3.0'];
    }

    /**
     * Only the LTS version gets security updates once it is released, sprint releases only until the next one.
     */
    #[Test]
    #[DataProvider('supersededMinorVersionDataProvider')]
    public function minorVersionBeforeTheLtsVersionHasNoSecuritySupport(string $installedVersion): void
    {
        $this->storeReleases($installedVersion);

        $status = $this->createSubject($installedVersion)->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertFalse($status->isUpToDate());
        self::assertTrue($status->isSupersededMinorVersion);
        self::assertFalse($status->hasSecuritySupport());
        self::assertNull($status->supportEnd);
        self::assertNull($status->remainingDays);
        self::assertNull($status->eltsEnd);
        self::assertFalse($status->isEltsPeriod());
    }

    #[Test]
    public function latestSprintReleaseBeforeTheLtsVersionHasUnknownSupport(): void
    {
        $this->storage->setMajorVersions([['version' => 15, 'maintained_until' => '2030-06-30T00:00:00+02:00']], 0);
        $this->storage->setLatestReleases(['15' => ['version' => '15.1.0', 'date' => '2026-11-17T10:47:48+01:00']], '15.1.0', 0);

        $status = $this->createSubject('15.1.0')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertTrue($status->isUpToDate());
        self::assertFalse($status->isSupersededMinorVersion);
        self::assertNull($status->hasSecuritySupport());
    }

    #[Test]
    public function sprintReleaseBeforeTheLatestOneHasNoSecuritySupport(): void
    {
        $this->storage->setMajorVersions([['version' => 15, 'maintained_until' => '2030-06-30T00:00:00+02:00']], 0);
        $this->storage->setLatestReleases(['15' => ['version' => '15.1.0', 'date' => '2026-11-17T10:47:48+01:00']], '15.0.2', 0);

        $status = $this->createSubject('15.0.2')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertTrue($status->isSupersededMinorVersion);
        self::assertFalse($status->hasSecuritySupport());
    }

    #[Test]
    public function endOfSupportWithoutEltsHasNoEltsPeriod(): void
    {
        $this->storage->setMajorVersions([['version' => 11, 'lts' => 11.5, 'maintained_until' => '2024-10-31T00:00:00+01:00']], 0);

        $status = $this->createSubject('11.5.40')->getInstalledVersionStatus();

        self::assertNotNull($status);
        self::assertSame(-760, $status->remainingDays);
        self::assertNull($status->eltsEnd);
        self::assertFalse($status->hasSecuritySupport());
        self::assertFalse($status->isEltsPeriod());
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
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function firstUpdateDataProvider(): iterable
    {
        yield 'nothing stored' => ['13.4.40', false, true];
        yield 'major versions stored' => ['13.4.40', true, false];
        yield 'development version' => ['15.0.0-dev', false, false];
    }

    #[Test]
    #[DataProvider('firstUpdateDataProvider')]
    public function firstUpdateIsAwaitedAsLongAsNoDataIsStored(string $installedVersion, bool $hasMajorVersions, bool $expected): void
    {
        if (!$hasMajorVersions) {
            $this->registryEntries = [];
        }

        self::assertSame($expected, $this->createSubject($installedVersion)->isAwaitingFirstUpdate());
    }

    #[Test]
    public function firstUpdateIsNotAwaitedIfOnlyTheLatestReleaseIsStored(): void
    {
        $this->registryEntries = [];
        $this->storeReleases('13.4.40');

        self::assertFalse($this->createSubject('13.4.40')->isAwaitingFirstUpdate());
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function ageDataProvider(): iterable
    {
        yield 'exactly 2 days' => [2 * 86400, 86400, false];
        yield 'more than 2 days' => [2 * 86400 + 1, 86400, true];
        yield 'short refresh interval' => [2 * 86400, 3600, false];
        yield 'twice the refresh interval' => [10 * 86400, 5 * 86400, false];
        yield 'more than twice the refresh interval' => [10 * 86400 + 1, 5 * 86400, true];
    }

    /**
     * The reason is irrelevant: the command doesn't run or the requests fail.
     */
    #[Test]
    #[DataProvider('ageDataProvider')]
    public function outdatedDataIsMarked(int $age, int $refreshInterval, bool $expected): void
    {
        $now = (new \DateTimeImmutable('2026-11-30 12:00:00', new \DateTimeZone('Europe/Berlin')))->getTimestamp();
        $fetchedAt = $now - $age;
        $this->storeReleases('13.4.40', $fetchedAt);
        $subject = $this->createSubject('13.4.40', new ExtensionSettings(releaseRefreshInterval: $refreshInterval));

        $outdatedCheckAt = $subject->getInstalledVersionStatus()?->outdatedCheckAt;
        $this->storage->startAttempt($now);
        $outdatedCheckAtAfterError = $subject->getInstalledVersionStatus()?->outdatedCheckAt;

        self::assertSame($expected ? $fetchedAt : null, $outdatedCheckAt?->getTimestamp());
        self::assertSame($outdatedCheckAt?->getTimestamp(), $outdatedCheckAtAfterError?->getTimestamp());
    }

    #[Test]
    public function lastErrorMessageIsProvided(): void
    {
        $this->storage->setLastErrorMessage('timeout');

        self::assertSame('timeout', $this->createSubject('13.4.40')->getLastErrorMessage());
    }

    /**
     * Releases of TYPO3 13: 13.4.39 regular, 13.4.40 security, 13.4.41 regular
     *
     * @return iterable<string, array{string, string, SecurityReleaseCheck|null, bool|null}>
     */
    public static function missingSecurityFixesDataProvider(): iterable
    {
        $check = new SecurityReleaseCheck('13', '13.4.41', '13.4.40');
        yield 'up to date' => ['13.4.41', 'regular', null, false];
        yield 'latest release is a security release' => ['13.4.39', 'security', null, true];
        yield 'security release between installed and latest release' => ['13.4.39', 'regular', $check, true];
        yield 'security release installed' => ['13.4.40', 'regular', $check, false];
        yield 'no security release at all' => ['13.4.39', 'regular', new SecurityReleaseCheck('13', '13.4.41', null), false];
        yield 'not checked yet' => ['13.4.39', 'regular', null, null];
        yield 'checked for an older latest release' => ['13.4.39', 'regular', new SecurityReleaseCheck('13', '13.4.40', '13.4.35'), null];
        yield 'checked for another major version' => ['13.4.39', 'regular', new SecurityReleaseCheck('12', '13.4.41', '13.4.35'), null];
        yield 'type unknown, checked' => ['13.4.40', '', $check, false];
    }

    #[Test]
    #[DataProvider('missingSecurityFixesDataProvider')]
    public function missingSecurityFixesAreDetected(string $installedVersion, string $latestType, ?SecurityReleaseCheck $check, ?bool $expected): void
    {
        $latestRelease = ['version' => '13.4.41', 'date' => '2026-12-08T11:48:09+01:00'];
        if ($latestType !== '') {
            $latestRelease['type'] = $latestType;
        }
        $this->storage->setLatestReleases(['13' => $latestRelease], $installedVersion, 0);
        if ($check instanceof SecurityReleaseCheck) {
            $this->storage->setSecurityReleaseCheck($check);
        }

        self::assertSame($expected, $this->createSubject($installedVersion)->getInstalledVersionStatus()?->isMissingSecurityFixes);
    }

    private function storeReleases(string $installedVersion, int $fetchedAt = 0): void
    {
        $this->storage->setLatestReleases(
            [
                '13' => ['version' => '13.4.40', 'date' => '2026-11-17T10:47:48+01:00'],
                '12' => ['version' => '12.4.52', 'date' => '2026-11-17T11:01:25+01:00'],
            ],
            $installedVersion,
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
