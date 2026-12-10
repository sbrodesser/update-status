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
    public function outdatedVersionShowsLatestReleaseInGreen(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->exactly(2))->method('addSystemInformation')->willReturnCallback(
            static function (string $title, string $value, string $icon, InformationStatus $status): void {
                if (str_ends_with($title, 'dropdown.latestRelease')) {
                    self::assertSame('14.3.12', $value);
                    self::assertSame(InformationStatus::OK, $status);
                } else {
                    self::assertSame('status.remainingDays 900', $value);
                    self::assertSame(InformationStatus::NOTICE, $status);
                }
            }
        );
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.3.11', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function missingSecuritySupportAddsErrorMessage(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')
            ->with('dropdown.latestRelease', '14.3.12');
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.noSecuritySupport 14', InformationStatus::ERROR);

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.3.12', -5))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function eltsPeriodShowsNeutralNoticeInsteadOfErrorMessage(): void
    {
        $entries = [];
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->exactly(2))->method('addSystemInformation')->willReturnCallback(
            static function (string $title, string $value, string $icon, InformationStatus $status) use (&$entries): void {
                $entries[$title] = [$value, $status];
            }
        );
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.3.12', -5, eltsRemainingDays: 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        self::assertSame([
            'dropdown.latestRelease' => ['14.3.12', InformationStatus::OK],
            'dropdown.securitySupport' => ['status.eltsAvailable 30.06.2032', InformationStatus::INFO],
        ], $entries);
    }

    #[Test]
    public function errorMessageIsAddedAfterEndOfElts(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')->with('dropdown.latestRelease', '14.3.12');
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.noSecuritySupport 14', InformationStatus::ERROR);

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.3.12', -1000, eltsRemainingDays: -1))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function onlyTheLatestReleaseIsShownWithoutKnownEndOfSupport(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')->with('dropdown.latestRelease', '14.3.12');
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.2.0', null))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function nothingIsAddedInHeaderMode(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->never())->method('addSystemInformation');
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Header), $this->createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function entriesAreAddedInBothMode(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->exactly(2))->method('addSystemInformation');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Both), $this->createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function entriesAreMovedBehindTypo3Version(): void
    {
        $toolbarItem = (new \ReflectionClass(SystemInformationToolbarItem::class))->newInstanceWithoutConstructor();
        $toolbarItem->addSystemInformation('LLL:EXT:backend/Resources/Private/Language/locallang_toolbar.xlf:toolbarItems.sysinfo.typo3-version', '14.3.11', 'information-typo3-version');
        $toolbarItem->addSystemInformation('PHP', '8.4.28', 'information-php-version');
        $toolbarItem->addSystemInformation('Database', 'MariaDB', 'information-database');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.3.11', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        $systemInformation = (new \ReflectionProperty(SystemInformationToolbarItem::class, 'systemInformation'))->getValue($toolbarItem);
        self::assertIsArray($systemInformation);
        self::assertSame(
            ['14.3.11', '14.3.12', 'status.remainingDays 900', '8.4.28', 'MariaDB'],
            array_column($systemInformation, 'value')
        );
    }

    #[Test]
    public function entriesStayAtEndWithoutTypo3VersionEntry(): void
    {
        $toolbarItem = (new \ReflectionClass(SystemInformationToolbarItem::class))->newInstanceWithoutConstructor();
        $toolbarItem->addSystemInformation('PHP', '8.4.28', 'information-php-version');

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false), $this->createStatus('14.3.11', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        $systemInformation = (new \ReflectionProperty(SystemInformationToolbarItem::class, 'systemInformation'))->getValue($toolbarItem);
        self::assertIsArray($systemInformation);
        self::assertSame(['8.4.28', '14.3.12'], array_column($systemInformation, 'value'));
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
        $status = $this->createStatus('14.3.12', 900, new \DateTimeImmutable('2026-11-20 12:00:00'));

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false), $status)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    /**
     * @return iterable<string, array{int, InformationStatus}>
     */
    public static function remainingDaysDataProvider(): iterable
    {
        yield 'above threshold' => [91, InformationStatus::NOTICE];
        yield 'threshold' => [90, InformationStatus::WARNING];
        yield 'last day' => [0, InformationStatus::WARNING];
    }

    #[Test]
    #[DataProvider('remainingDaysDataProvider')]
    public function endingSecuritySupportIsShownAsWarning(int $remainingDays, InformationStatus $expectedStatus): void
    {
        $informationStatus = [];
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->exactly(2))->method('addSystemInformation')->willReturnCallback(
            static function (string $title, string $value, string $icon, InformationStatus $status) use (&$informationStatus): void {
                $informationStatus[$title] = $status;
            }
        );
        $toolbarItem->expects($this->never())->method('addSystemMessage');
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, warningThresholdDays: 90);

        $this->createSubject($settings, $this->createStatus('14.3.12', $remainingDays))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        self::assertSame($expectedStatus, $informationStatus['dropdown.securitySupport'] ?? null);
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
    public function upToDateIsAddedToTheLatestRelease(): void
    {
        $entries = $this->collectEntries(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $this->createStatus('14.3.12', 900));

        self::assertSame([
            'dropdown.latestRelease' => ['14.3.12 – status.upToDate', InformationStatus::OK],
            'dropdown.securitySupport' => ['status.remainingDays 900', InformationStatus::NOTICE],
        ], $entries);
    }

    #[Test]
    public function unknownLatestReleaseAddsWarningMessageNextToSecuritySupport(): void
    {
        $status = new InstalledVersionStatus('14.3.12', '14', null, new \DateTimeImmutable('2029-06-30'), 900);
        $entries = [];
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->method('addSystemInformation')->willReturnCallback(
            static function (string $title, string $value, string $icon, InformationStatus $status) use (&$entries): void {
                $entries[$title] = [$value, $status];
            }
        );
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.releaseUnknown', InformationStatus::WARNING);

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $status)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));

        self::assertSame(['dropdown.securitySupport' => ['status.remainingDays 900', InformationStatus::NOTICE]], $entries);
    }

    #[Test]
    public function eltsNoticeIsHiddenIfDaysAreDisabled(): void
    {
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, showRemainingDays: false);

        $entries = $this->collectEntries($settings, $this->createStatus('14.3.12', -1, eltsRemainingDays: 900));

        self::assertSame(['dropdown.latestRelease' => ['14.3.12', InformationStatus::OK]], $entries);
    }

    #[Test]
    public function outdatedDataIsShownAsWarningInEltsPeriod(): void
    {
        $status = $this->createStatus('14.3.12', -1, new \DateTimeImmutable('2026-11-20 12:00:00'), 900);

        $entries = $this->collectEntries(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $status);

        self::assertSame([
            'dropdown.latestRelease' => ['14.3.12 – status.unknown 20.11.2026', InformationStatus::WARNING],
            'dropdown.securitySupport' => ['status.eltsAvailable 30.06.2032', InformationStatus::INFO],
        ], $entries);
    }

    /**
     * The core outputs system messages as HTML, while the values of entries are escaped by Fluid.
     */
    #[Test]
    public function configuredWarningTextIsEscapedInTheMessage(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemMessage')
            ->with('&lt;img src=x onerror=alert(1)&gt; 14', InformationStatus::ERROR);
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown, warningText: '<img src=x onerror=alert(1)> %s');

        $this->createSubject($settings, $this->createStatus('14.3.12', -1))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function supersededMinorVersionAddsErrorMessage(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')->with('dropdown.latestRelease', '14.3.12');
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.noSecuritySupport 14', InformationStatus::ERROR);
        $status = new InstalledVersionStatus('14.2.0', '14', new Release('14.3.12', new \DateTimeImmutable('2026-11-17')), null, null, isSupersededMinorVersion: true);

        $this->createSubject(new ExtensionSettings(backendDisplay: BackendDisplay::Dropdown), $status)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    private function createStatus(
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
        $labelService->method('format')->willReturnCallback(
            static function (string $key, string $configuredText = '', string|int|null $argument = null): string {
                if ($configuredText !== '') {
                    return strtr($configuredText, ['%s' => (string)$argument, '%d' => (string)$argument]);
                }
                return trim($key . ' ' . $argument);
            }
        );
        $labelService->method('labelReference')->willReturnArgument(0);
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);
        $statusProvider->method('isAwaitingFirstUpdate')->willReturn($isAwaitingFirstUpdate);

        return new SystemInformationListener($settings, $statusProvider, new StatusTexts($settings, $labelService), $labelService);
    }
}
