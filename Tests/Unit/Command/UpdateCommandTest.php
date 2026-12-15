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
     * @return iterable<string, array{InstalledVersionStatus, string, string, string, string}>
     */
    public static function statusDataProvider(): iterable
    {
        $release = new Release('13.4.30', new \DateTimeImmutable('2026-11-17'));
        $eltsEnd = new \DateTimeImmutable('2030-12-31');
        yield 'regular support' => [new InstalledVersionStatus('13.4.29', '13', $release, null, 400, $eltsEnd, 1500), '13.4.29', '13.4.30', '400', '2030-12-31'];
        yield 'ELTS period' => [new InstalledVersionStatus('13.4.29', '13', $release, null, -1, $eltsEnd, 900), '13.4.29', '13.4.30', 'Ended', '2030-12-31'];
        yield 'last day of ELTS' => [new InstalledVersionStatus('13.4.29', '13', $release, null, -1096, $eltsEnd, 0), '13.4.29', '13.4.30', 'Ended', '2030-12-31'];
        yield 'after ELTS' => [new InstalledVersionStatus('13.4.29', '13', $release, null, -1097, $eltsEnd, -1), '13.4.29', '13.4.30', 'Ended', 'Ended'];
        yield 'ended without ELTS' => [new InstalledVersionStatus('13.4.29', '13', $release, null, -1), '13.4.29', '13.4.30', 'Ended', '-'];
        yield 'last day' => [new InstalledVersionStatus('13.4.29', '13', $release, null, 0), '13.4.29', '13.4.30', '0', '-'];
        yield 'unknown values' => [new InstalledVersionStatus('13.4.29', '13', null, null, null), '13.4.29', '-', '-', '-'];
    }

    #[Test]
    #[DataProvider('statusDataProvider')]
    public function statusOfInstalledVersionIsShown(
        InstalledVersionStatus $status,
        string $installedVersion,
        string $latestRelease,
        string $remainingDays,
        string $eltsEnd,
    ): void {
        $updateService = self::createStub(UpdateService::class);
        $updateService->method('update')->willReturn(UpdateResult::Current);
        $commandTester = $this->createCommandTester($updateService, $status);
        $commandTester->execute([]);

        $expectedValues = [
            'Installed version' => $installedVersion,
            'Latest release' => $latestRelease,
            'Remaining days of support' => $remainingDays,
            'ELTS available until' => $eltsEnd,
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
        $status = new InstalledVersionStatus('13.4.29', '13', null, null, 400);
        $commandTester = $this->createCommandTester($updateService, $status);

        $this->expectExceptionObject(new \RuntimeException('Request timed out', Command::FAILURE));

        $commandTester->execute([]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function waitingForRetryDataProvider(): iterable
    {
        $message = 'The last update failed, nothing fetched until the retry interval has passed (use --force to try again now).';
        yield 'known error' => ['Request timed out', $message . ' Request timed out'];
        yield 'unknown error' => ['', $message];
    }

    /**
     * The scheduler only shows the last run, so a success would hide the failed update.
     */
    #[Test]
    #[DataProvider('waitingForRetryDataProvider')]
    public function waitingForRetryFailsWithTheLastError(string $lastErrorMessage, string $expectedMessage): void
    {
        $updateService = self::createStub(UpdateService::class);
        $updateService->method('update')->willReturn(UpdateResult::WaitingForRetry);
        $commandTester = $this->createCommandTester($updateService, null, $lastErrorMessage);

        $this->expectExceptionObject(new \RuntimeException($expectedMessage, Command::FAILURE));

        $commandTester->execute([]);
    }

    private function createCommandTester(
        UpdateService $updateService,
        ?InstalledVersionStatus $status,
        string $lastErrorMessage = '',
    ): CommandTester {
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);
        $statusProvider->method('getLastErrorMessage')->willReturn($lastErrorMessage);
        return new CommandTester(new UpdateCommand($updateService, $statusProvider));
    }
}
