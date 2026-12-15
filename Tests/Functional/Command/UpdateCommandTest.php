<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class UpdateCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'sbrodesser/update-status',
    ];

    #[Test]
    public function registeredCommandFetchesNothingWhileDataIsCurrent(): void
    {
        $storage = $this->get(StatusStorage::class);
        $storage->setMajorVersions([], time());
        $storage->setLatestReleases([], (new Typo3Version())->getVersion(), time());

        $commandTester = new CommandTester($this->get(CommandRegistry::class)->get('update-status:update'));

        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        self::assertStringContainsString('Release data is current', $commandTester->getDisplay());
    }

    #[Test]
    public function forcedUpdateReportsThatAnotherProcessIsUpdating(): void
    {
        $lockMode = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $locker = $this->get(LockFactory::class)->createLocker('update_status_update', $lockMode);
        self::assertTrue($locker->acquire($lockMode));
        $commandTester = new CommandTester($this->get(CommandRegistry::class)->get('update-status:update'));

        try {
            self::assertSame(Command::SUCCESS, $commandTester->execute(['--force' => true]));
        } finally {
            $locker->release();
        }

        self::assertStringContainsString('Another process is already updating', $commandTester->getDisplay());
        self::assertStringNotContainsString('is current', $commandTester->getDisplay());
        self::assertStringNotContainsString('--force', $commandTester->getDisplay());
    }

    #[Test]
    public function commandFailsWithTheLastErrorWhileWaitingForRetry(): void
    {
        $storage = $this->get(StatusStorage::class);
        $storage->startAttempt(time());
        $storage->setLastErrorMessage('Request timed out');
        $commandTester = new CommandTester($this->get(CommandRegistry::class)->get('update-status:update'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(Command::FAILURE);
        $this->expectExceptionMessageMatches('/^The last update failed.* Request timed out$/');

        $commandTester->execute([]);
    }
}
