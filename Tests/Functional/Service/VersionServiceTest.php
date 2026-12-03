<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Service\VersionService;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class VersionServiceTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'sbrodesser/update-status',
    ];

    #[Test]
    public function serviceIsAvailableForOtherExtensions(): void
    {
        $versionService = GeneralUtility::makeInstance(VersionService::class);

        self::assertSame($this->get(VersionService::class), $versionService);
        self::assertNull($versionService->getInstalledVersion());
        self::assertSame([], $versionService->getMajorVersions());
        self::assertSame([], $versionService->getLatestReleases());
    }

    #[Test]
    public function storedDataIsReturnedForTheInstalledVersion(): void
    {
        $typo3Version = new Typo3Version();
        $version = $typo3Version->getVersion();
        $majorVersion = $typo3Version->getMajorVersion();
        $storage = $this->get(StatusStorage::class);
        $storage->setMajorVersions(
            [['version' => $majorVersion, 'lts' => $typo3Version->getBranch(), 'maintained_until' => '2099-12-31T00:00:00+01:00']],
            time()
        );
        $storage->setLatestReleases([$majorVersion => ['version' => $version, 'date' => '2026-11-17T10:55:22+01:00']], $version, false, time());
        $subject = $this->get(VersionService::class);

        $installedVersion = $subject->getInstalledVersion();

        self::assertSame($version, $installedVersion?->version);
        self::assertTrue($installedVersion->isUpToDate);
        self::assertSame('2099-12-31', $installedVersion->support?->endDate->format('Y-m-d'));
        self::assertSame($majorVersion, $subject->getMajorVersions()[0]->number);
        self::assertSame([$majorVersion => $version], $subject->getLatestReleases());
    }
}
