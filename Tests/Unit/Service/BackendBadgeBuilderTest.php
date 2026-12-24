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

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger']], $badges);
    }

    #[Test]
    public function updateWithoutSecurityFixesGetsOrangeBadge(): void
    {
        $status = new InstalledVersionStatus(
            '14.3.11',
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            900,
            isMissingSecurityFixes: false,
        );

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'warning']], $badges);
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

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger']], $badges);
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

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger']], $badges);
    }

    #[Test]
    public function upToDateIsReplacedByWarningIfDataIsOutdated(): void
    {
        $status = $this->createStatus('14.3.12', 900, lastCheck: new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.unknown 20.11.2026', 'state' => 'warning']], $badges);
    }

    #[Test]
    public function updateIsStillShownIfDataIsOutdated(): void
    {
        $status = $this->createStatus('14.3.11', 900, lastCheck: new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger']], $badges);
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
