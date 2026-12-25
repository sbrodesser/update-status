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
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BackendBadgeBuilderTest extends UnitTestCase
{
    #[Test]
    public function outdatedVersionGetsRedBadgeWithLatestRelease(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($this->createStatus('14.3.11', 900));

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger', 'tooltip' => "status.securityFixesUnknown\nstatus.lastFetch 24.12.2026 14:00"]], $badges);
    }

    /**
     * @return iterable<string, array{bool|null, string, string}>
     */
    public static function securityFixesDataProvider(): iterable
    {
        yield 'with security fixes' => [true, 'danger', 'status.withSecurityFixes'];
        yield 'without security fixes' => [false, 'warning', 'status.withBugFixes'];
        yield 'not checked yet' => [null, 'danger', 'status.securityFixesUnknown'];
    }

    /**
     * The color alone doesn't tell why the update is important.
     */
    #[Test]
    #[DataProvider('securityFixesDataProvider')]
    public function updateBadgeTellsWhetherSecurityFixesAreMissing(?bool $isMissingSecurityFixes, string $expectedState, string $expectedTooltip): void
    {
        $status = new InstalledVersionStatus(
            '14.3.11',
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            900,
            isMissingSecurityFixes: $isMissingSecurityFixes,
            releasesFetchedAt: new \DateTimeImmutable('2026-12-24 14:00:00'),
        );

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => $expectedState, 'tooltip' => $expectedTooltip . "\nstatus.lastFetch 24.12.2026 14:00"]], $badges);
    }

    #[Test]
    public function updateBadgeHasNoTimeWithoutKnownTimeOfTheLastFetch(): void
    {
        $status = new InstalledVersionStatus('14.3.11', '14', new Release('14.3.12', new \DateTimeImmutable('2026-11-17')), null, 900);

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger', 'tooltip' => 'status.securityFixesUnknown']], $badges);
    }

    /**
     * The same warning as without a known update, as a security release can have been published since then in both cases.
     */
    #[Test]
    public function updateWithoutSecurityFixesIsReplacedByWarningIfDataIsOutdated(): void
    {
        $lastCheck = new \DateTimeImmutable('2026-11-20 12:00:00');
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $status = new InstalledVersionStatus(
            '14.3.11',
            '14',
            $release,
            null,
            900,
            outdatedCheckAt: $lastCheck,
            isMissingSecurityFixes: false,
            releasesFetchedAt: $lastCheck,
        );

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([[
            'text' => 'status.unknown 20.11.2026',
            'state' => 'warning',
            'tooltip' => 'status.outdated 14.3.12',
        ]], $badges);
    }

    #[Test]
    public function remainingDaysAreHiddenIfDisabledEvenBelowThreshold(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($this->createStatus('14.3.12', 30));

        self::assertSame([['text' => 'status.upToDate', 'state' => 'success', 'tooltip' => 'status.lastFetch 24.12.2026 14:00']], $badges);
    }

    #[Test]
    public function upToDateBadgeHasNoTooltipWithoutKnownTimeOfTheLastFetch(): void
    {
        $status = new InstalledVersionStatus('14.3.12', '14', new Release('14.3.12', new \DateTimeImmutable('2026-11-17')), null, 900);

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.upToDate', 'state' => 'success']], $badges);
    }

    /**
     * @return iterable<string, array{int, int|null, array{text: string, state: string}}>
     */
    public static function outdatedDataWithoutSupportDataProvider(): iterable
    {
        yield 'ELTS period' => [-1, 900, ['text' => 'status.eltsAvailable 30.06.2032', 'state' => 'info']];
        yield 'no support' => [-1, null, ['text' => 'status.noSecuritySupport 14', 'state' => 'danger']];
    }

    /**
     * @param array{text: string, state: string} $expectedSupportBadge
     */
    #[Test]
    #[DataProvider('outdatedDataWithoutSupportDataProvider')]
    public function outdatedDataIsShownTogetherWithEndedSupport(int $remainingDays, ?int $eltsRemainingDays, array $expectedSupportBadge): void
    {
        $status = $this->createStatus('14.3.12', $remainingDays, $eltsRemainingDays, new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings())->build($status);

        self::assertSame([['text' => 'status.unknown 20.11.2026', 'state' => 'warning'], $expectedSupportBadge], $badges);
    }

    #[Test]
    public function eltsNoticeIsHiddenIfDaysAreDisabled(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($this->createStatus('14.3.11', -1, 900));

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger', 'tooltip' => "status.securityFixesUnknown\nstatus.lastFetch 24.12.2026 14:00"]], $badges);
    }

    #[Test]
    public function warningIsShownWithoutSecuritySupportEvenIfDaysAreDisabled(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false, warningText: 'Kein Support für %s'))
            ->build($this->createStatus('14.3.12', -1));

        self::assertSame([['text' => 'Kein Support für 14', 'state' => 'danger']], $badges);
    }

    #[Test]
    public function noBadgesAreShownWithoutKnownLatestRelease(): void
    {
        $status = new InstalledVersionStatus('14.3.12', '14', null, null, 900);

        $badges = $this->createSubject(new ExtensionSettings())->build($status);

        self::assertSame([], $badges);
    }

    #[Test]
    public function onlyTheUpdateIsShownWithoutKnownEndOfSupport(): void
    {
        $badges = $this->createSubject(new ExtensionSettings())->build($this->createStatus('14.2.0', null));

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger', 'tooltip' => "status.securityFixesUnknown\nstatus.lastFetch 24.12.2026 14:00"]], $badges);
    }

    #[Test]
    public function upToDateIsReplacedByWarningIfDataIsOutdated(): void
    {
        $status = $this->createStatus('14.3.12', 900, lastCheck: new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.unknown 20.11.2026', 'state' => 'warning']], $badges);
    }

    #[Test]
    public function updateThatCanContainSecurityFixesIsStillShownIfDataIsOutdated(): void
    {
        $status = $this->createStatus('14.3.11', 900, lastCheck: new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger', 'tooltip' => "status.securityFixesUnknown\nstatus.lastFetch 20.11.2026 12:00"]], $badges);
    }

    private function createStatus(
        string $installedVersion,
        ?int $remainingDays,
        ?int $eltsRemainingDays = null,
        ?\DateTimeImmutable $lastCheck = null,
    ): InstalledVersionStatus {
        return new InstalledVersionStatus(
            $installedVersion,
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            $remainingDays,
            $eltsRemainingDays !== null ? new \DateTimeImmutable('2032-06-30') : null,
            $eltsRemainingDays,
            $lastCheck,
            releasesFetchedAt: $lastCheck ?? new \DateTimeImmutable('2026-12-24 14:00:00'),
        );
    }

    private function createSubject(ExtensionSettings $settings): BackendBadgeBuilder
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('formatDate')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('d.m.Y'));
        $labelService->method('formatTime')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('H:i'));
        $labelService->method('format')->willReturnCallback(
            static function (string $key, string $configuredText = '', string|int|null $argument = null): string {
                if ($configuredText !== '') {
                    return sprintf($configuredText, $argument);
                }
                return $key === 'status.lastFetch' ? $key . ' %1$s %2$s' : trim($key . ' ' . $argument);
            }
        );
        return new BackendBadgeBuilder($settings, new StatusTexts($settings, $labelService));
    }
}
