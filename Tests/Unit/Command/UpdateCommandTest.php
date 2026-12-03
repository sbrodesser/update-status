<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Command\UpdateCommand;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\UpdateResult;
use Sbrodesser\UpdateStatus\Service\UpdateService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UpdateCommandTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{array<string, bool>, bool}>
     */
    public static function forceOptionDataProvider(): iterable
    {
        yield 'without option' => [[], false];
        yield 'long option' => [['--force' => true], true];
        yield 'shortcut' => [['-f' => true], true];
    }

    /**
     * @param array<string, bool> $input
     */
    #[Test]
    #[DataProvider('forceOptionDataProvider')]
    public function updateIsOnlyForcedWithOption(array $input, bool $expectedForce): void
    {
        $updateService = $this->createMock(UpdateService::class);
        $updateService->expects($this->once())->method('update')->with($expectedForce)->willReturn(UpdateResult::Updated);

        $commandTester = $this->createCommandTester($updateService, null);

        self::assertSame(Command::SUCCESS, $commandTester->execute($input));
    }

    /**
     * @return iterable<string, array{UpdateResult, string}>
     */
    public static function updateResultDataProvider(): iterable
    {
        yield 'new data' => [UpdateResult::Updated, 'Release data updated.'];
        yield 'current data' => [UpdateResult::Current, 'Release data is current'];
        yield 'waiting for retry' => [UpdateResult::WaitingForRetry, 'The last update failed or is still running'];
        yield 'locked' => [UpdateResult::Locked, 'Another process is already updating'];
    }

    #[Test]
    #[DataProvider('updateResultDataProvider')]
    public function resultIsReportedWithoutKnownStatus(UpdateResult $result, string $expectedMessage): void
    {
        $updateService = self::createStub(UpdateService::class);
        $updateService->method('update')->willReturn($result);
        $commandTester = $this->createCommandTester($updateService, null);

        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        self::assertStringContainsString($expectedMessage, $commandTester->getDisplay());
        self::assertStringNotContainsString('Installed version', $commandTester->getDisplay());
    }

    /**
     * @return iterable<string, array{InstalledVersionStatus, string, string, string}>
     */
    public static function statusDataProvider(): iterable
    {
        $release = new Release('13.4.30', new \DateTimeImmutable('2026-11-17'), true, false);
        yield 'regular support' => [new InstalledVersionStatus('13.4.29', '13', $release, null, false, 400), '13.4.29', '13.4.30', '400'];
        yield 'ELTS' => [new InstalledVersionStatus('13.4.29', '13', $release, null, true, 400), '13.4.29 (ELTS)', '13.4.30', '400'];
        yield 'last day' => [new InstalledVersionStatus('13.4.29', '13', $release, null, false, 0), '13.4.29', '13.4.30', '0'];
        yield 'unknown values' => [new InstalledVersionStatus('13.4.29', '13', null, null, false, null), '13.4.29', '-', '-'];
    }

    #[Test]
    #[DataProvider('statusDataProvider')]
    public function statusOfInstalledVersionIsShown(
        InstalledVersionStatus $status,
        string $installedVersion,
        string $latestRelease,
        string $remainingDays,
    ): void {
        $updateService = self::createStub(UpdateService::class);
        $updateService->method('update')->willReturn(UpdateResult::Current);
        $commandTester = $this->createCommandTester($updateService, $status);
        $commandTester->execute([]);

        $expectedValues = [
            'Installed version' => $installedVersion,
            'Latest release' => $latestRelease,
            'Remaining days of support' => $remainingDays,
        ];
        foreach ($expectedValues as $label => $value) {
            $pattern = sprintf('/^\s*%s\s+%s\s*$/m', preg_quote($label, '/'), preg_quote($value, '/'));
            self::assertMatchesRegularExpression($pattern, $commandTester->getDisplay());
        }
    }

    #[Test]
    public function apiErrorFailsWithMessage(): void
    {
        $updateService = self::createStub(UpdateService::class);
        $updateService->method('update')->willThrowException(new ApiException('Request timed out', 1));
        $status = new InstalledVersionStatus('13.4.29', '13', null, null, false, 400);
        $commandTester = $this->createCommandTester($updateService, $status);

        self::assertSame(Command::FAILURE, $commandTester->execute([]));
        self::assertStringContainsString('Request timed out', $commandTester->getDisplay());
        self::assertStringNotContainsString('Installed version', $commandTester->getDisplay());
    }

    private function createCommandTester(UpdateService $updateService, ?InstalledVersionStatus $status): CommandTester
    {
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);
        return new CommandTester(new UpdateCommand($updateService, $statusProvider));
    }
}
