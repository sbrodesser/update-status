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
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class StatusTextsTest extends UnitTestCase
{
    #[Test]
    public function labelsAreUsedWithoutConfiguredTexts(): void
    {
        $subject = $this->createSubject(new ExtensionSettings());
        $status = $this->createStatus();

        self::assertSame('status.noData', $subject->noDataText());
        self::assertSame('status.upToDate', $subject->upToDateText());
        self::assertSame('status.lastFetchTime 24.12.2026 14:00', $subject->lastFetchTimeText($status));
        self::assertSame('status.lastFetch 24.12.2026 14:00', $subject->lastFetchText($status));
        self::assertSame('status.outdated 14.3.12', $subject->outdatedText($status));
        self::assertSame('status.remainingDays 30', $subject->remainingDaysText(30));
        self::assertSame('status.eltsAvailable 30.06.2032', $subject->eltsText($status));
        self::assertSame('status.unknown 20.11.2026', $subject->unknownText($status));
        self::assertSame('status.noSecuritySupport 14', $subject->noSecuritySupportText($status));
    }

    /**
     * @return iterable<string, array{bool|null, string}>
     */
    public static function securityFixesDataProvider(): iterable
    {
        yield 'missing' => [true, 'status.withSecurityFixes'];
        yield 'not missing' => [false, 'status.withBugFixes'];
        yield 'unknown' => [null, 'status.securityFixesUnknown'];
    }

    #[Test]
    #[DataProvider('securityFixesDataProvider')]
    public function securityFixesOfTheUpdateAreDescribed(?bool $isMissingSecurityFixes, string $expected): void
    {
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $status = new InstalledVersionStatus('14.3.11', '14', $release, null, 900, isMissingSecurityFixes: $isMissingSecurityFixes);

        self::assertSame($expected, $this->createSubject(new ExtensionSettings())->securityFixesText($status));
    }

    #[Test]
    public function configuredTextsReplaceLabels(): void
    {
        $subject = $this->createSubject(new ExtensionSettings(
            upToDateText: 'Aktuell',
            outdatedText: 'Bitte auf %s aktualisieren',
            remainingDaysText: 'Noch %d Tage',
            warningText: 'Kein Support für %s',
            eltsText: 'ELTS bis %s',
        ));
        $status = $this->createStatus();

        self::assertSame('Aktuell', $subject->upToDateText());
        self::assertSame('Bitte auf 14.3.12 aktualisieren', $subject->outdatedText($status));
        self::assertSame('Noch 30 Tage', $subject->remainingDaysText(30));
        self::assertSame('ELTS bis 30.06.2032', $subject->eltsText($status));
        self::assertSame('Kein Support für 14', $subject->noSecuritySupportText($status));
    }

    #[Test]
    public function lastFetchIsUnknownWithoutSuccessfulFetch(): void
    {
        $subject = $this->createSubject(new ExtensionSettings());
        $status = new InstalledVersionStatus('14.3.12', '14', new Release('14.3.12', new \DateTimeImmutable('2026-11-17')), null, 900);

        self::assertNull($subject->lastFetchText($status));
        self::assertNull($subject->lastFetchTimeText($status));
    }

    private function createStatus(): InstalledVersionStatus
    {
        return new InstalledVersionStatus(
            '14.3.11',
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            -1,
            new \DateTimeImmutable('2032-06-30'),
            900,
            new \DateTimeImmutable('2026-11-20 12:00:00'),
            releasesFetchedAt: new \DateTimeImmutable('2026-12-24 14:00:00'),
        );
    }

    private function createSubject(ExtensionSettings $settings): StatusTexts
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('formatDate')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('d.m.Y'));
        $labelService->method('formatTime')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('H:i'));
        $labelService->method('format')->willReturnCallback(
            static function (string $key, string $configuredText = '', string|int|null $argument = null): string {
                if ($configuredText !== '') {
                    return sprintf($configuredText, $argument);
                }
                return str_starts_with($key, 'status.lastFetch') ? $key . ' %1$s %2$s' : trim($key . ' ' . $argument);
            }
        );
        return new StatusTexts($settings, $labelService);
    }
}
