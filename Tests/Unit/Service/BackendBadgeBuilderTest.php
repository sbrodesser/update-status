<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BackendBadgeBuilderTest extends UnitTestCase
{
    #[Test]
    public function upToDateVersionGetsGreenBadge(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($this->createStatus('14.3.12', 900));

        self::assertSame([['text' => 'status.upToDate', 'state' => 'success']], $badges);
    }

    #[Test]
    public function outdatedVersionGetsRedBadgeWithLatestRelease(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($this->createStatus('14.3.11', 900));

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger']], $badges);
    }

    #[Test]
    public function remainingDaysAreShownIfEnabled(): void
    {
        $badges = $this->createSubject(new ExtensionSettings())->build($this->createStatus('14.3.12', 900));

        self::assertSame(['text' => 'status.remainingDays 900', 'state' => 'success'], $badges[1]);
    }

    #[Test]
    public function remainingDaysBelowThresholdGetWarningState(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(warningThresholdDays: 90))->build($this->createStatus('14.3.12', 90));

        self::assertSame('warning', $badges[1]['state']);
    }

    #[Test]
    public function eltsIsAddedToRemainingDays(): void
    {
        $badges = $this->createSubject(new ExtensionSettings())->build($this->createStatus('14.3.12', 900, true));

        self::assertSame('status.remainingDays 900 (ELTS)', $badges[1]['text']);
    }

    #[Test]
    public function warningIsShownWithoutSecuritySupportEvenIfDaysAreDisabled(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false, warningText: 'Kein Support für %s'))
            ->build($this->createStatus('14.3.12', -1));

        self::assertSame(['text' => 'Kein Support für 14', 'state' => 'danger'], $badges[1]);
    }

    #[Test]
    public function noBadgesAreShownWithoutKnownLatestRelease(): void
    {
        $status = new InstalledVersionStatus('14.3.12', '14', null, null, false, 900);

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
    public function configuredTextsReplaceLabels(): void
    {
        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false, outdatedText: 'Bitte auf %s aktualisieren'))
            ->build($this->createStatus('14.3.11', 900));

        self::assertSame('Bitte auf 14.3.12 aktualisieren', $badges[0]['text']);
    }

    #[Test]
    public function upToDateIsReplacedByWarningIfDataIsOutdated(): void
    {
        $status = $this->createStatus('14.3.12', 900, lastCheck: new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.unknown 2026-11-20', 'state' => 'warning']], $badges);
    }

    #[Test]
    public function updateIsStillShownIfDataIsOutdated(): void
    {
        $status = $this->createStatus('14.3.11', 900, lastCheck: new \DateTimeImmutable('2026-11-20 12:00:00'));

        $badges = $this->createSubject(new ExtensionSettings(showRemainingDays: false))->build($status);

        self::assertSame([['text' => 'status.outdated 14.3.12', 'state' => 'danger']], $badges);
    }

    private function createStatus(string $installedVersion, ?int $remainingDays, bool $isElts = false, ?\DateTimeImmutable $lastCheck = null): InstalledVersionStatus
    {
        return new InstalledVersionStatus(
            $installedVersion,
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17'), true, false),
            null,
            $isElts,
            $remainingDays,
            $lastCheck,
        );
    }

    private function createSubject(ExtensionSettings $settings): BackendBadgeBuilder
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('format')->willReturnCallback(
            static function (string $key, string $configuredText = '', string|int|null $argument = null): string {
                if ($configuredText !== '') {
                    return sprintf($configuredText, $argument);
                }
                return trim($key . ' ' . $argument);
            }
        );
        return new BackendBadgeBuilder($settings, $labelService);
    }
}
