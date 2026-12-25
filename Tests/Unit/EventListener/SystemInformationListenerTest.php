<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Configuration\BackendDisplay;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\EventListener\SystemInformationListener;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\CMS\Backend\Backend\Event\SystemInformationToolbarCollectorEvent;
use TYPO3\CMS\Backend\Backend\ToolbarItems\SystemInformationToolbarItem;
use TYPO3\CMS\Backend\Toolbar\InformationStatus;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SystemInformationListenerTest extends UnitTestCase
{
    #[Test]
    public function nothingIsAddedInHeaderMode(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->never())->method('addSystemInformation');
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Header), self::createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function entriesAreMovedBehindTypo3Version(): void
    {
        $toolbarItem = (new \ReflectionClass(SystemInformationToolbarItem::class))->newInstanceWithoutConstructor();
        $toolbarItem->addSystemInformation('LLL:EXT:backend/Resources/Private/Language/locallang_toolbar.xlf:toolbarItems.sysinfo.typo3-version', '14.3.12', 'information-typo3-version');
        $toolbarItem->addSystemInformation('PHP', '8.4.28', 'information-php-version');
        $toolbarItem->addSystemInformation('Database', 'MariaDB', 'information-database');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), self::createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        $systemInformation = (new \ReflectionProperty(SystemInformationToolbarItem::class, 'systemInformation'))->getValue($toolbarItem);
        self::assertIsArray($systemInformation);
        self::assertSame(
            ['14.3.12', '14.3.12 – status.upToDate', 'status.lastFetchTime 24.12.2026 14:00', 'status.remainingDays 900', '8.4.28', 'MariaDB'],
            array_column($systemInformation, 'value')
        );
    }

    #[Test]
    public function entriesStayAtEndWithoutTypo3VersionEntry(): void
    {
        $toolbarItem = (new \ReflectionClass(SystemInformationToolbarItem::class))->newInstanceWithoutConstructor();
        $toolbarItem->addSystemInformation('PHP', '8.4.28', 'information-php-version');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false), self::createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        $systemInformation = (new \ReflectionProperty(SystemInformationToolbarItem::class, 'systemInformation'))->getValue($toolbarItem);
        self::assertIsArray($systemInformation);
        self::assertSame(['8.4.28', '14.3.12 – status.upToDate', 'status.lastFetchTime 24.12.2026 14:00'], array_column($systemInformation, 'value'));
    }

    #[Test]
    public function outdatedDataIsShownAsWarning(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')->with(
            'dropdown.latestRelease',
            '14.3.12 – status.unknown 20.11.2026',
            'actions-exclamation-circle',
            InformationStatus::WARNING,
        );
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.unknown 20.11.2026', InformationStatus::WARNING);
        $status = self::createStatus('14.3.12', 900, new \DateTimeImmutable('2026-11-20 12:00:00'));

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false), $status)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function nothingIsAddedWithoutKnownStatus(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->never())->method('addSystemInformation');
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), null)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function missingDataAddsWarningMessage(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->never())->method('addSystemInformation');
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.noData', InformationStatus::WARNING);

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), null, true)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function upToDateIsShownWithTheTimeOfTheLastFetch(): void
    {
        $entries = $this->collectEntries(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), self::createStatus('14.3.12', 900));

        self::assertSame([
            'dropdown.latestRelease' => ['14.3.12 – status.upToDate', InformationStatus::OK],
            'dropdown.lastFetch' => ['status.lastFetchTime 24.12.2026 14:00', InformationStatus::NOTICE],
            'dropdown.securitySupport' => ['status.remainingDays 900', InformationStatus::NOTICE],
        ], $entries);
    }

    /**
     * @return iterable<string, array{bool|null, InformationStatus, string}>
     */
    public static function securityFixesDataProvider(): iterable
    {
        yield 'with security fixes' => [true, InformationStatus::ERROR, 'status.withSecurityFixes'];
        yield 'without security fixes' => [false, InformationStatus::WARNING, 'status.withBugFixes'];
        yield 'not checked yet' => [null, InformationStatus::ERROR, 'status.securityFixesUnknown'];
    }

    /**
     * Without any message, the core states that the system is fully operational.
     */
    #[Test]
    #[DataProvider('securityFixesDataProvider')]
    public function updateAddsMessageThatTellsWhetherSecurityFixesAreMissing(
        ?bool $isMissingSecurityFixes,
        InformationStatus $expectedStatus,
        string $expectedHint,
    ): void {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.outdated 14.3.12<br>' . $expectedHint, $expectedStatus);

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createOutdatedStatus($isMissingSecurityFixes))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    /**
     * The known update is still mentioned, but it is unknown whether it is the latest one.
     */
    #[Test]
    public function updateWithoutSecurityFixesIsShownAsUnknownStatusIfDataIsOutdated(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')->with(
            'dropdown.latestRelease',
            '14.3.12 – status.unknown 24.12.2026',
            'actions-exclamation-circle',
            InformationStatus::WARNING,
        );
        $toolbarItem->expects($this->once())->method('addSystemMessage')
            ->with('status.unknown 24.12.2026<br>status.outdated 14.3.12', InformationStatus::WARNING);
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false);

        $this->createSubject($settings, $this->createOutdatedStatus(false, true))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    /**
     * If the command no longer runs, a newer release can have been published since the last fetch.
     */
    #[Test]
    public function lastFetchIsShownIfAnUpdateIsAvailable(): void
    {
        $titles = [];
        $toolbarItem = self::createStub(SystemInformationToolbarItem::class);
        $toolbarItem->method('addSystemInformation')->willReturnCallback(static function (string $title) use (&$titles): void {
            $titles[] = $title;
        });

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createOutdatedStatus(false))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        self::assertSame(['dropdown.latestRelease', 'dropdown.lastFetch', 'dropdown.securitySupport'], $titles);
    }

    /**
     * @return iterable<string, array{int, int|null, list<array{string, InformationStatus}>}>
     */
    public static function unknownLatestReleaseDataProvider(): iterable
    {
        $hint = ['status.releaseUnknown', InformationStatus::WARNING];
        yield 'regular support' => [900, null, [$hint]];
        yield 'ELTS period' => [-1, 900, [$hint]];
        yield 'no support' => [-1, null, [$hint, ['status.noSecuritySupport 14', InformationStatus::ERROR]]];
    }

    /**
     * The support period alone would be misleading, but the warning after its end is true in any case.
     *
     * @param list<array{string, InformationStatus}> $expectedMessages
     */
    #[Test]
    #[DataProvider('unknownLatestReleaseDataProvider')]
    public function unknownLatestReleaseAddsWarningMessageInsteadOfTheSupportPeriod(int $remainingDays, ?int $eltsRemainingDays, array $expectedMessages): void
    {
        $eltsEnd = $eltsRemainingDays !== null ? new \DateTimeImmutable('2032-06-30') : null;
        $status = new InstalledVersionStatus('14.3.12', '14', null, null, $remainingDays, $eltsEnd, $eltsRemainingDays);
        $messages = [];
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->never())->method('addSystemInformation');
        $toolbarItem->method('addSystemMessage')->willReturnCallback(
            static function (string $text, InformationStatus $status) use (&$messages): void {
                $messages[] = [$text, $status];
            }
        );

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $status)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        self::assertSame($expectedMessages, $messages);
    }

    #[Test]
    public function eltsNoticeIsHiddenIfDaysAreDisabled(): void
    {
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false);

        $entries = $this->collectEntries($settings, self::createStatus('14.3.12', -1, eltsRemainingDays: 900));

        self::assertSame(['dropdown.latestRelease' => ['14.3.12', InformationStatus::NOTICE]], $entries);
    }

    /**
     * @return iterable<string, array{ExtensionSettings, InstalledVersionStatus, string}>
     */
    public static function configuredMessageDataProvider(): iterable
    {
        $html = '<img src=x onerror=alert(1)> %s';
        yield 'update' => [
            new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, outdatedText: $html),
            self::createStatus('14.3.11', 900),
            '&lt;img src=x onerror=alert(1)&gt; 14.3.12<br>status.securityFixesUnknown',
        ];
        yield 'no support' => [
            new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, warningText: $html),
            self::createStatus('14.3.12', -1),
            '&lt;img src=x onerror=alert(1)&gt; 14',
        ];
    }

    /**
     * The core outputs system messages as HTML, while the values of entries are escaped by Fluid.
     */
    #[Test]
    #[DataProvider('configuredMessageDataProvider')]
    public function configuredTextIsEscapedInTheMessage(ExtensionSettings $settings, InstalledVersionStatus $status, string $expected): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with($expected, InformationStatus::ERROR);

        $this->createSubject($settings, $status)->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    private function createOutdatedStatus(?bool $isMissingSecurityFixes, bool $isDataOutdated = false): InstalledVersionStatus
    {
        return new InstalledVersionStatus(
            '14.3.11',
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            900,
            outdatedCheckAt: $isDataOutdated ? new \DateTimeImmutable('2026-12-24 14:00:00') : null,
            isMissingSecurityFixes: $isMissingSecurityFixes,
            releasesFetchedAt: new \DateTimeImmutable('2026-12-24 14:00:00'),
        );
    }

    private static function createStatus(
        string $installedVersion,
        ?int $remainingDays,
        ?\DateTimeImmutable $lastCheck = null,
        ?int $eltsRemainingDays = null,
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

    /**
     * @return array<string, array{string, InformationStatus}>
     */
    private function collectEntries(ExtensionSettings $settings, InstalledVersionStatus $status): array
    {
        $entries = [];
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->method('addSystemInformation')->willReturnCallback(
            static function (string $title, string $value, string $icon, InformationStatus $status) use (&$entries): void {
                $entries[$title] = [$value, $status];
            }
        );
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject($settings, $status)->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        return $entries;
    }

    private function createSubject(ExtensionSettings $settings, ?InstalledVersionStatus $status, bool $isAwaitingFirstUpdate = false): SystemInformationListener
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('formatDate')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('d.m.Y'));
        $labelService->method('formatTime')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('H:i'));
        $labelService->method('format')->willReturnCallback(
            static function (string $key, string $configuredText = '', string|int|null $argument = null): string {
                if ($configuredText !== '') {
                    return strtr($configuredText, ['%s' => (string)$argument, '%d' => (string)$argument]);
                }
                return $key === 'status.lastFetchTime' ? $key . ' %1$s %2$s' : trim($key . ' ' . $argument);
            }
        );
        $labelService->method('labelReference')->willReturnArgument(0);
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);
        $statusProvider->method('isAwaitingFirstUpdate')->willReturn($isAwaitingFirstUpdate);

        return new SystemInformationListener($settings, $statusProvider, new StatusTexts($settings, $labelService), $labelService);
    }
}
