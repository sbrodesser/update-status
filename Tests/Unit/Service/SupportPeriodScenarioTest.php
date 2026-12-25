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
use Sbrodesser\UpdateStatus\Configuration\BackendDisplay;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
use Sbrodesser\UpdateStatus\EventListener\SystemInformationListener;
use Sbrodesser\UpdateStatus\Report\UpdateStatusReport;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusCalculator;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use Sbrodesser\UpdateStatus\Service\VersionService;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
use TYPO3\CMS\Backend\Backend\Event\SystemInformationToolbarCollectorEvent;
use TYPO3\CMS\Backend\Backend\ToolbarItems\SystemInformationToolbarItem;
use TYPO3\CMS\Backend\Toolbar\InformationStatus;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Reports\Status;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Each period of a major version once, from the stored API data to all outputs: header, dropdown, status report and
 * the PHP API. TYPO3 14 has regular support until 2029-06-30 and ELTS until 2032-06-30, "today" moves through time.
 */
final class SupportPeriodScenarioTest extends UnitTestCase
{
    use TestDataTrait;

    private const MAJOR_VERSIONS = [
        'LTS with ELTS' => ['lts' => 14.3, 'elts_until' => '2032-06-30T00:00:00+02:00'],
        'before the LTS release' => ['lts' => null],
        'LTS without ELTS' => ['lts' => 14.3],
        'ELTS ends before regular support' => ['lts' => 14.3, 'elts_until' => '2029-03-31T00:00:00+02:00'],
    ];

    /**
     * @return iterable<string, array{string, string, string|null, string, list<string>, list<string>, list<string>, int|null, 8?: string}>
     */
    public static function scenarioDataProvider(): iterable
    {
        yield 'latest sprint release before the LTS release' => [
            '14.2.0', '14.2.0', 'before the LTS release', '2026-12-05',
            ['success: status.upToDate'],
            ['OK: 14.2.0 – status.upToDate', 'NOTICE: status.lastFetchTime'],
            [],
            null,
        ];
        yield 'superseded sprint release before the LTS release' => [
            '14.1.0', '14.2.0', 'before the LTS release', '2026-12-05',
            ['danger: status.outdated 14.2.0', 'danger: status.noSecuritySupport 14'],
            ['ERROR: 14.2.0', 'NOTICE: status.lastFetchTime', 'message ERROR: status.outdated 14.2.0<br>status.securityFixesUnknown', 'message ERROR: status.noSecuritySupport 14'],
            ['updateStatusSupport ERROR: report.support.ended'],
            null,
        ];
        yield 'sprint release during regular support of the LTS version' => [
            '14.2.0', '14.3.12', 'LTS with ELTS', '2027-01-01',
            ['danger: status.outdated 14.3.12', 'danger: status.noSecuritySupport 14'],
            ['ERROR: 14.3.12', 'NOTICE: status.lastFetchTime', 'message ERROR: status.outdated 14.3.12<br>status.securityFixesUnknown', 'message ERROR: status.noSecuritySupport 14'],
            ['updateStatusSupport ERROR: report.support.ended'],
            null,
        ];
        yield 'sprint release during ELTS of the LTS version' => [
            '14.2.0', '14.3.12', 'LTS with ELTS', '2030-01-01',
            ['danger: status.outdated 14.3.12', 'danger: status.noSecuritySupport 14'],
            ['ERROR: 14.3.12', 'NOTICE: status.lastFetchTime', 'message ERROR: status.outdated 14.3.12<br>status.securityFixesUnknown', 'message ERROR: status.noSecuritySupport 14'],
            ['updateStatusSupport ERROR: report.support.ended'],
            null,
        ];

        $remainingDays = static fn(int $days, string $state, string $dropdownStatus, string $severity): array => [
            $state . ': status.remainingDays ' . $days,
            $dropdownStatus . ': status.remainingDays ' . $days,
            'updateStatusSupport ' . $severity . ': report.support.remainingDays ' . $days,
            true,
        ];
        $elts = [
            'info: status.eltsAvailable 2032-06-30',
            'INFO: status.eltsAvailable 2032-06-30',
            'updateStatusSupport INFO: report.support.elts 2032-06-30',
            false,
        ];
        $noSupport = [
            'danger: status.noSecuritySupport 14',
            'message ERROR: status.noSecuritySupport 14',
            'updateStatusSupport ERROR: report.support.ended',
            false,
        ];
        $periods = [
            'more than the warning threshold' => ['2029-03-31', 91, $remainingDays(91, 'success', 'NOTICE', 'OK')],
            'warning threshold' => ['2029-04-01', 90, $remainingDays(90, 'warning', 'WARNING', 'INFO')],
            'day before the end of regular support' => ['2029-06-29', 1, $remainingDays(1, 'warning', 'WARNING', 'INFO')],
            'last day of regular support' => ['2029-06-30', 0, $remainingDays(0, 'warning', 'WARNING', 'INFO')],
            'first day of ELTS' => ['2029-07-01', -1, $elts],
            'last day of ELTS' => ['2032-06-30', -1096, $elts],
            'after ELTS' => ['2032-07-01', -1097, $noSupport],
        ];
        foreach ($periods as $period => [$today, $days, [$header, $dropdown, $report, $isUpToDateShown]]) {
            yield 'LTS version up to date, ' . $period => [
                '14.3.12', '14.3.12', 'LTS with ELTS', $today,
                $isUpToDateShown ? ['success: status.upToDate', $header] : [$header],
                $isUpToDateShown ? ['OK: 14.3.12 – status.upToDate', 'NOTICE: status.lastFetchTime', $dropdown] : ['NOTICE: 14.3.12', $dropdown],
                [$report],
                $days,
            ];
            yield 'LTS version with update, ' . $period => [
                '14.3.11', '14.3.12', 'LTS with ELTS', $today,
                ['danger: status.outdated 14.3.12', $header],
                ['ERROR: 14.3.12', 'NOTICE: status.lastFetchTime', 'message ERROR: status.outdated 14.3.12<br>status.securityFixesUnknown', $dropdown],
                [$report],
                $days,
            ];
        }

        yield 'update without security fixes' => [
            '14.3.11', '14.3.12', 'LTS with ELTS', '2029-03-31',
            ['warning: status.outdated 14.3.12', 'success: status.remainingDays 91'],
            ['WARNING: 14.3.12', 'NOTICE: status.lastFetchTime', 'message WARNING: status.outdated 14.3.12<br>status.withBugFixes', 'NOTICE: status.remainingDays 91'],
            ['updateStatusSupport OK: report.support.remainingDays 91'],
            91,
            '14.3.11',
        ];
        yield 'update with an older security release in between' => [
            '14.3.10', '14.3.12', 'LTS with ELTS', '2029-03-31',
            ['danger: status.outdated 14.3.12', 'success: status.remainingDays 91'],
            ['ERROR: 14.3.12', 'NOTICE: status.lastFetchTime', 'message ERROR: status.outdated 14.3.12<br>status.withSecurityFixes', 'NOTICE: status.remainingDays 91'],
            ['updateStatusSupport OK: report.support.remainingDays 91'],
            91,
            '14.3.11',
        ];
        yield 'update without security fixes during ELTS' => [
            '14.3.11', '14.3.12', 'LTS with ELTS', '2029-07-01',
            ['warning: status.outdated 14.3.12', $elts[0]],
            ['WARNING: 14.3.12', 'NOTICE: status.lastFetchTime', 'message WARNING: status.outdated 14.3.12<br>status.withBugFixes', $elts[1]],
            [$elts[2]],
            -1,
            '14.3.11',
        ];
        yield 'end of regular support without ELTS' => [
            '14.3.12', '14.3.12', 'LTS without ELTS', '2029-07-01',
            ['danger: status.noSecuritySupport 14'],
            ['NOTICE: 14.3.12', 'message ERROR: status.noSecuritySupport 14'],
            ['updateStatusSupport ERROR: report.support.ended'],
            -1,
        ];
        yield 'end of ELTS before the end of regular support' => [
            '14.3.12', '14.3.12', 'ELTS ends before regular support', '2029-07-01',
            ['danger: status.noSecuritySupport 14'],
            ['NOTICE: 14.3.12', 'message ERROR: status.noSecuritySupport 14'],
            ['updateStatusSupport ERROR: report.support.ended'],
            -1,
        ];
        yield 'major version missing in the list of major versions' => [
            '14.3.12', '14.3.12', null, '2029-07-01',
            ['success: status.upToDate'],
            ['OK: 14.3.12 – status.upToDate', 'NOTICE: status.lastFetchTime'],
            [],
            null,
        ];
    }

    /**
     * @param list<string> $expectedHeader
     * @param list<string> $expectedDropdown
     * @param list<string> $expectedReport
     */
    #[Test]
    #[DataProvider('scenarioDataProvider')]
    public function statusIsShownForEachPeriod(
        string $installedVersion,
        string $latestRelease,
        ?string $majorVersion,
        string $today,
        array $expectedHeader,
        array $expectedDropdown,
        array $expectedReport,
        ?int $expectedRemainingDays,
        ?string $latestSecurityRelease = null,
    ): void {
        $todayDate = new \DateTimeImmutable($today . ' 12:00:00', new \DateTimeZone('Europe/Berlin'));
        $storage = new StatusStorage($this->createInMemoryRegistry());
        $majorVersions = $majorVersion !== null ? [['version' => 14.0, 'maintained_until' => '2029-06-30T00:00:00+02:00'] + self::MAJOR_VERSIONS[$majorVersion]] : [];
        $majorVersions[] = ['version' => 13.0, 'lts' => 13.4, 'maintained_until' => '2027-12-31T00:00:00+01:00'];
        $storage->setMajorVersions($majorVersions, $todayDate->getTimestamp());
        $release = ['version' => $latestRelease, 'date' => '2026-11-17T10:55:22+01:00'];
        if ($latestSecurityRelease !== null) {
            $release['type'] = 'regular';
            $storage->setSecurityReleaseCheck(new SecurityReleaseCheck('14', $latestRelease, $latestSecurityRelease));
        }
        $storage->setLatestReleases(['14' => $release], $installedVersion, $todayDate->getTimestamp());
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Both);
        $labelService = $this->createLabelService();
        $statusProvider = $this->createStatusProvider($storage, $installedVersion, $todayDate, $settings);
        $texts = new StatusTexts($settings, $labelService);
        $badgeBuilder = new BackendBadgeBuilder($settings, $texts);

        $status = $statusProvider->getInstalledVersionStatus();
        self::assertNotNull($status);

        self::assertSame($expectedHeader, array_map(
            static fn(array $badge): string => $badge['state'] . ': ' . $badge['text'],
            $badgeBuilder->build($status)
        ), 'header');
        self::assertSame($expectedDropdown, $this->renderDropdown(new SystemInformationListener($settings, $statusProvider, $texts, $labelService)), 'dropdown');
        self::assertSame($expectedReport, array_map(
            static fn(string $key, Status $reportStatus): string => $key . ' ' . $reportStatus->getSeverity()->name . ': ' . $reportStatus->getValue(),
            array_keys($statuses = (new UpdateStatusReport($settings, $statusProvider, $texts, $labelService))->getStatus()),
            $statuses
        ), 'report');
        $support = (new VersionService($storage, new StatusCalculator(), $statusProvider, $this->createContext($todayDate)))->getInstalledVersion()?->support;
        self::assertSame($expectedRemainingDays, $support?->remainingDays, 'API');
        self::assertSame($expectedRemainingDays !== null ? $expectedRemainingDays >= 0 : null, $support?->isActive, 'API');
    }

    #[Test]
    public function nothingIsShownForDevelopmentVersions(): void
    {
        $todayDate = new \DateTimeImmutable('2026-12-05 12:00:00', new \DateTimeZone('Europe/Berlin'));
        $storage = new StatusStorage($this->createInMemoryRegistry());
        $storage->setMajorVersions([['version' => 15.0, 'maintained_until' => '2030-06-30T00:00:00+02:00']], $todayDate->getTimestamp());
        $settings = new ExtensionSettings(backendDisplay: BackendDisplay::Both);
        $labelService = $this->createLabelService();
        $statusProvider = $this->createStatusProvider($storage, '15.0.0-dev', $todayDate, $settings);
        $texts = new StatusTexts($settings, $labelService);
        $badgeBuilder = new BackendBadgeBuilder($settings, $texts);

        self::assertNull($statusProvider->getInstalledVersionStatus());
        self::assertSame([], $this->renderDropdown(new SystemInformationListener($settings, $statusProvider, $texts, $labelService)));
        self::assertSame([], (new UpdateStatusReport($settings, $statusProvider, $texts, $labelService))->getStatus());
        self::assertNull((new VersionService($storage, new StatusCalculator(), $statusProvider, $this->createContext($todayDate)))->getInstalledVersion());
    }

    /**
     * @return list<string>
     */
    private function renderDropdown(SystemInformationListener $listener): array
    {
        $entries = [];
        $toolbarItem = self::createStub(SystemInformationToolbarItem::class);
        $toolbarItem->method('addSystemInformation')->willReturnCallback(
            static function (string $title, string $value, string $icon, InformationStatus $status) use (&$entries): void {
                $entries[] = $status->name . ': ' . $value;
            }
        );
        $toolbarItem->method('addSystemMessage')->willReturnCallback(
            static function (string $text, InformationStatus $status) use (&$entries): void {
                $entries[] = 'message ' . $status->name . ': ' . $text;
            }
        );
        $listener(new SystemInformationToolbarCollectorEvent($toolbarItem));
        return $entries;
    }

    private function createStatusProvider(StatusStorage $storage, string $installedVersion, \DateTimeImmutable $today, ExtensionSettings $settings): StatusProvider
    {
        $typo3Version = self::createStub(Typo3Version::class);
        $typo3Version->method('getVersion')->willReturn($installedVersion);
        return new StatusProvider($storage, new StatusCalculator(), $typo3Version, $this->createContext($today), $settings);
    }

    private function createContext(\DateTimeImmutable $now): Context
    {
        $context = new Context();
        $context->setAspect('date', new DateTimeAspect($now));
        return $context;
    }

    private function createLabelService(): LabelService
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('formatDate')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('Y-m-d'));
        $labelService->method('format')->willReturnCallback(
            static fn(string $key, string $configuredText = '', string|int|null $argument = null): string => trim($key . ' ' . $argument)
        );
        $labelService->method('labelReference')->willReturnArgument(0);
        return $labelService;
    }
}
