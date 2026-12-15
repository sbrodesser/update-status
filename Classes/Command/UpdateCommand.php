<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Command;

use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\UpdateResult;
use Sbrodesser\UpdateStatus\Service\UpdateService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand(
    name: 'update-status:update',
    description: 'Fetches the latest TYPO3 releases and support periods from get.typo3.org.',
)]
final class UpdateCommand extends Command
{
    private const ENDED = 'Ended';

    public function __construct(
        private readonly UpdateService $updateService,
        private readonly StatusProvider $statusProvider,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Fetch even if the stored data is still up to date.');
    }

    /**
     * Errors are thrown instead of returning Command::FAILURE, because the scheduler only stores and shows the message
     * of an exception. The exception code is the exit code.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $force = (bool)$input->getOption('force');
            $result = $this->updateService->update($force);
        } catch (ApiException $exception) {
            throw new \RuntimeException($exception->getMessage(), Command::FAILURE, $exception);
        }
        if ($result === UpdateResult::WaitingForRetry) {
            // No success, as the scheduler only shows the result of the last run
            throw new \RuntimeException($this->waitingForRetryMessage(), Command::FAILURE);
        }

        $message = match ($result) {
            UpdateResult::Updated => 'Release data updated.',
            UpdateResult::Current => 'Release data is current, nothing fetched (use --force to fetch anyway).',
            UpdateResult::Locked => 'Another process is already updating the release data, nothing fetched.',
        };
        $io->writeln($message);
        $status = $this->statusProvider->getInstalledVersionStatus();
        if ($status instanceof InstalledVersionStatus) {
            $io->definitionList(
                ['Installed version' => $status->installedVersion],
                ['Latest release' => $status->latestRelease->version ?? '-'],
                ['Remaining days of support' => $this->remainingDays($status)],
                ['ELTS available until' => $this->eltsEnd($status)],
            );
        }
        return Command::SUCCESS;
    }

    private function remainingDays(InstalledVersionStatus $status): string
    {
        return match (true) {
            $status->remainingDays === null => '-',
            $status->remainingDays < 0 => self::ENDED,
            default => (string)$status->remainingDays,
        };
    }

    private function eltsEnd(InstalledVersionStatus $status): string
    {
        return match (true) {
            !$status->eltsEnd instanceof \DateTimeImmutable => '-',
            $status->eltsRemainingDays !== null && $status->eltsRemainingDays < 0 => self::ENDED,
            default => $status->eltsEnd->format('Y-m-d'),
        };
    }

    private function waitingForRetryMessage(): string
    {
        $message = 'The last update failed, nothing fetched until the retry interval has passed (use --force to try again now).';
        return trim($message . ' ' . $this->statusProvider->getLastErrorMessage());
    }
}
