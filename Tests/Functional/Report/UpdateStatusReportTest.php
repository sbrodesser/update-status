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
}
