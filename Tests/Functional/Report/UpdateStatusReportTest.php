<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Functional\Report;

use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Report\UpdateStatusReport;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Reports\Registry\StatusRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UpdateStatusReportTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'reports',
    ];

    protected array $testExtensionsToLoad = [
        'sbrodesser/update-status',
    ];

    #[Test]
    public function reportIsRegisteredAsStatusProvider(): void
    {
        $providers = $this->get(StatusRegistry::class)->getProviders();

        $reports = array_filter($providers, static fn(object $provider): bool => $provider instanceof UpdateStatusReport);
        self::assertCount(1, $reports);
    }

    #[Test]
    public function outdatedDataIsReportedWithTheStoredError(): void
    {
        $storage = $this->get(StatusStorage::class);
        $installedVersion = (new Typo3Version())->getVersion();
        $release = ['version' => $installedVersion, 'date' => '2026-11-17T10:55:22+01:00'];
        $storage->setLatestReleases([(string)(new Typo3Version())->getMajorVersion() => $release], $installedVersion, time() - 3 * 86400);
        $storage->setLastErrorMessage('cURL error 28: Connection timed out');
        $providers = $this->get(StatusRegistry::class)->getProviders();
        $reports = array_values(array_filter($providers, static fn(object $provider): bool => $provider instanceof UpdateStatusReport));

        $status = $reports[0]->getStatus()['updateStatusRelease'];

        self::assertSame('Latest version', $status->getTitle());
        self::assertStringStartsWith('Unknown since ', $status->getValue());
        // the email of the status report cuts longer values
        self::assertLessThanOrEqual(30, strlen($status->getValue()));
        self::assertStringContainsString(
            'cURL error 28: Connection timed out The httpTimeout in the extension configuration is 20 seconds',
            $status->getMessage(),
        );
    }
}
