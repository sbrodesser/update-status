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
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\EventListener\SystemInformationListener;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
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

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown'), $this->createStatus('14.3.11', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function missingSecuritySupportAddsErrorMessage(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation');
        $toolbarItem->expects($this->once())->method('addSystemMessage')->with('status.noSecuritySupport 14', InformationStatus::ERROR);

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown'), $this->createStatus('14.3.12', -5))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function onlyTheLatestReleaseIsShownWithoutKnownEndOfSupport(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->once())->method('addSystemInformation')->with('dropdown.latestRelease', '14.3.12');
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown'), $this->createStatus('14.2.0', null))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function nothingIsAddedInHeaderMode(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->never())->method('addSystemInformation');
        $toolbarItem->expects($this->never())->method('addSystemMessage');

        $this->createSubject(new ExtensionSettings(backendDisplay: 'header'), $this->createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function entriesAreAddedInBothMode(): void
    {
        $toolbarItem = $this->createMock(SystemInformationToolbarItem::class);
        $toolbarItem->expects($this->exactly(2))->method('addSystemInformation');

        $this->createSubject(new ExtensionSettings(backendDisplay: 'both'), $this->createStatus('14.3.12', 900))
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    #[Test]
    public function entriesAreMovedBehindTypo3Version(): void
    {
        $toolbarItem = (new \ReflectionClass(SystemInformationToolbarItem::class))->newInstanceWithoutConstructor();
        $toolbarItem->addSystemInformation('LLL:EXT:backend/Resources/Private/Language/locallang_toolbar.xlf:toolbarItems.sysinfo.typo3-version', '14.3.11', 'information-typo3-version');
        $toolbarItem->addSystemInformation('PHP', '8.4.28', 'information-php-version');
        $toolbarItem->addSystemInformation('Database', 'MariaDB', 'information-database');

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown'), $this->createStatus('14.3.11', 900))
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

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown', showRemainingDays: false), $this->createStatus('14.3.11', 900))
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
            '14.3.12 – status.unknown 2026-11-20',
            'actions-exclamation-circle',
            InformationStatus::WARNING,
        );
        $status = $this->createStatus('14.3.12', 900, new \DateTimeImmutable('2026-11-20 12:00:00'));

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown', showRemainingDays: false), $status)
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
        $settings = new ExtensionSettings(backendDisplay: 'dropdown', warningThresholdDays: 90);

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

        $this->createSubject(new ExtensionSettings(backendDisplay: 'dropdown'), null)
            ->__invoke(new SystemInformationToolbarCollectorEvent($toolbarItem));
    }

    private function createStatus(string $installedVersion, ?int $remainingDays, ?\DateTimeImmutable $lastCheck = null): InstalledVersionStatus
    {
        return new InstalledVersionStatus(
            $installedVersion,
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17'), true, false),
            null,
            false,
            $remainingDays,
            $lastCheck,
        );
    }

    private function createSubject(ExtensionSettings $settings, ?InstalledVersionStatus $status): SystemInformationListener
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('format')->willReturnCallback(
            static fn(string $key, string $configuredText = '', string|int|null $argument = null): string => trim($key . ' ' . $argument)
        );
        $labelService->method('labelReference')->willReturnArgument(0);
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);

        return new SystemInformationListener($settings, $statusProvider, new BackendBadgeBuilder($settings, $labelService), $labelService);
    }
}
